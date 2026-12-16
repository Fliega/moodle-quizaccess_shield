// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Extension, automation and synthetic input detection.
 *
 * @module     quizaccess_shield/detector
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import * as Scope from 'quizaccess_shield/scope';
import * as Telemetry from 'quizaccess_shield/telemetry';

/**
 * Moodle and editor regions whose DOM changes are never reported. Elements that carry data-region themselves are
 * Moodle markup too; an ancestor test on [data-region] would match the whole Boost page, so it is checked per node.
 */
const IGNORE = '.MathJax, .mjx-chtml, mjx-container, .tox, .tox-tinymce, .editor_atto, .que-controls, ' +
    '.modal, .toast-wrapper, .moodle-dialogue-base, #page-footer, .qsh-hp, .qsh-decoy';

/** Wording of injected "solve with AI" controls. */
const SOLVER_TEXT = /\b(ask|solve|answer)\s+(with\s+)?(ai|gpt|chatgpt|llm)\b|\bai\s+(answer|solve|solver|help)\b/i;

/** Choice inputs watched for synthetic clicks. */
const CHOICE_QTYPES = ['multichoice', 'truefalse', 'match', 'gapselect', 'multichoiceset', 'oumultiresponse'];

const counts = new Map();
const reported = new Set();
let selectors = [];

/**
 * Report once per key.
 *
 * @param {string} key
 * @param {Function} fn
 */
const once = (key, fn) => {
    if (!reported.has(key)) {
        reported.add(key);
        fn();
    }
};

/**
 * Limit repeated events of one kind per slot.
 *
 * @param {string} key
 * @param {number} max
 * @returns {boolean} true while under the limit
 */
const under = (key, max) => {
    const value = (counts.get(key) || 0) + 1;
    counts.set(key, value);
    return value <= max;
};

/**
 * Move early traps from boot.js into the telemetry queue.
 */
const drainBoot = () => {
    const boot = window.quizaccessShieldBoot;
    if (!boot) {
        return;
    }
    boot.drain().forEach((item) => Telemetry.push(item.type, 0, '', item.data, item.time));
};

/**
 * Synthetic input and decoy handler (capture phase).
 *
 * @param {Event} e
 */
const onChoice = (e) => {
    const target = e.target;
    if (!target || !target.matches || !target.matches('input, select')) {
        return;
    }
    if (target.type === 'hidden') {
        return;
    }
    if (target.dataset && target.dataset.qshDecoy) {
        const slot = parseInt(target.dataset.qshDecoy, 10) || 0;
        once('decoy:' + slot, () => Telemetry.push('decoy_option_selected', slot, 'multichoice', {istrusted: e.isTrusted}));
        return;
    }
    const que = Scope.monitoredQuestionOf(target);
    if (!que || !CHOICE_QTYPES.includes(Scope.qtypeOf(que))) {
        return;
    }
    if (e.isTrusted === false) {
        const slot = Scope.slotOf(que);
        if (under('untrusted:' + slot, 3)) {
            Telemetry.push('untrusted_input', slot, Scope.qtypeOf(que), {event: e.type, input: target.type || 'select'});
        }
    }
};

/**
 * Check an added element for injected solver UI.
 *
 * @param {Element} element
 */
const inspect = (element) => {
    if (!element || element.nodeType !== 1 || element.hasAttribute('data-region') || element.closest(IGNORE)) {
        return;
    }
    for (const selector of selectors) {
        try {
            if (element.matches(selector) || element.querySelector(selector)) {
                once('sel:' + selector, () => Telemetry.push('injected_ui', 0, '', {kind: 'signature'}));
                return;
            }
        } catch (err) {
            // Invalid selector in the registry: skip it.
        }
    }
    const text = (element.textContent || '').slice(0, 200);
    if (!SOLVER_TEXT.test(text)) {
        return;
    }
    const que = Scope.monitoredQuestionOf(element);
    const style = window.getComputedStyle(element);
    const overlay = style.position === 'fixed' && parseInt(style.zIndex, 10) > 9999;
    if (que || overlay) {
        const slot = que ? Scope.slotOf(que) : 0;
        once('ui:' + slot, () => Telemetry.push('injected_ui', slot, que ? Scope.qtypeOf(que) : '', {
            kind: overlay ? 'overlay' : 'inline',
            tag: element.tagName.toLowerCase().slice(0, 40),
        }));
    }
};

/**
 * Watch the DOM for injected nodes.
 */
const observe = () => {
    const observer = new MutationObserver((mutations) => {
        for (const mutation of mutations) {
            mutation.addedNodes.forEach((node) => {
                if (node.nodeType === 1) {
                    // Styles are final only after layout; check in the next frame.
                    window.requestAnimationFrame(() => inspect(node));
                }
            });
        }
    });
    observer.observe(document.documentElement, {childList: true, subtree: true});
};

/**
 * Probe known solver extensions for web-accessible resources (Chromium only).
 *
 * @param {Array} probes
 * @returns {Promise<void>}
 */
const probe = async(probes) => {
    if (!window.chrome || !probes.length) {
        return;
    }
    for (const item of probes.slice(0, 40)) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 1500);
        try {
            const response = await fetch(`chrome-extension://${item.id}/${item.path}`,
                {method: 'GET', cache: 'no-store', signal: controller.signal});
            if (response.ok) {
                once('war:' + item.id, () => Telemetry.push('war_probe_hit', 0, '', {id: item.id}));
            }
        } catch (e) {
            // Not installed or resource not exposed.
        } finally {
            clearTimeout(timer);
        }
    }
};

/**
 * Docked developer tools change the outer/inner size difference. Context only.
 */
const checkDevtools = () => {
    const width = window.outerWidth - window.innerWidth;
    const height = window.outerHeight - window.innerHeight;
    if (width > 240 || height > 300) {
        once('devtools', () => Telemetry.push('devtools', 0, '', {dw: width, dh: height}));
    }
};

/**
 * Start detection.
 *
 * @param {Object} config client configuration from the server
 */
export const start = (config) => {
    drainBoot();
    setInterval(drainBoot, 3000);
    if (navigator.webdriver === true) {
        once('webdriver', () => Telemetry.push('webdriver', 0, '', {}));
    }
    document.addEventListener('click', onChoice, true);
    document.addEventListener('change', onChoice, true);
    observe();
    checkDevtools();
    let resizeTimer = null;
    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(checkDevtools, 800);
    });

    // Signatures are not needed for the first paint; load them after the page has settled.
    setTimeout(() => {
        Promise.resolve(Ajax.call([{methodname: 'quizaccess_shield_get_signatures', args: {attemptid: config.a}}])[0])
            .then((result) => {
                selectors = result.selectors || [];
                selectors.forEach((selector) => {
                    try {
                        document.querySelectorAll(selector).forEach(inspect);
                    } catch (e) {
                        // Invalid selector: skip.
                    }
                });
                return probe(result.probes || []);
            })
            .catch(() => {
                // Detection is best effort; never disturb the student.
            });
    }, 2500);
};

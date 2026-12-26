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
 * Behavioural telemetry: typing rhythm, clipboard, focus, pointer and answer timing.
 *
 * @module     quizaccess_shield/forensics
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as Scope from 'quizaccess_shield/scope';
import * as Telemetry from 'quizaccess_shield/telemetry';

/** Idle time that ends a typing burst. */
const BURST_IDLE = 5000;
/** Minimum burst size worth reporting. */
const BURST_MIN = 40;
/** Pointer sampling interval (20 Hz). */
const POINTER_STEP = 50;
/** Essay snapshot interval. */
const SNAPSHOT_STEP = 10000;
/** Max pointer anomaly reports per page. */
const MAX_POINTER = 30;
/** Pasted text containing these came from the question itself (canary or look-alike letters). */
const ZERO_WIDTH = /[\u200b\u200c\u2063]/;
/** A look-alike letter of the watermark next to a Latin letter. Text in Greek or Cyrillic with some Latin words is not a match. */
const LOOKALIKES = '\u0430\u0435\u043e\u0441\u0440\u0445\u0443\u0410\u0415\u041e\u0421\u0420\u0412\u041d\u041a\u041c\u0422\u0425';
const SWAPPED_LETTER = new RegExp(`[A-Za-z][${LOOKALIKES}]|[${LOOKALIKES}][A-Za-z]`);

const fields = new WeakMap();
const essays = [];
const visibleSince = new Map();
const movesAtVisible = new Map();
const answered = new Set();
const answerDebounce = new Map();
const words = new Map();
let marker = '';
let points = [];
let moves = 0;
let lastPointerType = 'mouse';
let lastSample = 0;
let pointerReports = 0;
let awaySince = null;

/**
 * Per-field state.
 *
 * @param {Element} field
 * @param {HTMLElement} que
 * @returns {Object}
 */
const stateOf = (field, que) => {
    let state = fields.get(field);
    if (!state) {
        state = {slot: Scope.slotOf(que), qtype: Scope.qtypeOf(que), typed: 0, pasted: false, burst: null};
        fields.set(field, state);
    }
    return state;
};

/**
 * Report and reset a typing burst.
 *
 * @param {Object} state
 */
const endBurst = (state) => {
    const burst = state.burst;
    state.burst = null;
    if (!burst || burst.chars < BURST_MIN) {
        return;
    }
    const minutes = Math.max((burst.last - burst.start) / 60000, 1 / 60);
    const ikis = burst.ikis;
    const mean = ikis.reduce((a, b) => a + b, 0) / Math.max(ikis.length, 1);
    const variance = ikis.reduce((a, b) => a + (b - mean) * (b - mean), 0) / Math.max(ikis.length, 1);
    Telemetry.push('typing_burst', state.slot, state.qtype, {
        chars: burst.chars,
        wpm: Math.round((burst.chars / 5) / minutes),
        backspace: burst.backspace,
        ikicv: mean > 0 ? Math.round((Math.sqrt(variance) / mean) * 1000) / 1000 : 0,
        pauses: burst.pauses,
        sentencepauses: burst.sentencepauses,
    });
};

/**
 * Keystroke timing. Keys themselves are never recorded.
 *
 * @param {KeyboardEvent} e
 * @param {Element} field
 * @param {HTMLElement} que
 */
const onKey = (e, field, que) => {
    if (e.isComposing || e.ctrlKey || e.metaKey || e.altKey) {
        return;
    }
    const state = stateOf(field, que);
    const now = performance.now();
    if (state.burst && now - state.burst.last > BURST_IDLE) {
        endBurst(state);
    }
    if (e.key === 'Backspace' || e.key === 'Delete') {
        if (state.burst) {
            state.burst.backspace++;
            state.burst.last = now;
        }
        return;
    }
    if (e.key.length !== 1) {
        return;
    }
    if (!state.burst) {
        state.burst = {start: now, last: now, chars: 0, backspace: 0, ikis: [], pauses: 0, sentencepauses: 0, previous: ''};
    } else {
        const iki = now - state.burst.last;
        if (state.burst.ikis.length < 3000) {
            state.burst.ikis.push(iki);
        }
        if (iki > 2000) {
            state.burst.pauses++;
        }
        if ('.!?'.includes(state.burst.previous) && iki > 700) {
            state.burst.sentencepauses++;
        }
    }
    state.burst.chars++;
    state.burst.last = now;
    state.burst.previous = e.key;
    state.typed++;
    markAnswered(que);
};

/**
 * Paste statistics. The pasted text is inspected here and never sent.
 *
 * @param {ClipboardEvent} e
 * @param {Element} field
 * @param {HTMLElement} que
 */
const onPaste = (e, field, que) => {
    const state = stateOf(field, que);
    const text = (e.clipboardData && e.clipboardData.getData('text')) || '';
    state.pasted = true;
    Telemetry.push('paste', state.slot, state.qtype, {
        chars: text.length,
        typed: state.typed,
        zw: ZERO_WIDTH.test(text),
        homoglyph: SWAPPED_LETTER.test(text),
        marker: marker !== '' && text.toLowerCase().includes(marker.toLowerCase()),
    });
    markAnswered(que);
};

/**
 * Attach typing and paste listeners to a text field or editor body.
 *
 * @param {EventTarget} target where events fire
 * @param {Element} field the element holding the text
 * @param {HTMLElement} que
 */
const watchField = (target, field, que) => {
    if (fields.has(field)) {
        return;
    }
    stateOf(field, que);
    target.addEventListener('keydown', (e) => onKey(e, field, que), true);
    target.addEventListener('paste', (e) => onPaste(e, field, que), true);
    target.addEventListener('blur', () => endBurst(stateOf(field, que)), true);
    if (Scope.qtypeOf(que) === 'essay') {
        essays.push({field, que, last: textLength(field), idle: false});
    }
};

/**
 * Text length of a field.
 *
 * @param {Element} field
 * @returns {number}
 */
const textLength = (field) => ('value' in field ? field.value : (field.innerText || field.textContent || '')).length;

/**
 * Find answer fields of a question, including TinyMCE iframes once they load.
 *
 * @param {HTMLElement} que
 */
const watchQuestion = (que) => {
    que.querySelectorAll('textarea, input[type="text"], input:not([type]), [contenteditable="true"]').forEach((field) => {
        if (!field.closest('.tox')) {
            watchField(field, field, que);
        }
    });
    que.querySelectorAll('iframe').forEach((frame) => {
        if (!Scope.isEditorFrame(frame)) {
            return;
        }
        const attach = () => {
            try {
                const doc = frame.contentDocument;
                if (doc && doc.body) {
                    watchField(doc, doc.body, que);
                }
            } catch (e) {
                // Cross-origin editor frame: nothing to read.
            }
        };
        attach();
        frame.addEventListener('load', attach);
    });
};

/**
 * Record the first answer interaction of a question (reading-speed check) and later answer changes.
 *
 * @param {HTMLElement} que
 */
const markAnswered = (que) => {
    const slot = Scope.slotOf(que);
    if (!answered.has(slot)) {
        answered.add(slot);
        const since = visibleSince.get(slot) || performance.timeOrigin;
        Telemetry.push('answer_timing', slot, Scope.qtypeOf(que), {
            words: words.get(slot) || 0,
            dwell: Math.round(Date.now() - since),
            moves: moves - (movesAtVisible.get(slot) || 0),
        });
    }
    const last = answerDebounce.get(slot) || 0;
    if (Date.now() - last > 2000) {
        answerDebounce.set(slot, Date.now());
        Telemetry.push('answer', slot, Scope.qtypeOf(que), {});
    }
};

/**
 * Clicks on choices: pointer path analysis.
 *
 * @param {MouseEvent} e
 */
const onClick = (e) => {
    const target = e.target;
    const que = Scope.monitoredQuestionOf(target);
    if (!que || !e.isTrusted || !target.closest || !target.closest('.answer, .ablock, select')) {
        return;
    }
    markAnswered(que);
    // Keyboard activation (Space/Enter) reports detail 0; touch and pen have no hover path. Both are excluded.
    if (e.detail === 0 || lastPointerType !== 'mouse' || pointerReports >= MAX_POINTER) {
        return;
    }
    const now = performance.now();
    const path = points.filter((p) => now - p.t <= 1500);
    let kind = '';
    let straightness = 0;
    if (!path.length) {
        kind = 'zero';
    } else if (path.length >= 5) {
        let length = 0;
        for (let i = 1; i < path.length; i++) {
            length += Math.hypot(path[i].x - path[i - 1].x, path[i].y - path[i - 1].y);
        }
        const first = path[0];
        const last = path[path.length - 1];
        straightness = length > 0 ? Math.hypot(last.x - first.x, last.y - first.y) / length : 0;
        if (straightness >= 0.995 && length > 150) {
            kind = 'linear';
        }
    }
    if (kind) {
        pointerReports++;
        Telemetry.push('pointer_anomaly', Scope.slotOf(que), Scope.qtypeOf(que), {
            kind,
            straightness: Math.round(straightness * 1000) / 1000,
            points: path.length,
        });
    }
};

/**
 * Copy from a monitored question.
 */
const onCopy = () => {
    const selection = window.getSelection();
    const text = selection ? selection.toString() : '';
    if (!text) {
        return;
    }
    const que = Scope.monitoredQuestionOf(selection.anchorNode);
    if (!que) {
        return;
    }
    const qtext = que.querySelector('.qtext, [data-qsh-qtext]');
    const intext = !!(qtext && qtext.contains(selection.anchorNode));
    let honeypot = false;
    if (selection.rangeCount) {
        const range = selection.getRangeAt(0);
        honeypot = Array.from(que.querySelectorAll('[data-qsh-hp]')).some((node) => range.intersectsNode(node));
    }
    Telemetry.push('copy', Scope.slotOf(que), Scope.qtypeOf(que), {chars: text.length, intext, honeypot});
};

/**
 * Leaving and returning to the exam tab or window.
 */
const watchFocus = () => {
    const away = (reason) => {
        if (awaySince !== null) {
            return;
        }
        awaySince = Date.now();
        Telemetry.push('tab_blur', 0, '', {reason});
    };
    const back = () => {
        if (awaySince === null) {
            return;
        }
        const ms = Date.now() - awaySince;
        awaySince = null;
        Telemetry.push('tab_focus', 0, '', {awayms: ms});
    };
    document.addEventListener('visibilitychange', () => (document.hidden ? away('hidden') : back()));
    window.addEventListener('blur', () => {
        // Focus moving into the editor iframe also blurs the window; that is not leaving the exam.
        setTimeout(() => {
            const active = document.activeElement;
            if ((active && active.tagName === 'IFRAME') || document.hasFocus()) {
                return;
            }
            away('blur');
        }, 0);
    });
    window.addEventListener('focus', back);
};

/**
 * Pointer sampling at 20 Hz.
 */
const watchPointer = () => {
    document.addEventListener('pointerdown', (e) => {
        lastPointerType = e.pointerType || 'mouse';
    }, true);
    document.addEventListener('pointermove', (e) => {
        lastPointerType = e.pointerType || 'mouse';
        const now = performance.now();
        if (now - lastSample < POINTER_STEP) {
            return;
        }
        lastSample = now;
        moves++;
        points.push({x: e.clientX, y: e.clientY, t: now});
        if (points.length > 60) {
            points = points.slice(-60);
        }
    }, {passive: true, capture: true});
};

/**
 * Note when each question becomes visible (reading time starts then).
 *
 * @param {HTMLElement[]} questions
 */
const watchVisibility = (questions) => {
    if (!('IntersectionObserver' in window)) {
        return;
    }
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            const slot = Scope.slotOf(entry.target);
            if (entry.isIntersecting && !visibleSince.has(slot)) {
                visibleSince.set(slot, Date.now());
                movesAtVisible.set(slot, moves);
            }
        });
    }, {threshold: 0.4});
    questions.forEach((que) => observer.observe(que));
};

/**
 * Essay construction snapshots every 10 seconds.
 */
const snapshot = () => {
    essays.forEach((essay) => {
        if (!essay.field.isConnected) {
            return;
        }
        const state = stateOf(essay.field, essay.que);
        const length = textLength(essay.field);
        let delta = 'idle';
        if (state.pasted) {
            delta = 'pasted';
        } else if (length > essay.last) {
            delta = 'typed';
        } else if (length < essay.last) {
            delta = 'deleted';
        }
        state.pasted = false;
        if (delta === 'idle' && essay.idle) {
            return;
        }
        essay.idle = delta === 'idle';
        const wpm = delta === 'typed' ? Math.round(((length - essay.last) / 5) / (SNAPSHOT_STEP / 60000)) : 0;
        essay.last = length;
        Telemetry.push('essay_snapshot', state.slot, 'essay', {chars: length, delta, wpm});
    });
};

/**
 * Start behavioural telemetry. Runs before antiscrape so word counts use the original text.
 *
 * @param {Object} config client configuration from the server
 */
export const start = (config) => {
    marker = config.m || '';
    const questions = Scope.monitoredQuestions();
    questions.forEach((que) => {
        const qtext = que.querySelector('.qtext');
        const count = qtext ? (qtext.textContent || '').trim().split(/\s+/).filter(Boolean).length : 0;
        words.set(Scope.slotOf(que), count);
        watchQuestion(que);
    });
    // TinyMCE builds its iframe after page load.
    const observer = new MutationObserver(() => questions.forEach(watchQuestion));
    questions.forEach((que) => observer.observe(que, {childList: true, subtree: true}));
    setTimeout(() => observer.disconnect(), 60000);

    document.addEventListener('click', onClick, true);
    document.addEventListener('change', (e) => {
        const que = Scope.monitoredQuestionOf(e.target);
        if (que && e.isTrusted) {
            markAnswered(que);
        }
    }, true);
    document.addEventListener('copy', onCopy, true);
    watchFocus();
    watchPointer();
    watchVisibility(questions);
    setInterval(snapshot, SNAPSHOT_STEP);
    setInterval(() => essays.forEach((essay) => {
        const state = stateOf(essay.field, essay.que);
        if (state.burst && performance.now() - state.burst.last > BURST_IDLE) {
            endBurst(state);
        }
    }), 2000);
    // Plain text fields outside essays also end bursts when idle.
    window.addEventListener('pagehide', () => essays.forEach((essay) => endBurst(stateOf(essay.field, essay.que))));
};

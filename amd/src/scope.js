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
 * Question scoping: which questions Shield may observe or change.
 *
 * @module     quizaccess_shield/scope
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable no-nested-ternary */

/** Question types that are never touched, also when the server sends no list. */
const DEFAULT_EXCLUDED = ['drawing', 'jme', 'ddimageortext', 'ddmarker', 'ddwtos', 'coderunner', 'lti'];

let monitored = [];
let excluded = DEFAULT_EXCLUDED.slice();

/**
 * Set the monitored and excluded question types.
 *
 * @param {string[]} qtypes monitored question types
 * @param {string[]|undefined} excludedTypes never monitored question types
 */
export const configure = (qtypes, excludedTypes) => {
    monitored = Array.isArray(qtypes) ? qtypes.slice() : [];
    excluded = Array.isArray(excludedTypes) ? excludedTypes.slice() : DEFAULT_EXCLUDED.slice();
};

/**
 * Question type of a .que element (Moodle puts it as the second class).
 *
 * @param {HTMLElement} que
 * @returns {string}
 */
export const qtypeOf = (que) => (que && que.classList.length > 1 ? que.classList[1] : '');

/**
 * Slot of a .que element, from its id "question-<usage>-<slot>".
 *
 * @param {HTMLElement} que
 * @returns {number}
 */
export const slotOf = (que) => {
    const match = /^question-\d+-(\d+)$/.exec((que && que.id) || '');
    return match ? parseInt(match[1], 10) : 0;
};

/**
 * Whether an iframe belongs to a text editor (TinyMCE) rather than an interactive widget.
 *
 * @param {HTMLIFrameElement} frame
 * @returns {boolean}
 */
export const isEditorFrame = (frame) => frame.classList.contains('tox-edit-area__iframe') || /_ifr$/.test(frame.id || '');

/**
 * Whether a question is monitored: allowed type, not excluded, and no widget iframe inside.
 *
 * @param {HTMLElement} que
 * @returns {boolean}
 */
export const isMonitored = (que) => {
    if (!que || !que.classList || !que.classList.contains('que')) {
        return false;
    }
    const qtype = qtypeOf(que);
    if (!monitored.includes(qtype) || excluded.includes(qtype)) {
        return false;
    }
    return !Array.from(que.querySelectorAll('iframe')).some((frame) => !isEditorFrame(frame));
};

/**
 * Monitored question containing a node, or null.
 *
 * @param {Node} node
 * @returns {HTMLElement|null}
 */
export const monitoredQuestionOf = (node) => {
    const element = node && node.nodeType === 1 ? node : (node ? node.parentElement : null);
    const que = element && element.closest ? element.closest('.que') : null;
    return que && isMonitored(que) ? que : null;
};

/**
 * All monitored questions on the page.
 *
 * @returns {HTMLElement[]}
 */
export const monitoredQuestions = () => Array.from(document.querySelectorAll('.que')).filter(isMonitored);

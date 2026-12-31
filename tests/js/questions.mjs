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
 * Questions as Moodle prints them on the page of an attempt, and people who work with them.
 *
 * @module     quizaccess_shield/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {UIEvent} from './kit/dom.mjs';
import {settle} from './kit/moodle.mjs';

const frame = (qtype, slot, qtext, answer) => `<div id="question-99-${slot}" class="que ${qtype} deferredfeedback notyetanswered"><div class="content">
    <div class="formulation clearfix"><h4 class="accesshide">Question text</h4><div class="qtext">${qtext}</div>${answer}</div></div></div>`;

/** A question with one right answer. */
export const multichoice = (slot, qtext, options = ['Berlin', 'Vienna', 'Bern']) => frame('multichoice', slot, qtext, `<fieldset class="ablock"><div class="answer">${
    options.map((option, i) => `<div class="r${i % 2}"><input type="radio" name="q99:${slot}_answer" value="${i}" id="q99:${slot}_answer${i}">
        <div class="d-flex w-auto" id="q99:${slot}_answer${i}_label" data-region="answer-label"><span class="answernumber">${'abc'[i]}. </span>
        <div class="flex-fill">${option}</div></div></div>`).join('')}</div></fieldset>`);

export const shortanswer = (slot, qtext) => frame('shortanswer', slot, qtext,
    `<div class="ablock"><label for="a${slot}">Answer</label><span class="answer"><input type="text" id="a${slot}" name="q99:${slot}_answer"></span></div>`);

export const essay = (slot, qtext) => frame('essay', slot, qtext,
    `<div class="ablock"><div class="answer"><div><textarea id="a${slot}" name="q99:${slot}_answer" rows="10"></textarea></div></div></div>`);

/** An action of a person, not of a script. */
export const act = (target, type, options = {}) => {
    const event = new UIEvent(type, {bubbles: true, cancelable: true, ...options});
    event.isTrusted = true;
    target.dispatchEvent(event);
    return event;
};

/** The clock of the page follows the mocked one. */
export const clock = () => {
    const start = Date.now();
    Object.defineProperty(globalThis, 'performance', {configurable: true, writable: true, value: {now: () => Date.now() - start, timeOrigin: start}});
};

/** Lets time pass in small steps. */
export const pass = async(mock, ms, step = 500) => {
    for (let gone = 0; gone < ms; gone += step) {
        mock.timers.tick(Math.min(step, ms - gone));
        await settle(3);
    }
};

/** Types a text key by key. */
export const keys = async(mock, field, text, pause = 150) => {
    for (const sign of text) {
        act(field, 'keydown', {key: sign});
        field.value += sign;
        act(field, 'input');
        mock.timers.tick(typeof pause === 'function' ? pause() : pause);
    }
    await settle(3);
};

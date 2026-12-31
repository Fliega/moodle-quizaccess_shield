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
 * Changes of the question text: nothing a person reads may change.
 *
 * @module     quizaccess_shield/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, page, text} from './kit/moodle.mjs';
import {essay, multichoice} from './questions.mjs';

const HIDDEN = /[\u200b\u200c\u2063]/g;
const BACK = {а: 'a', е: 'e', о: 'o', с: 'c', р: 'p', х: 'x', у: 'y', А: 'A', Е: 'E', О: 'O', С: 'C', Р: 'P', В: 'B', Н: 'H', К: 'K', М: 'M', Т: 'T', Х: 'X'};
const LONG = 'Explain why the transport layer numbers every single segment, and describe what happens when one of them gets lost on the way.';

/** What a person reads: look-alike letters look like the original ones, and hidden parts are not there. */
const read = (node) => {
    const copy = node.cloneNode(true);
    copy.querySelectorAll('.qsh-hp, .qsh-decoy').forEach((one) => one.remove());
    copy.querySelectorAll('.qsh-scrambled').forEach((block) => {
        const parts = [...block.children].sort((a, b) => a.style.order - b.style.order);
        block.textContent = parts.map((part) => part.textContent).join('');
    });
    return copy.textContent.replace(HIDDEN, '').replace(/[а-яА-Я]/g, (sign) => BACK[sign] ?? sign);
};

const apply = async(html, f, more = {}) => {
    page(html);
    (await load('scope')).configure(['multichoice', 'essay']);
    const before = [...document.querySelectorAll('.que')].map(read);
    await (await load('antiscrape')).apply({s: 'seed1234', m: 'qv7', f, ...more});
    return before;
};
const after = () => [...document.querySelectorAll('.que')].map(read);

test('With every change switched on, a person reads the same as before', async() => {
    for (const f of [{hg: 1}, {hp: 1}, {dc: 1}, {sc: 1}, {al: 1}, {hg: 1, hp: 1, dc: 1, sc: 1, al: 1}]) {
        const before = await apply(multichoice(1, `<p>${LONG}</p><p>Choose one answer.</p>`) + essay(2, LONG), f, {b: '0110'.repeat(25)});
        assert.deepEqual(after(), before, JSON.stringify(f));
    }
});

test('Formulas, code and fields are never changed', async() => {
    const parts = '<p>Evaluate \\(speed = process \\cdot space\\) for these processes.</p><pre>process(space);</pre><code>expose(process)</code>';
    await apply(multichoice(1, parts), {hg: 1, sc: 1}, {b: '01'.repeat(50)});
    assert.ok(document.querySelector('.qtext').innerHTML.includes('Evaluate \\(speed = process \\cdot space\\) for these processes.'));
    assert.equal(document.querySelector('pre').textContent, 'process(space);');
    assert.equal(document.querySelector('code').textContent, 'expose(process)');
    assert.deepEqual([...document.querySelectorAll('input')].map((input) => input.value), ['0', '1', '2']);
});

test('The look-alike letters are the ones the decoder expects', async() => {
    page();
    const {applyHomoglyphs, fnv1a, plan} = await load('antiscrape');
    // The same value as in the unit tests of the decoder.
    assert.equal(fnv1a('a'), 0xE40C292C);
    const changed = applyHomoglyphs('seed1234', LONG);
    assert.notEqual(changed, LONG);
    assert.equal(changed, applyHomoglyphs('seed1234', LONG));
    assert.notEqual(changed, applyHomoglyphs('another', LONG));
    assert.equal(plan('seed1234', 'the'), -1);
    assert.equal(plan('seed1234', 'Zürich'), -1);
});

test('The hidden parts are hidden from screen readers and are never submitted', async() => {
    await apply(multichoice(1, LONG), {hp: 1, dc: 1});
    const honeypot = document.querySelector('.qsh-hp');
    assert.equal(honeypot.getAttribute('aria-hidden'), 'true');
    assert.ok(honeypot.textContent.includes(text('honeypottext', undefined, 'qv7')));
    const decoy = document.querySelector('.qsh-decoy');
    const input = decoy.querySelector('input');
    assert.deepEqual([decoy.hidden, decoy.getAttribute('aria-hidden'), input.tabIndex, input.name], [true, 'true', -1, '']);
    assert.equal(document.querySelectorAll('.qsh-decoy').length, 1);
});

test('An essay has no decoy, and questions of other types stay as they are', async() => {
    await apply(essay(1, LONG), {dc: 1});
    assert.ok(!document.querySelector('.qsh-decoy'));
    page(multichoice(1, LONG));
    const html = document.body.innerHTML;
    (await load('scope')).configure(['essay']);
    await (await load('antiscrape')).apply({s: 'seed1234', m: 'qv7', b: '01', f: {hg: 1, hp: 1, dc: 1, sc: 1, al: 1}});
    assert.equal(document.body.innerHTML, html);
});

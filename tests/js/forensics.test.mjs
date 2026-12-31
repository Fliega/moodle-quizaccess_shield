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
 * What is noted while a student reads, clicks, types and pastes.
 *
 * @module     quizaccess_shield/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, beforeEach, mock, test} from 'node:test';
import {load, modules, page, send, stub} from './kit/moodle.mjs';
import {act, clock, essay, keys, multichoice, pass, shortanswer} from './questions.mjs';

let events = [];
let leave = null;

const start = async(html, config = {}, types = ['multichoice', 'shortanswer', 'essay']) => {
    page(html);
    clock();
    events = [];
    leave = null;
    stub('quizaccess_shield/telemetry', {
        push: (type, slot, qtype, data) => events.push({type, slot, qtype, data}),
        beforeLeaving: (listener) => {
            leave = listener;
        },
    });
    (await load('scope')).configure(types);
    (await load('forensics')).start(config);
};
const only = (type) => events.filter((event) => event.type === type);
const field = () => document.querySelector('.answer input, .answer textarea');
const paste = (text) => act(field(), 'paste', {clipboardData: {getData: () => text}});

beforeEach(() => mock.timers.enable({apis: ['setTimeout', 'setInterval', 'Date'], now: 1790000000000}));
afterEach(() => mock.timers.reset());

test('Every module of the plugin loads', async() => {
    page();
    for (const name of modules()) {
        assert.ok(Object.keys(await load(name)).length, name);
    }
});

test('A typing burst has its speed and rhythm, never the keys', async() => {
    await start(shortanswer(1, 'Describe the handshake.'));
    await keys(mock, field(), 'The client sends SYN and waits for the answer. ');
    act(field(), 'keydown', {key: 'Backspace'});
    act(field(), 'blur');
    const [burst] = only('typing_burst');
    assert.equal(burst.data.chars, 47);
    assert.equal(burst.data.backspace, 1);
    // One key each 150 ms is 400 keys or 80 words per minute.
    assert.ok(Math.abs(burst.data.wpm - 80) <= 2, `${burst.data.wpm} words per minute`);
    assert.equal(burst.data.ikicv, 0);
    assert.ok(!JSON.stringify(events).includes('SYN'));
});

test('A short word is no burst, and shortcuts are no typing', async() => {
    await start(shortanswer(1, 'Which protocol?'));
    await keys(mock, field(), 'TCP');
    for (let i = 0; i < 60; i++) {
        act(field(), 'keydown', {key: 'z', ctrlKey: true});
        act(field(), 'keydown', {key: 'ArrowLeft'});
    }
    act(field(), 'blur');
    assert.deepEqual(only('typing_burst'), []);
});

test('A burst ends after a pause, in a short answer as well as in an essay', async() => {
    for (const question of [shortanswer, essay]) {
        await start(question(1, 'Describe the handshake.'));
        await keys(mock, field(), 'x'.repeat(50));
        await pass(mock, 9000);
        assert.equal(only('typing_burst').length, 1);
    }
});

test('The last burst is not lost when the student goes to the next page at once', async() => {
    for (const question of [shortanswer, essay]) {
        await start(question(1, 'Describe the handshake.'));
        await keys(mock, field(), 'x'.repeat(50));
        leave();
        assert.equal(only('typing_burst').length, 1);
        leave();
        assert.equal(only('typing_burst').length, 1);
    }
});

test('A paste is described, not copied', async() => {
    await start(shortanswer(1, 'Which protocol?'), {m: 'qv7'});
    await keys(mock, field(), 'abc');
    paste('My own words, 32 characters long');
    paste('Text with the marker QV7 inside');
    paste('zero\u200bwidth');
    paste('prоtocol');
    paste('Протокол TCP гарантирует порядок');
    assert.deepEqual(only('paste').map(({data}) => [data.chars, data.typed, data.zw, data.homoglyph, data.marker]), [
        [32, 3, false, false, false], [31, 3, false, false, true], [10, 3, true, false, false], [8, 3, false, true, false], [32, 3, false, false, false],
    ]);
    assert.ok(!JSON.stringify(events).includes('own words'));
});

test('A click after a path of the mouse is normal; a click out of nowhere and a ruler-straight path are noted', async() => {
    await start(multichoice(3, 'Capital of Austria?'));
    const [first, second, third] = document.querySelectorAll('.answer input');
    const move = (path) => path.forEach(([x, y]) => {
        mock.timers.tick(60);
        act(document.body, 'pointermove', {clientX: x, clientY: y, pointerType: 'mouse'});
    });
    move([[10, 10], [40, 60], [90, 70], [120, 140], [180, 150], [200, 220]]);
    act(first, 'click', {detail: 1});
    assert.deepEqual(only('pointer_anomaly'), []);
    mock.timers.tick(5000);
    act(second, 'click', {detail: 1});
    mock.timers.tick(5000);
    move([[0, 0], [50, 50], [100, 100], [150, 150], [200, 200], [250, 250]]);
    act(third, 'click', {detail: 1});
    assert.deepEqual(only('pointer_anomaly').map(({slot, data}) => [slot, data.kind]), [[3, 'zero'], [3, 'linear']]);
});

test('Keyboard, touch and pen users are not taken for a script', async() => {
    await start(multichoice(3, 'Capital of Austria?'));
    const [first, second] = document.querySelectorAll('.answer input');
    act(first, 'click', {detail: 0});
    act(second, 'pointerdown', {pointerType: 'touch'});
    act(second, 'click', {detail: 1});
    assert.deepEqual(only('pointer_anomaly'), []);
    assert.equal(only('answer_timing').length, 1);
});

test('The first answer tells the length of the question and the time since the start', async() => {
    await start(multichoice(3, '<p>Capital of</p> <p>Austria today?</p>'));
    mock.timers.tick(4200);
    act(document.querySelector('.answer input'), 'change');
    mock.timers.tick(3000);
    act(document.querySelector('.answer input'), 'change');
    assert.deepEqual(only('answer_timing').map(({data}) => data), [{words: 4, dwell: 4200, moves: 0}]);
    assert.equal(only('answer').length, 2);
});

test('Leaving the window is noted with its length, once', async() => {
    await start(shortanswer(1, 'Which protocol?'));
    document.visibilityState = 'hidden';
    send(document, 'visibilitychange');
    send(window, 'blur');
    await pass(mock, 12000);
    document.visibilityState = 'visible';
    send(document, 'visibilitychange');
    send(window, 'focus');
    assert.deepEqual(events.map(({type, data}) => [type, data.reason ?? Math.round(data.awayms / 1000)]), [['tab_blur', 'hidden'], ['tab_focus', 12]]);
});

test('Working in the frame of the editor is not leaving the window', async() => {
    await start(essay(1, 'Discuss.') + '<iframe id="a1_ifr"></iframe>');
    document.hasFocus = () => false;
    document.querySelector('iframe').focus();
    send(window, 'blur');
    await pass(mock, 1000);
    assert.deepEqual(only('tab_blur'), []);
});

test('Copying from a question counts, copying from elsewhere does not', async() => {
    await start(multichoice(3, 'Capital of Austria?') + '<p id="intro">Good luck</p>');
    const select = (node, text) => {
        window.getSelection = () => ({toString: () => text, anchorNode: node.firstChild, rangeCount: 0});
        act(document, 'copy');
    };
    select(document.querySelector('.qtext'), 'Capital');
    select(document.querySelector('.flex-fill'), 'Berlin');
    select(document.getElementById('intro'), 'Good');
    select(document.querySelector('.qtext'), '');
    assert.deepEqual(only('copy').map(({slot, data}) => [slot, data]), [
        [3, {chars: 7, intext: true, honeypot: false}], [3, {chars: 6, intext: false, honeypot: false}],
    ]);
});

test('Snapshots of an essay follow its growth and stay silent while nothing changes', async() => {
    await start(essay(2, 'Discuss.'));
    await pass(mock, 30000);
    field().value = 'x'.repeat(50);
    await pass(mock, 10000);
    paste('y'.repeat(400));
    field().value += 'y'.repeat(400);
    await pass(mock, 10000);
    field().value = 'x'.repeat(20);
    await pass(mock, 10000);
    await pass(mock, 30000);
    assert.deepEqual(only('essay_snapshot').map(({slot, data}) => [slot, data.delta, data.chars]),
        [[2, 'idle', 0], [2, 'typed', 50], [2, 'pasted', 450], [2, 'deleted', 20], [2, 'idle', 20]]);
});

test('A question type that is not monitored is left alone', async() => {
    await start(shortanswer(1, 'Which protocol?'), {}, ['multichoice']);
    await keys(mock, field(), 'x'.repeat(60));
    paste('something');
    leave();
    assert.deepEqual(events, []);
});

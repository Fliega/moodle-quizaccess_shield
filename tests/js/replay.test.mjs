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
 * The replay of an essay on the page of an attempt.
 *
 * @module     quizaccess_shield/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, mock, test} from 'node:test';
import {load, page, refusal, seen, server, settle, template, text, type} from './kit/moodle.mjs';

const SERVICE = 'quizaccess_shield_get_essay_replay';
const DATA = {typed: 120, pasted: 480, snapshots: [
    {offset: 0, chars: 0, delta: 'idle', wpm: 0},
    {offset: 10000, chars: 120, delta: 'typed', wpm: 31},
    {offset: 75000, chars: 600, delta: 'pasted', wpm: 0},
]};

const open = async() => {
    page(template('attempt_detail', {fullname: 'Ann Lee', status: 'clean', statuslabel: 'Clean', score: 0, heartbeats: 1, gaps: 0, hasessays: true,
        essays: [{slot: 2, attemptid: 7}, {slot: 3, attemptid: 7}]}));
    const replay = await load('replay');
    replay.init();
    await settle();
    return [...document.querySelectorAll('[data-region="qsh-replay"]')].map((section) => ({
        button: section.querySelector('button'),
        body: section.querySelector('[data-region="qsh-replay-body"]'),
    }));
};

afterEach(() => mock.timers.reset());

test('The timeline is drawn for the essay whose button was pressed', async() => {
    const [first, second] = await open();
    server.answers({[SERVICE]: DATA});
    second.button.click();
    await settle();
    assert.deepEqual(server.requests.map(({args}) => args), [{attemptid: 7, slot: 3}]);
    assert.equal(first.body.children.length, 0);
    assert.equal(second.body.querySelectorAll('svg line').length, 3);
    assert.ok(second.body.textContent.includes(text('replaysummary', undefined, {typed: 120, pasted: 480})));
    assert.equal(second.button.hidden, true);
});

test('The slider tells time, length and speed of each point', async() => {
    const [{button, body}] = await open();
    server.answers({[SERVICE]: DATA});
    button.click();
    await settle();
    const slider = body.querySelector('input[type="range"]');
    const readout = body.querySelector('[aria-live]');
    assert.equal(slider.getAttribute('aria-label'), text('replayscrubber'));
    type(slider, '1');
    assert.equal(readout.textContent, `0:10 · 120 · ${text('delta_typed')} · 31 ${text('wordsperminute')}`);
    type(slider, '2');
    assert.equal(readout.textContent, `1:15 · 600 · ${text('delta_pasted')}`);
});

test('A double click asks once', async() => {
    const [{button}] = await open();
    server.answers({[SERVICE]: DATA});
    button.click();
    button.click();
    await settle();
    assert.equal(server.requests.length, 1);
});

test('An essay without snapshots says so', async() => {
    const [{button, body}] = await open();
    server.answers({[SERVICE]: {typed: 0, pasted: 0, snapshots: []}});
    button.click();
    await settle();
    assert.equal(body.textContent, text('replayempty'));
});

for (const state of ['refused', 'down', 'garbage', 'hanging']) {
    test(`The button works again after the server was "${state}"`, async() => {
        mock.timers.enable({apis: ['setTimeout']});
        const [{button, body}] = await open();
        server.answers({[SERVICE]: DATA});
        server.state = state;
        button.click();
        await settle();
        mock.timers.tick(60000);
        await settle();
        assert.equal(body.querySelector('[role="alert"]').textContent, text('replayerror'));
        assert.equal(button.disabled, false);
        assert.deepEqual(seen.exceptions, []);
        server.state = 'ok';
        button.click();
        await settle();
        assert.ok(body.querySelector('svg'));
        assert.ok(!body.querySelector('[role="alert"]'));
    });
}

test('A refusal of the server is shown with its reason', async() => {
    const [{button}] = await open();
    server.answers({[SERVICE]: refusal('nopermissions', 'Other group')});
    button.click();
    await settle();
    assert.equal(seen.exceptions[0].message, 'Other group');
    assert.equal(button.disabled, false);
});

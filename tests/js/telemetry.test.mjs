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
 * What the page of an attempt sends to the server, and what it does while the server does not answer.
 *
 * @module     quizaccess_shield/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {createHmac} from 'node:crypto';
import {afterEach, beforeEach, mock, test} from 'node:test';
import {load, page, seen, send, server, settle} from './kit/moodle.mjs';

const SERVICE = 'quizaccess_shield_record_events';
const START = 1790000000000;

/** Other tabs of the same browser listen on the same channel. */
class Channel {
    static open = [];
    constructor(name) {
        this.name = name;
        Channel.open.push(this);
    }
    postMessage(data) {
        Channel.open.filter((one) => one !== this && one.name === this.name).forEach((one) => one.onmessage?.({data}));
    }
}

/** Signatures that are being made. They take real time, which the mocked clock does not know. */
const signing = new Set();
const watched = (method) => (...args) => {
    const work = globalThis.crypto.subtle[method](...args);
    signing.add(work);
    return work.finally(() => signing.delete(work));
};

const start = async(options = {}) => {
    page();
    window.crypto = {subtle: {importKey: watched('importKey'), sign: watched('sign')}};
    window.BroadcastChannel = Channel;
    globalThis.BroadcastChannel = Channel;
    server.answers({[SERVICE]: {nonce: '', interval: 15}});
    const telemetry = await load('telemetry');
    telemetry.init({attemptid: 7, heartbeat: false, nonce: '', key: '', interval: 15, ...options});
    return telemetry;
};

/** Lets time pass, and lets everything that was waiting for it finish. */
const pass = async(seconds) => {
    for (let i = 0; i < seconds; i++) {
        mock.timers.tick(1000);
        await settle(6);
        while (signing.size) {
            await Promise.allSettled(signing);
            await settle(6);
        }
    }
};

/** Client times of the events of each request. */
const times = () => server.named(SERVICE).map(({args}) => args.events.map((event) => event.time));
const beacons = () => seen.beacons.map(({body}) => JSON.parse(body)[0].args.events.map((event) => event.time));

beforeEach(() => {
    mock.timers.enable({apis: ['setTimeout', 'setInterval', 'Date'], now: START});
    mock.method(Math, 'random', () => 0);
    Channel.open = [];
});
afterEach(() => {
    mock.timers.reset();
    mock.restoreAll();
});

test('Events are sent together, without the text of the student', async() => {
    const telemetry = await start();
    telemetry.push('copy', 2, 'multichoice', {chars: 30}, 11.6);
    telemetry.push('tab_blur');
    await pass(3);
    assert.deepEqual(server.named(SERVICE)[0].args, {attemptid: 7, events: [
        {type: 'copy', slot: 2, qtype: 'multichoice', data: '{"chars":30}', time: 12},
        {type: 'tab_blur', slot: 0, qtype: '', data: '{}', time: START},
    ]});
    // Nothing new, nothing to send.
    await pass(60);
    assert.equal(server.requests.length, 1);
});

test('More events than fit into one request follow in the next ones, in their order', async() => {
    const telemetry = await start();
    for (let i = 1; i <= 130; i++) {
        telemetry.push('answer', 1, '', {}, i);
    }
    await pass(40);
    assert.deepEqual(times().map((list) => list.length), [60, 60, 10]);
    assert.deepEqual(times().flat(), Array.from({length: 130}, (empty, i) => i + 1));
});

for (const state of ['refused', 'down', 'garbage', 'loggedout', 'hanging']) {
    test(`Nothing is lost and nobody is disturbed while the server is "${state}"`, async() => {
        const telemetry = await start();
        server.state = state;
        telemetry.push('copy', 1, '', {}, 1);
        await pass(5);
        telemetry.push('paste', 1, '', {}, 2);
        await pass(100);
        assert.ok(server.requests.length > 1, 'It tries again');
        assert.deepEqual([seen.exceptions, seen.alerts, seen.signin, seen.went], [[], [], [], []]);

        server.state = 'ok';
        server.requests = [];
        await pass(200);
        assert.deepEqual(times(), [[1, 2]]);
    });
}

test('While the server is away, the page asks less and less often', async() => {
    const telemetry = await start();
    server.state = 'down';
    telemetry.push('copy', 1, '', {}, 1);
    await pass(600);
    const {length} = server.requests;
    assert.ok(length >= 5 && length <= 12, `${length} requests in ten minutes`);
});

test('A long outage does not fill the memory: the oldest events give way', async() => {
    const telemetry = await start();
    server.state = 'down';
    for (let i = 1; i <= 1000; i++) {
        telemetry.push('answer', 1, '', {}, i);
    }
    await pass(5);
    server.state = 'ok';
    server.requests = [];
    await pass(400);
    assert.deepEqual([times().flat().length, times().flat().at(-1)], [400, 1000]);
});

test('Everything that is waiting is sent when the student goes to the next page', async() => {
    const telemetry = await start();
    for (let i = 1; i <= 130; i++) {
        telemetry.push('answer', 1, '', {}, i);
    }
    send(window, 'pagehide');
    assert.deepEqual(beacons().map((list) => list.length), [60, 60, 10]);
    assert.ok(seen.beacons.every(({to}) => to.includes('/lib/ajax/service.php?sesskey=key')));
    // The page can come back with the Back button. Nothing is sent twice then.
    await pass(30);
    assert.equal(server.requests.length, 0);
});

test('A request that is cut off by leaving the page is sent once more', async() => {
    const telemetry = await start();
    server.state = 'hanging';
    telemetry.push('copy', 1, '', {}, 1);
    await pass(4);
    assert.deepEqual(times(), [[1]]);
    telemetry.push('paste', 1, '', {}, 2);
    // Another window in front does not cut off anything.
    document.visibilityState = 'hidden';
    send(document, 'visibilitychange');
    assert.deepEqual(beacons(), [[2]]);
    send(window, 'pagehide');
    assert.deepEqual(beacons(), [[2], [1]]);
});

test('What the browser does not take when the page is hidden stays in the queue', async() => {
    const telemetry = await start();
    telemetry.push('copy', 1, '', {}, 1);
    navigator.sendBeacon = () => false;
    document.visibilityState = 'hidden';
    send(document, 'visibilitychange');
    await pass(5);
    assert.deepEqual(times(), [[1]]);
});

test('Heartbeats are signed with the newest number of the server', async() => {
    await start({heartbeat: true, nonce: 'first', key: 'secret'});
    let given = 0;
    server.answers({[SERVICE]: () => ({nonce: `next${++given}`, interval: 10})});
    await pass(25);
    const sent = server.named(SERVICE).map(({args}) => args);
    assert.deepEqual(sent.slice(0, 3).map(({nonce, seq}) => [nonce, seq]), [['first', 1], ['next1', 2], ['next2', 3]]);
    sent.forEach(({nonce, seq, signature}) => {
        assert.equal(signature, createHmac('sha256', 'secret').update(`7:${nonce}:${seq}`).digest('hex'));
    });
});

test('Without https there is no signature, and the heartbeat goes on', async() => {
    await start({heartbeat: true, nonce: 'first', key: 'secret'});
    window.crypto = undefined;
    server.answers({[SERVICE]: {nonce: 'next', interval: 15}});
    await pass(4);
    const [{args}] = server.requests;
    assert.deepEqual([args.heartbeat, args.nonce, args.signature], [true, 'first', '']);
});

test('A second tab of the same attempt goes on with the number of the first one', async() => {
    await start({heartbeat: true, nonce: 'first', key: 'secret'});
    const other = new Channel('quizaccess_shield-7');
    const heard = [];
    other.onmessage = ({data}) => heard.push(data);
    other.postMessage('fromtheothertab');
    new Channel('quizaccess_shield-8').postMessage('anotherattempt');
    server.answers({[SERVICE]: {nonce: 'next', interval: 15}});
    await pass(4);
    assert.equal(server.requests[0].args.nonce, 'fromtheothertab');
    assert.deepEqual(heard, ['next']);
});

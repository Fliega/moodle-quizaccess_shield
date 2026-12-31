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
 * Signs of tools that answer for the student.
 *
 * @module     quizaccess_shield/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {afterEach, beforeEach, mock, test} from 'node:test';
import {load, page, send, server, settle, stub} from './kit/moodle.mjs';
import {act, multichoice, pass, shortanswer} from './questions.mjs';

let events = [];
const SIGNATURES = 'quizaccess_shield_get_signatures';

const start = async(html, signatures = {selectors: [], probes: []}) => {
    page(html);
    window.outerWidth = window.innerWidth;
    window.outerHeight = window.innerHeight;
    events = [];
    server.answers({[SIGNATURES]: signatures});
    stub('quizaccess_shield/telemetry', {
        push: (type, slot, qtype, data) => events.push({type, slot, qtype, data}),
        call: async(name, args) => globalThis.stubsOfMoodle('core/ajax').call([{methodname: name, args}])[0],
    });
    (await load('scope')).configure(['multichoice', 'shortanswer']);
    (await load('detector')).start({a: 7});
};
const types = () => events.map(({type}) => type);
const add = async(html, place = document.body) => {
    place.insertAdjacentHTML('beforeend', html);
    await settle();
    mock.timers.tick(20);
    await settle();
};

beforeEach(() => mock.timers.enable({apis: ['setTimeout', 'setInterval', 'Date'], now: 1790000000000}));
afterEach(() => mock.timers.reset());

test('A student who clicks and types causes nothing', async() => {
    await start(multichoice(1, 'Capital of Austria?') + shortanswer(2, 'Which protocol?'));
    act(document.querySelector('.answer input'), 'click', {detail: 1});
    act(document.querySelector('.answer input'), 'change');
    act(document.querySelector('#a2'), 'change');
    await pass(mock, 10000);
    assert.deepEqual(events, []);
});

test('Clicks of a script are noted, three times per question at most', async() => {
    await start(multichoice(4, 'Capital of Austria?'));
    for (let i = 0; i < 5; i++) {
        send(document.querySelector('.answer input'), 'click');
    }
    assert.deepEqual(events.map(({type, slot, data}) => [type, slot, data.event]), Array(3).fill(['untrusted_input', 4, 'click']));
});

test('Choosing the decoy, which nobody can see, is noted once', async() => {
    await start(multichoice(4, 'Capital of Austria?'));
    document.querySelector('.answer').insertAdjacentHTML('beforeend', '<div class="qsh-decoy" hidden><input type="radio" data-qsh-decoy="4"></div>');
    send(document.querySelector('[data-qsh-decoy]'), 'click');
    send(document.querySelector('[data-qsh-decoy]'), 'change');
    assert.deepEqual(types(), ['decoy_option_selected']);
});

test('A button that offers to solve the question is noted, windows of Moodle are not', async() => {
    await start(multichoice(1, 'Capital of Austria?'));
    await add('<div class="modal"><button>Ask AI</button></div>');
    await add('<div data-region="ai-drawer">Ask AI</div>');
    await add('<p>The teacher will answer AIRPORT questions later</p>');
    assert.deepEqual(events, []);
    await add('<button class="helper">Solve with AI</button>', document.querySelector('.que'));
    await add('<button class="helper">Solve with AI</button>', document.querySelector('.que'));
    assert.deepEqual(events.map(({type, slot, data}) => [type, slot, data.kind]), [['injected_ui', 1, 'inline']]);
});

test('Elements of known tools are found, also when they were there before', async() => {
    await start(multichoice(1, 'Capital of Austria?') + '<div id="solver-root"></div>', {selectors: ['not[valid', '#solver-root'], probes: []});
    await pass(mock, 4000);
    assert.deepEqual(events.map(({type, data}) => [type, data.kind]), [['injected_ui', 'signature']]);
});

test('Detection that gets no answer from the server disturbs nobody', async() => {
    for (const state of ['refused', 'down', 'garbage']) {
        await start(multichoice(1, 'Capital of Austria?'));
        server.state = state;
        await pass(mock, 5000);
        assert.deepEqual(events, []);
    }
});

test('Developer tools and a remote-controlled browser are noted once', async() => {
    await start(multichoice(1, 'Capital of Austria?'));
    window.outerWidth = window.innerWidth + 400;
    for (let i = 0; i < 3; i++) {
        send(window, 'resize');
        await pass(mock, 1000);
    }
    assert.deepEqual(types(), ['devtools']);
    page();
    navigator.webdriver = true;
    stub('quizaccess_shield/telemetry', {push: (type) => events.push({type}), call: async() => ({})});
    (await load('detector')).start({a: 7});
    assert.ok(types().includes('webdriver'));
});

test('The script in the page head notes an extension that draws into the page, and hands it over once', async() => {
    page();
    const made = [];
    window.Element.prototype.attachShadow = function(init) {
        made.push([this.tagName, init.mode]);
        return 'root';
    };
    const code = readFileSync(new URL('../../js/boot.js', import.meta.url), 'utf8');
    new Function('window', 'Element', code)(window, window.Element);
    const host = document.createElement('solver-box');
    assert.equal(host.attachShadow({mode: 'open'}), 'root');
    assert.deepEqual(window.quizaccessShieldBoot.drain(), []);

    const from = Error.prepareStackTrace;
    Error.prepareStackTrace = () => 'Error\n at x (chrome-extension://ABCdef/content.js:1:1)';
    host.attachShadow({mode: 'open'});
    host.attachShadow({mode: 'open'});
    Error.prepareStackTrace = from;
    assert.deepEqual(window.quizaccessShieldBoot.drain().map(({type, data}) => [type, data]),
        [['shadow_dom', {scheme: 'chrome-extension', id: 'abcdef', host: 'solver-box'}]]);
    assert.deepEqual(window.quizaccessShieldBoot.drain(), []);
    assert.equal(made.length, 3);
    delete window.Element.prototype.attachShadow;
});

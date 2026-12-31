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
 * The live console: cards, filters, findings that are replaced, and a server that does not answer.
 *
 * @module     quizaccess_shield/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, beforeEach, mock, test} from 'node:test';
import {load, page, refusal, seen, server, settle, template, text, type} from './kit/moodle.mjs';

const SERVICE = 'quizaccess_shield_get_live_hints';
const DETAIL = 'https://moodle.test/report.php?id=5&mode=attempt';

const student = (attemptid, fullname, more = {}) => ({attemptid, userid: attemptid + 100, fullname, status: 'clean', score: 0, inprogress: true,
    stale: false, bypass: false, answered: 1, total: 4, codes: [], lastseen: 1, ...more});
const finding = (attemptid, code, more = {}) => ({attemptid, code, severity: 'info', title: `Title of ${code}`, summary: `About ${code}`, slots: '', weight: 5,
    timemodified: 1, ...more});
const answer = (attempts, hints = [], servertime = 1000) => server.answers({[SERVICE]: {attempts, hints, servertime}});

const open = async(detailurl = DETAIL) => {
    page(template('live', {cmid: 5, interval: 10, detailurl}));
    const live = await load('proctor_live');
    return live;
};
const pass = async(seconds) => {
    for (let i = 0; i < seconds; i++) {
        mock.timers.tick(1000);
        await settle(6);
    }
};
const region = (name) => document.querySelector(`[data-region="${name}"]`);
const cards = () => [...region('qsh-grid').querySelectorAll('article')];
const names = () => cards().map((card) => ['Ann', 'Ben', 'Cleo', 'Dan'].find((name) => card.textContent.includes(name)));
const count = (name) => document.querySelector(`[data-count="${name}"]`).textContent;
const filter = async(name) => {
    document.querySelector(`[data-filter="${name}"]`).click();
    await settle();
};

beforeEach(() => mock.timers.enable({apis: ['setTimeout', 'setInterval', 'Date'], now: 1790000000000}));
afterEach(() => mock.timers.reset());

test('Each student has a card with progress and a link to the attempt', async() => {
    const live = await open();
    answer([student(1, 'Ann Lee', {status: 'flagged', score: 100}), student(2, 'Ben Roth', {answered: 2})]);
    await live.init();
    await settle();
    assert.deepEqual(names(), ['Ann', 'Ben']);
    assert.ok(cards()[0].textContent.includes('100'));
    assert.equal(cards()[0].querySelector('a').getAttribute('href'), `${DETAIL}&attempt=1`);
    assert.deepEqual([count('all'), count('flagged'), count('clean')], ['2', '1', '1']);
    assert.equal(region('qsh-grid').getAttribute('aria-busy'), 'false');
});

test('Somebody who may not open the reports gets no button that would be refused', async() => {
    const live = await open('');
    answer([student(1, 'Ann Lee')]);
    await live.init();
    await settle();
    assert.equal(cards().length, 1);
    assert.ok(!cards()[0].querySelector('a'));
});

test('Names and findings are shown as text', async() => {
    const live = await open();
    answer([student(1, 'Ann <img src=x onerror=alert(1)> & Co', {codes: ['war_probe_hit']})],
        [finding(1, 'war_probe_hit', {title: '<b>Tool</b>', summary: 'n<30 & more'})]);
    await live.init();
    await settle();
    assert.ok(!document.querySelector('.qsh-grid img, .qsh-grid li b'));
    assert.ok(cards()[0].textContent.includes('Ann <img src=x onerror=alert(1)> & Co'));
    assert.ok(cards()[0].textContent.includes('n<30 & more'));
});

test('Filters and search show the students they name, also after the next refresh', async() => {
    const live = await open();
    answer([student(1, 'Ann Lee', {status: 'flagged'}), student(2, 'Ben Roth', {status: 'review'}), student(3, 'Cleo Anders', {bypass: true})]);
    await live.init();
    await settle();
    await filter('review');
    assert.deepEqual(names(), ['Ben']);
    assert.equal(document.querySelector('[data-filter="review"]').getAttribute('aria-pressed'), 'true');
    assert.equal(document.querySelector('[data-filter="all"]').getAttribute('aria-pressed'), 'false');
    await pass(11);
    assert.deepEqual(names(), ['Ben']);
    await filter('bypass');
    assert.deepEqual(names(), ['Cleo']);
    await filter('all');
    type(region('qsh-search'), ' AN');
    await pass(1);
    assert.deepEqual(names(), ['Ann', 'Cleo']);
    type(region('qsh-search'), 'nobody');
    await pass(1);
    assert.equal(region('qsh-grid').textContent.trim(), text('noattemptslive'));
    // The numbers beside the filters count everybody.
    assert.equal(count('all'), '3');
});

test('A filter chosen while the page is loading does not claim that nobody is there', async() => {
    const live = await open();
    let arrive;
    server.answers({[SERVICE]: new Promise((resolve) => {
        arrive = resolve;
    })});
    await live.init();
    await filter('flagged');
    assert.ok(region('qsh-grid').textContent.includes(text('loading')));
    arrive({attempts: [student(1, 'Ann Lee', {status: 'flagged'}), student(2, 'Ben Roth')], hints: [], servertime: 1});
    await settle();
    assert.deepEqual(names(), ['Ann']);
});

test('Of two filters chosen quickly one after the other, the last one counts', async() => {
    const live = await open();
    answer([student(1, 'Ann Lee', {status: 'flagged'}), student(2, 'Ben Roth')]);
    await live.init();
    await settle();
    const templates = globalThis.stubsOfMoodle('core/templates');
    const original = templates.renderForPromise;
    const waiting = [];
    templates.renderForPromise = (...all) => new Promise((resolve) => waiting.push(() => resolve(original(...all))));
    await filter('flagged');
    await filter('clean');
    assert.equal(waiting.length, 2);
    waiting[1]();
    await settle();
    waiting[0]();
    await settle();
    assert.deepEqual(names(), ['Ben']);
});

test('Only new findings are asked for, and the serious ones come first', async() => {
    const live = await open();
    answer([student(1, 'Ann Lee', {codes: ['tab_blur', 'question_copy']})], [finding(1, 'tab_blur'), finding(1, 'question_copy', {weight: 15})]);
    await live.init();
    await settle();
    answer([student(1, 'Ann Lee', {codes: ['tab_blur', 'question_copy', 'webdriver']})], [finding(1, 'webdriver', {severity: 'critical'})], 1010);
    await pass(11);
    assert.deepEqual(server.named(SERVICE).map(({args}) => args.since), [0, 999]);
    const shown = [...cards()[0].querySelectorAll('li strong')].map((node) => node.textContent);
    assert.deepEqual(shown, ['Title of webdriver', 'Title of question_copy']);
    assert.ok(cards()[0].textContent.includes(text('morehints', undefined, '1')));
});

test('A finding that was replaced by a more exact one disappears from the card', async() => {
    const live = await open();
    answer([student(1, 'Ann Lee', {codes: ['question_copy']})], [finding(1, 'question_copy')]);
    await live.init();
    await settle();
    answer([student(1, 'Ann Lee', {codes: ['copy_blur_paste_cycle']})], [finding(1, 'copy_blur_paste_cycle', {severity: 'critical'})]);
    await pass(11);
    assert.deepEqual([...cards()[0].querySelectorAll('li strong')].map((node) => node.textContent), ['Title of copy_blur_paste_cycle']);
});

test('A refresh without news leaves the page and the keyboard focus alone', async() => {
    const live = await open();
    answer([student(1, 'Ann Lee'), student(2, 'Ben Roth')]);
    await live.init();
    await settle();
    const [, card] = cards();
    card.querySelector('a').focus();
    await pass(11);
    assert.ok(cards()[1] === card);
    // With news, the cards are new ones, and the same button has the focus.
    answer([student(2, 'Ben Roth', {score: 40}), student(1, 'Ann Lee')]);
    await pass(11);
    assert.ok(cards()[0] !== card);
    assert.equal(document.activeElement.getAttribute('href'), `${DETAIL}&attempt=2`);
});

for (const state of ['refused', 'down', 'garbage', 'hanging']) {
    test(`While the server is "${state}", the console says that the list is old and recovers by itself`, async() => {
        const live = await open();
        answer([student(1, 'Ann Lee')]);
        await live.init();
        await settle();
        assert.equal(region('qsh-offline').hidden, true);
        server.state = state;
        await pass(75);
        assert.equal(region('qsh-offline').hidden, false);
        assert.equal(region('qsh-offline').textContent, text('liveoffline'));
        assert.deepEqual(names(), ['Ann']);
        assert.deepEqual(seen.exceptions, []);
        server.state = 'ok';
        await pass(70);
        assert.equal(region('qsh-offline').hidden, true);
    });
}

test('A lost permission is reported once and not with every refresh', async() => {
    const live = await open();
    server.answers({[SERVICE]: refusal('nopermissions', 'No permission')});
    await live.init();
    await pass(200);
    assert.ok(server.requests.length > 2);
    assert.equal(seen.exceptions.length, 1);
});

test('A tab in the background asks nothing', async() => {
    const live = await open();
    answer([]);
    document.visibilityState = 'hidden';
    await live.init();
    await pass(60);
    assert.equal(server.requests.length, 0);
    document.visibilityState = 'visible';
    await pass(11);
    assert.equal(server.requests.length, 1);
});

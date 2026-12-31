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
 * Batched telemetry and the rolling heartbeat.
 *
 * @module     quizaccess_shield/telemetry
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Config from 'core/config';

const MAX_QUEUE = 400;
const MAX_BATCH = 60;
const MAX_BACKOFF = 120000;
/** Longest time to wait for the server. Without a limit, one request that is never answered would stop all later ones. */
const TIMEOUT = 60000;
/** Time for the other tabs to receive the new number before one of them may send. */
const HANDOVER = 300;

const state = {
    attemptid: 0,
    heartbeat: false,
    nonce: '',
    key: '',
    seq: 0,
    interval: 15000,
    backoff: 0,
    queue: [],
    /** Events of the request that has no answer yet. */
    sending: [],
    /** Called before the last events are sent. */
    leaving: [],
    busy: false,
    timer: null,
    channel: null,
};

/**
 * Keep the number for the next heartbeat, and pass it on to other tabs of the same attempt.
 *
 * The server accepts each number once and only the newest one. Tabs that do not know of each other would make the numbers of
 * each other invalid, and the attempt would seem to be interrupted.
 *
 * @param {string} nonce
 */
const keepNonce = (nonce) => {
    state.nonce = nonce;
    if (state.channel) {
        state.channel.postMessage(nonce);
    }
};

/**
 * The module core/ajax returns jQuery promises without finally(); wrap once.
 *
 * Without a session update, an ended session is an error here. Otherwise Moodle would replace the attempt with the login page,
 * and answers that are not saved yet would be lost. The server function extends the session itself.
 *
 * @param {string} methodname
 * @param {Object} args
 * @returns {Promise}
 */
export const call = (methodname, args) => Promise.resolve(Ajax.call([{methodname, args}], true, true, true, TIMEOUT)[0]);

/**
 * Hex encoding of a buffer.
 *
 * @param {ArrayBuffer} buffer
 * @returns {string}
 */
const hex = (buffer) => Array.from(new Uint8Array(buffer)).map((b) => b.toString(16).padStart(2, '0')).join('');

/**
 * HMAC-SHA256 of "attemptid:nonce:seq", or '' when SubtleCrypto is unavailable (plain http).
 *
 * @param {string} nonce
 * @param {number} seq
 * @returns {Promise<string>}
 */
const sign = async(nonce, seq) => {
    if (!state.key || !window.crypto || !window.crypto.subtle) {
        return '';
    }
    try {
        const encoder = new TextEncoder();
        const key = await window.crypto.subtle.importKey('raw', encoder.encode(state.key),
            {name: 'HMAC', hash: 'SHA-256'}, false, ['sign']);
        const signature = await window.crypto.subtle.sign('HMAC', key, encoder.encode(`${state.attemptid}:${nonce}:${seq}`));
        return hex(signature);
    } catch (e) {
        return '';
    }
};

/**
 * Run a piece of work while no other tab of the same attempt does.
 *
 * Tabs that send at the same moment use the same number, and the server refuses the second one. As both then wait equally long,
 * they would meet again and again. Without https the browser has no locks, and the tabs only differ in their waiting time.
 *
 * @param {Function} work returns a promise
 * @returns {Promise}
 */
const alone = async(work) => {
    if (!state.channel || !navigator.locks) {
        return work();
    }
    let started = false;
    try {
        return await navigator.locks.request(`quizaccess_shield-${state.attemptid}`, () => {
            started = true;
            return work();
        });
    } catch (e) {
        if (started) {
            throw e;
        }
        return work();
    }
};

/**
 * Plan the next flush.
 */
const schedule = () => {
    clearTimeout(state.timer);
    // Up to a second less, so that several tabs do not keep the same rhythm.
    state.timer = setTimeout(flush, state.interval + state.backoff - Math.round(Math.random() * 1000));
};

/**
 * Send events and, when enabled, a heartbeat with the newest number.
 *
 * @param {Object[]} events
 * @returns {Promise<void>}
 */
const send = async(events) => {
    const args = {attemptid: state.attemptid, events};
    if (state.heartbeat && state.nonce) {
        state.seq++;
        args.heartbeat = true;
        args.nonce = state.nonce;
        args.seq = state.seq;
        args.signature = await sign(state.nonce, state.seq);
    }
    const response = await call('quizaccess_shield_record_events', args);
    if (response.interval) {
        state.interval = response.interval * 1000;
    }
    if (response.nonce) {
        keepNonce(response.nonce);
        await new Promise((resolve) => setTimeout(resolve, HANDOVER));
    }
};

/**
 * Send what is waiting and plan the next time.
 *
 * @returns {Promise<void>}
 */
const flush = async() => {
    if (state.busy) {
        return;
    }
    if (!state.heartbeat && !state.queue.length) {
        schedule();
        return;
    }
    state.busy = true;
    const events = state.queue.splice(0, MAX_BATCH);
    state.sending = events;
    try {
        await alone(() => send(events));
        state.backoff = 0;
    } catch (e) {
        // Network trouble: keep the events and slow down. Students are not interrupted by messages.
        state.queue.unshift(...events);
        state.queue.splice(MAX_QUEUE);
        state.backoff = Math.min(MAX_BACKOFF, Math.max(5000, state.backoff * 2));
    } finally {
        state.sending = [];
        state.busy = false;
        schedule();
    }
};

/**
 * Hand a batch over to the browser, which sends it even when the page is gone.
 *
 * @param {Object[]} events
 * @returns {boolean} false when the browser takes no more
 */
const sendBeacon = (events) => {
    const url = `${Config.wwwroot}/lib/ajax/service.php?sesskey=${encodeURIComponent(Config.sesskey)}` +
        '&info=quizaccess_shield_record_events';
    const body = JSON.stringify([{index: 0, methodname: 'quizaccess_shield_record_events',
        args: {attemptid: state.attemptid, events}}]);
    try {
        return navigator.sendBeacon(url, body);
    } catch (e) {
        return false;
    }
};

/**
 * Send everything that is waiting while the page is hidden or goes away (navigation between quiz pages).
 */
const beacon = () => {
    if (!navigator.sendBeacon) {
        return;
    }
    while (state.queue.length) {
        const events = state.queue.splice(0, MAX_BATCH);
        if (!sendBeacon(events)) {
            state.queue.unshift(...events);
            return;
        }
    }
};

/**
 * The page goes away. A request without an answer is cut off by that, so its events are sent once more; the server keeps them once.
 */
const leave = () => {
    state.leaving.forEach((listener) => listener());
    state.queue.unshift(...state.sending);
    state.sending = [];
    beacon();
};

/**
 * Register work that has to be done before the last events of the page are sent.
 *
 * @param {Function} listener
 */
export const beforeLeaving = (listener) => {
    state.leaving.push(listener);
};

/**
 * Start telemetry.
 *
 * @param {Object} options
 * @param {number} options.attemptid
 * @param {boolean} options.heartbeat
 * @param {string} options.nonce
 * @param {string} options.key
 * @param {number} options.interval seconds
 */
export const init = ({attemptid, heartbeat, nonce, key, interval}) => {
    state.attemptid = attemptid;
    state.heartbeat = !!heartbeat;
    if (heartbeat && window.BroadcastChannel) {
        state.channel = new BroadcastChannel(`quizaccess_shield-${attemptid}`);
        state.channel.onmessage = (message) => {
            state.nonce = String(message.data);
        };
    }
    keepNonce(nonce || '');
    state.key = key || '';
    state.interval = Math.max(10, interval || 15) * 1000;
    window.addEventListener('pagehide', leave);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') {
            beacon();
        }
    });
    // First heartbeat soon after load, so that gaps are measured from the page that is open now.
    clearTimeout(state.timer);
    state.timer = setTimeout(flush, 3000);
};

/**
 * Queue an event. Evidence holds timings and counts only, never answer text.
 *
 * @param {string} type
 * @param {number} slot
 * @param {string} qtype
 * @param {Object} data
 * @param {number} [time] client time in ms
 */
export const push = (type, slot, qtype, data, time) => {
    state.queue.push({
        type,
        slot: slot || 0,
        qtype: qtype || '',
        data: JSON.stringify(data || {}),
        time: Math.round(time || Date.now()),
    });
    if (state.queue.length > MAX_QUEUE) {
        state.queue.splice(0, state.queue.length - MAX_QUEUE);
    }
};

/**
 * Attempt id of this page.
 *
 * @returns {number}
 */
export const attemptId = () => state.attemptid;

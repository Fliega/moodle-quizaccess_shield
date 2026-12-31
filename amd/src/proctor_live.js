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
 * Live proctor console: polling, cards, filters.
 *
 * @module     quizaccess_shield/proctor_live
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import Templates from 'core/templates';
import {getStrings} from 'core/str';

const STATUS_CLASS = {clean: 'text-bg-success', review: 'text-bg-warning', flagged: 'text-bg-danger'};
const SEVERITY_RANK = {critical: 0, warning: 1, info: 2};

const state = {
    root: null,
    cmid: 0,
    interval: 10000,
    since: 0,
    attempts: [],
    hints: new Map(),
    filter: 'all',
    search: '',
    labels: {},
    timer: null,
    failures: 0,
    /** Set after the first answer. Before it, an empty list would only say that nothing is known yet. */
    loaded: false,
    /** Number of the newest drawing. */
    drawing: 0,
    /** HTML of the cards on the page. */
    html: null,
};

/** Longest time to wait for the server, so that the console goes on after a request that is never answered. */
const TIMEOUT = 60000;

/**
 * Wrap jQuery promises from core/ajax.
 *
 * @param {string} methodname
 * @param {Object} args
 * @returns {Promise}
 */
const call = (methodname, args) => Promise.resolve(Ajax.call([{methodname, args}], true, true, false, TIMEOUT)[0]);

/**
 * Initials for the avatar circle.
 *
 * @param {string} name
 * @returns {string}
 */
const initials = (name) => name.split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0].toUpperCase()).join('');

/**
 * Whether a card passes the active filter and search.
 *
 * @param {Object} attempt
 * @returns {boolean}
 */
const visible = (attempt) => {
    if (state.search && !attempt.fullname.toLowerCase().includes(state.search)) {
        return false;
    }
    if (state.filter === 'all') {
        return true;
    }
    if (state.filter === 'bypass') {
        return attempt.bypass;
    }
    return attempt.status === state.filter;
};

/**
 * Render all cards.
 *
 * @returns {Promise<void>}
 */
const render = async() => {
    if (!state.loaded) {
        return;
    }
    state.drawing++;
    const drawing = state.drawing;
    const grid = state.root.querySelector('[data-region="qsh-grid"]');
    const detail = state.root.dataset.detailurl;
    const counts = {all: 0, flagged: 0, review: 0, clean: 0, bypass: 0};
    const contexts = [];
    state.attempts.forEach((attempt) => {
        counts.all++;
        counts[attempt.status] = (counts[attempt.status] || 0) + 1;
        if (attempt.bypass) {
            counts.bypass++;
        }
        if (!visible(attempt)) {
            return;
        }
        const hints = (state.hints.get(attempt.attemptid) || [])
            .slice()
            .sort((a, b) => (SEVERITY_RANK[a.severity] - SEVERITY_RANK[b.severity]) || (b.weight - a.weight));
        contexts.push({
            attemptid: attempt.attemptid,
            fullname: attempt.fullname,
            initials: initials(attempt.fullname),
            status: attempt.status,
            statuslabel: state.labels[attempt.status],
            statusclass: STATUS_CLASS[attempt.status] || 'text-bg-secondary',
            score: attempt.score,
            answered: attempt.answered,
            total: attempt.total,
            percent: attempt.total ? Math.min(100, Math.round((attempt.answered / attempt.total) * 100)) : 0,
            stale: attempt.stale,
            bypass: attempt.bypass,
            inprogress: attempt.inprogress,
            hints: hints.slice(0, 2),
            more: Math.max(0, hints.length - 2),
            detailurl: detail ? `${detail}&attempt=${attempt.attemptid}` : '',
        });
    });
    Object.keys(counts).forEach((key) => {
        const badge = state.root.querySelector(`[data-count="${key}"]`);
        if (badge) {
            badge.textContent = String(counts[key]);
        }
    });
    const rendered = await Promise.all(contexts.map(
        (context) => Templates.renderForPromise('quizaccess_shield/live_card', context)));
    if (drawing !== state.drawing) {
        // Another filter was chosen, or newer data arrived, while the cards were made.
        return;
    }
    const html = rendered.map((item) => item.html).join('');
    if (html === state.html) {
        // Screen readers read out what is replaced here, and the focus would be lost.
        return;
    }
    state.html = html;
    const focused = grid.contains(document.activeElement) ? document.activeElement.getAttribute('href') : null;
    if (html) {
        grid.innerHTML = html;
    } else {
        const empty = document.createElement('p');
        empty.className = 'text-body-secondary';
        empty.textContent = state.labels.empty;
        grid.replaceChildren(empty);
    }
    grid.setAttribute('aria-busy', 'false');
    const link = focused && Array.from(grid.querySelectorAll('a')).find((item) => item.getAttribute('href') === focused);
    if (link) {
        link.focus();
    }
};

/**
 * Say that the list may be out of date, or take that back.
 *
 * @param {boolean} offline
 */
const showOffline = (offline) => {
    const note = state.root.querySelector('[data-region="qsh-offline"]');
    note.hidden = !offline;
    note.textContent = offline ? state.labels.offline : '';
};

/**
 * Fetch new state and schedule the next poll.
 *
 * @returns {Promise<void>}
 */
const poll = async() => {
    clearTimeout(state.timer);
    if (document.hidden) {
        state.timer = setTimeout(poll, state.interval);
        return;
    }
    try {
        const result = await call('quizaccess_shield_get_live_hints', {cmid: state.cmid, since: state.since});
        state.attempts = result.attempts;
        result.hints.forEach((hint) => {
            const list = (state.hints.get(hint.attemptid) || []).filter((item) => item.code !== hint.code);
            list.push(hint);
            state.hints.set(hint.attemptid, list);
        });
        // A finding can be replaced by a more exact one, and attempts leave the list some time after their end.
        const codes = new Map(result.attempts.map((attempt) => [attempt.attemptid, attempt.codes]));
        state.hints.forEach((list, attemptid) => {
            state.hints.set(attemptid, list.filter((hint) => (codes.get(attemptid) || []).includes(hint.code)));
        });
        state.since = result.servertime - 1;
        state.failures = 0;
        state.loaded = true;
        showOffline(false);
        await render();
        const updated = state.root.querySelector('[data-region="qsh-updated"]');
        if (updated) {
            updated.textContent = `${state.labels.updated} ${new Date().toLocaleTimeString()}`;
        }
    } catch (error) {
        state.failures++;
        if (!error.errorcode) {
            showOffline(true);
        } else if (state.failures === 1) {
            Notification.exception(error);
        }
    }
    state.timer = setTimeout(poll, state.interval * Math.min(6, 1 + state.failures));
};

/**
 * Filter pills and search.
 */
const bindControls = () => {
    state.root.querySelectorAll('[data-filter]').forEach((button) => {
        button.addEventListener('click', () => {
            state.filter = button.dataset.filter;
            state.root.querySelectorAll('[data-filter]').forEach((other) => {
                const active = other === button;
                other.setAttribute('aria-pressed', active ? 'true' : 'false');
                other.classList.toggle('active', active);
            });
            render();
        });
    });
    const search = state.root.querySelector('[data-region="qsh-search"]');
    if (search) {
        let timer = null;
        search.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(() => {
                state.search = search.value.trim().toLowerCase();
                render();
            }, 200);
        });
    }
};

/**
 * Start the console.
 *
 * @returns {Promise<void>}
 */
export const init = async() => {
    state.root = document.querySelector('[data-region="qsh-live"]');
    if (!state.root) {
        return;
    }
    state.cmid = parseInt(state.root.dataset.cmid, 10);
    state.interval = Math.max(5, parseInt(state.root.dataset.interval, 10) || 10) * 1000;
    const strings = await getStrings([
        {key: 'status_clean', component: 'quizaccess_shield'},
        {key: 'status_review', component: 'quizaccess_shield'},
        {key: 'status_flagged', component: 'quizaccess_shield'},
        {key: 'lastupdated', component: 'quizaccess_shield'},
        {key: 'noattemptslive', component: 'quizaccess_shield'},
        {key: 'liveoffline', component: 'quizaccess_shield'},
    ]);
    state.labels = {clean: strings[0], review: strings[1], flagged: strings[2], updated: strings[3], empty: strings[4],
        offline: strings[5]};
    bindControls();
    poll();
};

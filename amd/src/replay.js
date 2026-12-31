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
 * Essay construction replay: timeline chart and scrubber.
 *
 * @module     quizaccess_shield/replay
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import {getString, getStrings} from 'core/str';

const SVG = 'http://www.w3.org/2000/svg';
const COLOURS = {typed: 'var(--bs-primary)', pasted: 'var(--bs-danger)', deleted: 'var(--bs-secondary-color)',
    idle: 'var(--bs-border-color)'};

/** Longest time to wait for the server, so that the button works again after a request that is never answered. */
const TIMEOUT = 30000;

/** Shown when the server cannot be reached. Loaded with the page, because then no text can be loaded any more. */
let offline = '';

/**
 * Wrap jQuery promises from core/ajax.
 *
 * @param {string} methodname
 * @param {Object} args
 * @returns {Promise}
 */
const call = (methodname, args) => Promise.resolve(Ajax.call([{methodname, args}], true, true, false, TIMEOUT)[0]);

/**
 * Create an SVG element.
 *
 * @param {string} tag
 * @param {Object} attributes
 * @returns {SVGElement}
 */
const svg = (tag, attributes) => {
    const element = document.createElementNS(SVG, tag);
    Object.entries(attributes).forEach(([key, value]) => element.setAttribute(key, String(value)));
    return element;
};

/**
 * Draw the timeline.
 *
 * @param {HTMLElement} body
 * @param {Object} data
 * @param {Object} labels
 */
const draw = (body, data, labels) => {
    body.textContent = '';
    const snapshots = data.snapshots;
    if (!snapshots.length) {
        body.textContent = labels.empty;
        return;
    }
    const width = 640;
    const height = 160;
    const pad = 24;
    const maxx = Math.max(1, snapshots[snapshots.length - 1].offset);
    const maxy = Math.max(1, ...snapshots.map((s) => s.chars));
    const x = (offset) => pad + (offset / maxx) * (width - 2 * pad);
    const y = (chars) => height - pad - (chars / maxy) * (height - 2 * pad);

    const chart = svg('svg', {viewBox: `0 0 ${width} ${height}`, "class": 'qsh-replay-chart', role: 'img',
        'aria-label': labels.summary});
    chart.appendChild(svg('line', {x1: pad, y1: height - pad, x2: width - pad, y2: height - pad,
        stroke: 'var(--bs-border-color)'}));
    for (let i = 1; i < snapshots.length; i++) {
        const a = snapshots[i - 1];
        const b = snapshots[i];
        chart.appendChild(svg('line', {x1: x(a.offset), y1: y(a.chars), x2: x(b.offset), y2: y(b.chars),
            stroke: COLOURS[b.delta] || COLOURS.idle, 'stroke-width': b.delta === 'pasted' ? 4 : 2}));
    }
    const cursor = svg('circle', {cx: x(0), cy: y(snapshots[0].chars), r: 5, fill: 'var(--bs-body-color)'});
    chart.appendChild(cursor);

    const summary = document.createElement('p');
    summary.className = 'small mt-2';
    summary.textContent = labels.summary;

    const legend = document.createElement('p');
    legend.className = 'small text-body-secondary';
    legend.textContent = labels.legend;

    const range = document.createElement('input');
    range.type = 'range';
    range.className = 'form-range';
    range.min = '0';
    range.max = String(snapshots.length - 1);
    range.value = '0';
    range.setAttribute('aria-label', labels.scrubber);

    const readout = document.createElement('p');
    readout.className = 'small mb-0';
    readout.setAttribute('aria-live', 'polite');

    const update = () => {
        const s = snapshots[parseInt(range.value, 10)];
        cursor.setAttribute('cx', String(x(s.offset)));
        cursor.setAttribute('cy', String(y(s.chars)));
        const seconds = Math.round(s.offset / 1000);
        readout.textContent = `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')} · ` +
            `${s.chars} · ${labels[s.delta] || s.delta}${s.wpm ? ' · ' + s.wpm + ' ' + labels.wpm : ''}`;
    };
    range.addEventListener('input', update);
    update();
    body.append(chart, range, readout, summary, legend);
};

/**
 * Load the timeline for one essay.
 *
 * @param {HTMLElement} section
 * @param {HTMLButtonElement} button
 * @returns {Promise<void>}
 */
const load = async(section, button) => {
    const body = section.querySelector('[data-region="qsh-replay-body"]');
    button.disabled = true;
    body.textContent = '';
    try {
        const data = await call('quizaccess_shield_get_essay_replay', {
            attemptid: parseInt(section.dataset.attemptid, 10),
            slot: parseInt(section.dataset.slot, 10),
        });
        const strings = await getStrings([
            {key: 'replaysummary', component: 'quizaccess_shield', param: {typed: data.typed, pasted: data.pasted}},
            {key: 'replaylegend', component: 'quizaccess_shield'},
            {key: 'replayscrubber', component: 'quizaccess_shield'},
            {key: 'replayempty', component: 'quizaccess_shield'},
            {key: 'delta_typed', component: 'quizaccess_shield'},
            {key: 'delta_pasted', component: 'quizaccess_shield'},
            {key: 'delta_deleted', component: 'quizaccess_shield'},
            {key: 'delta_idle', component: 'quizaccess_shield'},
            {key: 'wordsperminute', component: 'quizaccess_shield'},
        ]);
        draw(body, data, {
            summary: strings[0], legend: strings[1], scrubber: strings[2], empty: strings[3],
            typed: strings[4], pasted: strings[5], deleted: strings[6], idle: strings[7], wpm: strings[8],
        });
        button.hidden = true;
    } catch (error) {
        button.disabled = false;
        if (error.errorcode || !offline) {
            Notification.exception(error);
            return;
        }
        const message = document.createElement('p');
        message.className = 'text-danger mb-0';
        message.setAttribute('role', 'alert');
        message.textContent = offline;
        body.replaceChildren(message);
    }
};

/**
 * Bind replay buttons.
 */
export const init = () => {
    getString('replayerror', 'quizaccess_shield').then((text) => {
        offline = text;
        return text;
    }).catch(() => {
        // Without the text, the general message of Moodle is shown.
    });
    document.querySelectorAll('[data-region="qsh-replay"]').forEach((section) => {
        const button = section.querySelector('[data-action="qsh-load-replay"]');
        if (button && !button.dataset.bound) {
            button.dataset.bound = '1';
            button.addEventListener('click', () => load(section, button));
        }
    });
};

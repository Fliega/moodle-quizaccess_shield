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
 * Anti-scraping: canary watermark, homoglyphs, honeypots, decoys, order scrambling, canvas mode.
 *
 * @module     quizaccess_shield/antiscrape
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable no-bitwise */

import {getString} from 'core/str';
import * as Scope from 'quizaccess_shield/scope';

/** Never touch text inside these (.sr-only covers older themes and user content). */
const SKIP = 'code, pre, script, style, textarea, input, select, option, .MathJax, .MathJax_Preview, mjx-container, ' +
    '.filter_mathjaxloader_equation, .nolink, [data-qsh-skip], .accesshide, .visually-hidden, .sr-only, .qsh-hp';
/** TeX not yet typeset by MathJax must stay intact. */
const TEX = /\\\(|\\\[|\$\$|\\begin\{/;
/** Latin letters and Cyrillic look-alikes. Mirrors watermark::HOMOGLYPHS in PHP. */
const HOMOGLYPHS = {
    a: 'а', e: 'е', o: 'о', c: 'с', p: 'р', x: 'х', y: 'у',
    A: 'А', E: 'Е', O: 'О', C: 'С', P: 'Р', B: 'В', H: 'Н',
    K: 'К', M: 'М', T: 'Т', X: 'Х',
};
const ZW0 = '​';
const ZW1 = '‌';
const MARK = '⁣';

/**
 * 32-bit FNV-1a over UTF-8 bytes. Mirrors watermark::fnv1a() in PHP.
 *
 * @param {string} input
 * @returns {number}
 */
export const fnv1a = (input) => {
    const bytes = new TextEncoder().encode(input);
    let hash = 0x811C9DC5;
    for (let i = 0; i < bytes.length; i++) {
        hash ^= bytes[i];
        hash = Math.imul(hash, 0x01000193) >>> 0;
    }
    return hash >>> 0;
};

/**
 * Index of the letter swapped in a word, or -1. Mirrors watermark::plan() in PHP.
 *
 * @param {string} seed
 * @param {string} word Latin letters only
 * @returns {number}
 */
export const plan = (seed, word) => {
    if (word.length < 4 || !/^[A-Za-z]+$/.test(word)) {
        return -1;
    }
    const hash = fnv1a(seed + '|' + word.toLowerCase());
    if (hash % 3 !== 0) {
        return -1;
    }
    const candidates = [];
    for (let i = 0; i < word.length; i++) {
        if (HOMOGLYPHS[word[i]]) {
            candidates.push(i);
        }
    }
    return candidates.length ? candidates[(hash >>> 8) % candidates.length] : -1;
};

/**
 * Apply homoglyphs to a string.
 *
 * @param {string} seed
 * @param {string} text
 * @returns {string}
 */
export const applyHomoglyphs = (seed, text) => text.replace(/[A-Za-z]{4,}/g, (word) => {
    const index = plan(seed, word);
    return index < 0 ? word : word.slice(0, index) + HOMOGLYPHS[word[index]] + word.slice(index + 1);
});

/**
 * Canary string from payload bits.
 *
 * @param {string} bits
 * @returns {string}
 */
export const canary = (bits) => MARK + bits.replace(/0/g, ZW0).replace(/1/g, ZW1) + MARK;

/**
 * Seeded pseudo-random generator (mulberry32).
 *
 * @param {number} seed
 * @returns {Function}
 */
const random = (seed) => {
    let a = seed >>> 0;
    return () => {
        a = (a + 0x6D2B79F5) >>> 0;
        let t = a;
        t = Math.imul(t ^ (t >>> 15), t | 1);
        t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
};

/**
 * Text nodes that may be changed.
 *
 * @param {Element} root
 * @returns {Text[]}
 */
const textNodes = (root) => {
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
        acceptNode: (node) => {
            const parent = node.parentElement;
            if (!parent || parent.closest(SKIP) || TEX.test(node.nodeValue) || !node.nodeValue.trim()) {
                return NodeFilter.FILTER_REJECT;
            }
            return NodeFilter.FILTER_ACCEPT;
        },
    });
    const nodes = [];
    while (walker.nextNode()) {
        nodes.push(walker.currentNode);
    }
    return nodes;
};

/**
 * Insert the canary at the first and last suitable places of the question text.
 *
 * @param {Element} qtext
 * @param {string} mark
 */
const insertCanary = (qtext, mark) => {
    const nodes = textNodes(qtext).filter((node) => node.nodeValue.length >= 12 && node.nodeValue.includes(' '));
    const targets = nodes.length > 1 ? [nodes[0], nodes[nodes.length - 1]] : nodes;
    targets.forEach((node) => {
        const value = node.nodeValue;
        const at = value.indexOf(' ', Math.floor(value.length / 3));
        const position = at > 0 ? at : value.indexOf(' ');
        node.nodeValue = value.slice(0, position) + mark + value.slice(position);
    });
};

/**
 * Hidden instruction for language-model solvers, with the attempt marker.
 *
 * @param {Element} qtext
 * @param {string} marker
 * @returns {Promise<void>}
 */
const insertHoneypot = async(qtext, marker) => {
    const text = await getString('honeypottext', 'quizaccess_shield', marker);
    const span = document.createElement('span');
    span.className = 'qsh-hp';
    span.dataset.qshHp = '1';
    span.setAttribute('aria-hidden', 'true');
    span.textContent = ' ' + text + ' ';
    const host = qtext.querySelector('p') || qtext;
    host.appendChild(span);
};

/**
 * Hidden decoy option that no person can see or reach.
 *
 * @param {HTMLElement} que
 * @param {number} slot
 * @param {Function} rand
 * @returns {Promise<void>}
 */
const insertDecoy = async(que, slot, rand) => {
    const answer = que.querySelector('.answer');
    const existing = answer ? answer.querySelector('input[type="radio"], input[type="checkbox"]') : null;
    if (!answer || !existing) {
        return;
    }
    const label = await getString('decoyoption', 'quizaccess_shield');
    const wrapper = document.createElement('div');
    wrapper.className = 'qsh-decoy';
    wrapper.hidden = true;
    wrapper.setAttribute('aria-hidden', 'true');
    const input = document.createElement('input');
    // No name: the decoy is never submitted with the answer.
    input.type = existing.type;
    input.tabIndex = -1;
    input.dataset.qshDecoy = String(slot);
    input.id = `qsh-decoy-${slot}`;
    const text = document.createElement('label');
    text.htmlFor = input.id;
    text.textContent = label;
    wrapper.append(input, text);
    const options = Array.from(answer.children);
    const before = options[Math.floor(rand() * (options.length + 1))] || null;
    answer.insertBefore(wrapper, before);
};

/**
 * Split plain paragraphs into chunks shown in reading order by CSS but stored shuffled in the DOM.
 *
 * @param {Element} qtext
 * @param {Function} rand
 */
const scramble = (qtext, rand) => {
    const blocks = qtext.querySelectorAll('p').length ? Array.from(qtext.querySelectorAll('p')) : [qtext];
    blocks.forEach((block) => {
        const plain = Array.from(block.childNodes).every((node) => node.nodeType === 3);
        const text = block.textContent;
        if (!plain || text.length < 40 || TEX.test(text) || block.closest(SKIP)) {
            return;
        }
        const tokens = text.split(/(\s+)/);
        const chunks = [];
        for (let i = 0; i < tokens.length; i += 6) {
            chunks.push(tokens.slice(i, i + 6).join(''));
        }
        const spans = chunks.map((chunk, index) => {
            const span = document.createElement('span');
            span.className = 'qsh-chunk';
            span.style.order = String(index);
            span.textContent = chunk;
            return span;
        });
        for (let i = spans.length - 1; i > 0; i--) {
            const j = Math.floor(rand() * (i + 1));
            [spans[i], spans[j]] = [spans[j], spans[i]];
        }
        block.textContent = '';
        block.classList.add('qsh-scrambled');
        spans.forEach((span) => block.appendChild(span));
    });
};

/**
 * Whether question text is simple enough for canvas rendering.
 *
 * @param {Element} qtext
 * @returns {boolean}
 */
const canvasEligible = (qtext) => {
    if (qtext.querySelector('img, table, iframe, input, select, textarea, a, svg, video, audio, sub, sup, math, ' +
            'mjx-container, .MathJax, code, pre, ul, ol')) {
        return false;
    }
    const text = qtext.textContent || '';
    return text.length > 0 && text.length <= 3000 && !TEX.test(text);
};

/**
 * Render question text on a canvas with a faint per-attempt noise pattern.
 *
 * @param {Element} qtext
 * @param {string} seed
 * @param {number} slot
 * @returns {Promise<void>}
 */
const rasterise = async(qtext, seed, slot) => {
    const style = window.getComputedStyle(qtext);
    const paragraphs = (qtext.querySelectorAll('p').length ? Array.from(qtext.querySelectorAll('p')) : [qtext])
        .map((p) => (p.textContent || '').replace(/\s+/g, ' ').trim()).filter(Boolean);
    const alt = await getString('canvasalt', 'quizaccess_shield');
    const canvas = document.createElement('canvas');
    canvas.className = 'qsh-canvas';
    canvas.setAttribute('role', 'img');
    canvas.setAttribute('aria-label', alt);
    qtext.textContent = '';
    qtext.appendChild(canvas);

    const draw = () => {
        const width = Math.max(200, qtext.clientWidth);
        const font = `${style.fontStyle} ${style.fontWeight} ${style.fontSize} ${style.fontFamily}`;
        const fontsize = parseFloat(style.fontSize) || 16;
        const lineheight = parseFloat(style.lineHeight) || fontsize * 1.5;
        const ctx = canvas.getContext('2d');
        ctx.font = font;
        const lines = [];
        paragraphs.forEach((paragraph, index) => {
            let line = '';
            paragraph.split(' ').forEach((word) => {
                const test = line ? line + ' ' + word : word;
                if (ctx.measureText(test).width > width && line) {
                    lines.push(line);
                    line = word;
                } else {
                    line = test;
                }
            });
            lines.push(line);
            if (index < paragraphs.length - 1) {
                lines.push('');
            }
        });
        const ratio = window.devicePixelRatio || 1;
        const height = Math.ceil(lines.length * lineheight + fontsize * 0.5);
        canvas.width = Math.round(width * ratio);
        canvas.height = Math.round(height * ratio);
        canvas.style.width = width + 'px';
        canvas.style.height = height + 'px';
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        ctx.font = font;
        ctx.fillStyle = style.color;
        ctx.textBaseline = 'top';
        // The canvas inherits the direction, so right-to-left lines start at the right edge.
        const start = style.direction === 'rtl' ? width : 0;
        lines.forEach((text, i) => ctx.fillText(text, start, i * lineheight + (lineheight - fontsize) / 2));
        // Faint noise unique to the attempt: screenshots can be traced, text extraction gets harder.
        const rand = random(fnv1a(seed + '|canvas|' + slot));
        ctx.fillStyle = style.color;
        ctx.globalAlpha = 0.05;
        const dots = Math.floor((width * height) / 900);
        for (let i = 0; i < dots; i++) {
            ctx.fillRect(Math.floor(rand() * width), Math.floor(rand() * height), 1, 1);
        }
        ctx.globalAlpha = 1;
    };
    draw();
    if ('ResizeObserver' in window) {
        let last = qtext.clientWidth;
        let timer = null;
        new ResizeObserver(() => {
            if (Math.abs(qtext.clientWidth - last) < 4) {
                return;
            }
            last = qtext.clientWidth;
            clearTimeout(timer);
            timer = setTimeout(draw, 150);
        }).observe(qtext);
    }
};

/**
 * Give the question text a per-attempt class name instead of .qtext, keeping its look.
 *
 * @param {Element} qtext
 * @param {string} seed
 */
const alias = (qtext, seed) => {
    const style = window.getComputedStyle(qtext);
    ['marginTop', 'marginBottom', 'fontSize', 'lineHeight', 'fontWeight', 'color'].forEach((property) => {
        qtext.style[property] = style[property];
    });
    qtext.dataset.qshQtext = '1';
    qtext.classList.remove('qtext');
    qtext.classList.add('qtext_' + seed.slice(0, 5));
};

/**
 * Apply anti-scraping to every monitored question on the page.
 *
 * @param {Object} config client configuration from the server
 * @returns {Promise<void>}
 */
export const apply = async(config) => {
    const features = config.f || {};
    const seed = config.s || '';
    const mark = config.b ? canary(config.b) : '';
    const jobs = [];
    Scope.monitoredQuestions().forEach((que) => {
        const slot = Scope.slotOf(que);
        const qtype = Scope.qtypeOf(que);
        const rand = random(fnv1a(seed + '|' + slot));
        const qtext = que.querySelector('.qtext');
        if (qtext) {
            if (features.cv && canvasEligible(qtext)) {
                jobs.push(rasterise(qtext, seed, slot));
            } else {
                if (features.hg) {
                    const labels = Array.from(que.querySelectorAll('.answer [data-region="answer-label"], .answer label'));
                    [qtext, ...labels].forEach((root) => textNodes(root).forEach((node) => {
                        node.nodeValue = applyHomoglyphs(seed, node.nodeValue);
                    }));
                }
                if (mark) {
                    insertCanary(qtext, mark);
                }
                if (features.hp && config.m) {
                    jobs.push(insertHoneypot(qtext, config.m));
                }
                if (features.sc) {
                    scramble(qtext, rand);
                }
                if (features.al) {
                    alias(qtext, seed);
                }
            }
        }
        if (features.dc && (qtype === 'multichoice' || qtype === 'truefalse')) {
            jobs.push(insertDecoy(que, slot, rand));
        }
    });
    await Promise.all(jobs);
};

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
 * Early boot traps for quizaccess_shield, loaded in the page head before other scripts.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable no-restricted-globals */
(function() {
    'use strict';

    if (window.quizaccessShieldBoot) {
        return;
    }

    var queue = [];
    var seen = {};
    var EXTENSION = /(chrome-extension|moz-extension|safari-web-extension|ms-browser-extension):\/\/([A-Za-z0-9\-_{}]+)/;

    var record = function(type, data) {
        var key = type + ':' + (data.id || '');
        if (seen[key] || queue.length >= 100) {
            return;
        }
        seen[key] = true;
        queue.push({type: type, data: data, time: Date.now()});
    };

    // Scripts that an extension injects into the page itself (not its isolated content-script world)
    // carry their extension URL in the stack. Content scripts in an isolated world use their own copy of
    // the prototypes and are not seen here; detector.js covers them through the DOM.
    var original = Element.prototype.attachShadow;
    if (typeof original === 'function') {
        var wrapped = function attachShadow(init) {
            try {
                var match = String(new Error().stack || '').match(EXTENSION);
                if (match) {
                    record('shadow_dom', {
                        scheme: match[1].toLowerCase(),
                        id: match[2].toLowerCase().slice(0, 64),
                        host: this && this.tagName ? this.tagName.toLowerCase().slice(0, 40) : ''
                    });
                }
            } catch (e) {
                // Never break the caller.
            }
            return original.call(this, init);
        };
        try {
            wrapped.toString = function() {
                return original.toString();
            };
        } catch (e) {
            // Ignore: cosmetic only.
        }
        Element.prototype.attachShadow = wrapped;
    }

    Object.defineProperty(window, 'quizaccessShieldBoot', {
        value: Object.freeze({
            started: Date.now(),
            drain: function() {
                return queue.splice(0, queue.length);
            }
        }),
        writable: false,
        configurable: false,
        enumerable: false
    });
})();

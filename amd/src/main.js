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
 * Entry point on quiz attempt pages.
 *
 * @module     quizaccess_shield/main
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as Antiscrape from 'quizaccess_shield/antiscrape';
import * as Detector from 'quizaccess_shield/detector';
import * as Forensics from 'quizaccess_shield/forensics';
import * as Scope from 'quizaccess_shield/scope';
import * as Telemetry from 'quizaccess_shield/telemetry';

let started = false;

/**
 * Start Shield on an attempt or summary page.
 *
 * @param {Object} config compact configuration from attempt_manager::client_config()
 */
export const init = (config) => {
    if (started || !config || !config.a) {
        return;
    }
    started = true;
    Scope.configure(config.q, config.x);
    Telemetry.init({attemptid: config.a, heartbeat: !!config.hb, nonce: config.n, key: config.k, interval: config.iv});
    Detector.start(config);
    // Forensics first: it measures question length before antiscrape changes the text.
    Forensics.start(config);
    if (!config.by && config.s) {
        Antiscrape.apply(config).catch(() => {
            // Leave the question as rendered by Moodle if anything fails.
        });
    }
};

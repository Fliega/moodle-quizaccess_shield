<?php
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
 * Leak decoder form.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Text input for the leak decoder.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class decoder_form extends \moodleform {
    /** Max accepted length in characters. */
    public const MAX_CHARS = 200000;

    /**
     * Definition.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id', $this->_customdata['cmid'] ?? 0);
        $mform->setType('id', PARAM_INT);
        $mform->addElement(
            'textarea',
            'leaked',
            get_string('leakedtext', 'quizaccess_shield'),
            ['rows' => 14, 'cols' => 80, 'class' => 'qsh-decoder-input', 'spellcheck' => 'false']
        );
        $mform->setType('leaked', PARAM_RAW);
        $mform->addRule('leaked', null, 'required', null, 'client');
        $mform->addHelpButton('leaked', 'leakedtext', 'quizaccess_shield');
        if (!empty($this->_customdata['cmid'])) {
            $mform->addElement('advcheckbox', 'homoglyphscan', get_string('homoglyphscan', 'quizaccess_shield'));
            $mform->setDefault('homoglyphscan', 1);
            $mform->addHelpButton('homoglyphscan', 'homoglyphscan', 'quizaccess_shield');
        }
        $this->add_action_buttons(false, get_string('decode', 'quizaccess_shield'));
    }

    /**
     * Validation.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (\core_text::strlen((string)($data['leaked'] ?? '')) > self::MAX_CHARS) {
            $errors['leaked'] = get_string('error_toolong', 'quizaccess_shield', self::MAX_CHARS);
        }
        return $errors;
    }
}

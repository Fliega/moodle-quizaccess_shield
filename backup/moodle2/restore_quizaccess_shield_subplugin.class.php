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
 * Restore of Shield settings and attempt telemetry.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/quiz/backup/moodle2/restore_mod_quiz_access_subplugin.class.php');

/**
 * Restores per-quiz settings and attempt telemetry.
 *
 * The quiz step inserts attempts only once their question usage is restored. Usages come before this
 * subplugin in the XML, so the attempt mapping normally exists; if it does not, the data is parked in the
 * id table and attached after the activity is restored.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_quizaccess_shield_subplugin extends restore_mod_quiz_access_subplugin {
    /** @var int|null new quiz attempt id of the attempt being processed, null when parked */
    protected $currentattemptid = null;

    /** @var int old id of the Shield attempt being processed */
    protected $currentold = 0;

    /** @var int[] New event id => old attempt id of the partner, for partners restored later. */
    protected $partners = [];

    /**
     * Quiz-level paths.
     *
     * @return restore_path_element[]
     */
    protected function define_quiz_subplugin_structure() {
        return [new restore_path_element('quizaccess_shield_settings', $this->get_pathfor('/quizaccess_shield_settings'))];
    }

    /**
     * Restore settings.
     *
     * @param array $data
     * @return void
     */
    public function process_quizaccess_shield_settings($data) {
        global $DB;
        $data = (object)$data;
        $data->quizid = $this->get_new_parentid('quiz');
        // The file can have been edited: same limits as the settings form.
        if (isset($data->tier)) {
            $data->tier = max(1, min(3, (int)$data->tier));
        }
        foreach (['enabled', 'honeypot', 'decoy', 'scramble', 'canvas'] as $name) {
            if (isset($data->$name)) {
                $data->$name = (int)!empty($data->$name);
            }
        }
        if ((int)($data->tier ?? 1) < 3) {
            $data->canvas = 0;
        }
        $data->collusionrun = 0;
        $data->timemodified = time();
        unset($data->id);
        if (!$DB->record_exists('quizaccess_shield_settings', ['quizid' => $data->quizid])) {
            $DB->insert_record('quizaccess_shield_settings', $data);
        }
    }

    /**
     * Attempt-level paths.
     *
     * @return restore_path_element[]
     */
    protected function define_attempt_subplugin_structure() {
        $base = '/quizaccess_shield_attempt';
        return [
            new restore_path_element('quizaccess_shield_attempt', $this->get_pathfor($base)),
            new restore_path_element('quizaccess_shield_event', $this->get_pathfor($base . '/quizaccess_shield_event')),
            new restore_path_element('quizaccess_shield_hint', $this->get_pathfor($base . '/quizaccess_shield_hint')),
            new restore_path_element('quizaccess_shield_snapshot', $this->get_pathfor($base . '/quizaccess_shield_snapshot')),
        ];
    }

    /**
     * Restore a Shield attempt record.
     *
     * @param array $data
     * @return void
     */
    public function process_quizaccess_shield_attempt($data) {
        $data = (object)$data;
        $this->currentold = (int)$data->id;
        $this->currentattemptid = null;
        $userid = $this->get_mappingid('user', $data->userid);
        if (!$userid) {
            // Author not in this restore: skip rather than attach to the wrong person.
            $this->currentold = 0;
            return;
        }
        $data->userid = $userid;
        $data->quizid = $this->get_new_parentid('quiz');
        $data->oldattemptid = $this->get_old_parentid('quiz_attempt');
        $newattemptid = $this->get_mappingid('quiz_attempt', $data->oldattemptid);
        if ($newattemptid) {
            $this->currentattemptid = (int)$newattemptid;
            $this->insert_attempt($data, (int)$newattemptid);
        } else {
            restore_dbops::set_backup_ids_record(
                $this->get_restoreid(),
                'qsh_attempt',
                $this->currentold,
                0,
                null,
                null,
                $data
            );
        }
    }

    /**
     * Restore an event.
     *
     * @param array $data
     * @return void
     */
    public function process_quizaccess_shield_event($data) {
        $this->child('events', (object)$data);
    }

    /**
     * Restore a hint.
     *
     * @param array $data
     * @return void
     */
    public function process_quizaccess_shield_hint($data) {
        $this->child('hints', (object)$data);
    }

    /**
     * Restore a snapshot.
     *
     * @param array $data
     * @return void
     */
    public function process_quizaccess_shield_snapshot($data) {
        $this->child('snapshots', (object)$data);
    }

    /**
     * Replace the ids of the other student in a collusion event or hint, which are different after a restore.
     *
     * The finding stays when the other student was not restored, but names nobody.
     *
     * @param string $table events, hints or snapshots
     * @param stdClass $data
     * @return int old id of the partner attempt if it is not restored yet, else 0
     */
    protected function map_partner(string $table, stdClass $data): int {
        if ($table === 'hints' && $data->hintcode === 'peer_collusion') {
            $params = json_decode((string)$data->params, true) ?: [];
            $params['partner'] = (int)$this->get_mappingid('user', (int)($params['partner'] ?? 0));
            $data->params = json_encode($params);
        }
        if ($table !== 'events' || $data->eventtype !== 'peer_collusion') {
            return 0;
        }
        $evidence = json_decode((string)$data->evidence, true) ?: [];
        $oldattemptid = (int)($evidence['partnerattemptid'] ?? 0);
        $evidence['partnerattemptid'] = (int)$this->get_mappingid('quiz_attempt', $oldattemptid);
        $evidence['partneruserid'] = (int)$this->get_mappingid('user', (int)($evidence['partneruserid'] ?? 0));
        $data->evidence = json_encode($evidence);
        return $evidence['partnerattemptid'] ? 0 : $oldattemptid;
    }

    /**
     * Whether a hint can be shown. The file can have been edited, and the reports look up texts by code and severity.
     *
     * @param stdClass $data
     * @return bool
     */
    protected static function is_valid_hint(stdClass $data): bool {
        return preg_match('/^[a-z_]{1,50}$/', (string)$data->hintcode)
            && in_array($data->severity, ['critical', 'warning', 'info'], true)
            && preg_match('/^[0-9,]*$/', (string)$data->slots);
    }

    /**
     * Insert or park a child row.
     *
     * @param string $table events, hints or snapshots
     * @param stdClass $data
     * @return void
     */
    protected function child(string $table, stdClass $data): void {
        global $DB;
        if (!$this->currentold || ($table === 'hints' && !self::is_valid_hint($data))) {
            return;
        }
        if ($table === 'snapshots' && !in_array($data->deltatype, ['typed', 'pasted', 'deleted', 'idle'], true)) {
            $data->deltatype = 'idle';
        }
        if ($this->currentattemptid) {
            unset($data->id);
            $data->attemptid = $this->currentattemptid;
            if (
                $table === 'hints' && $DB->record_exists(
                    'quizaccess_shield_hints',
                    ['attemptid' => $data->attemptid, 'hintcode' => $data->hintcode]
                )
            ) {
                return;
            }
            $partnerattemptid = $this->map_partner($table, $data);
            $newid = $DB->insert_record('quizaccess_shield_' . $table, $data);
            if ($partnerattemptid) {
                $this->partners[$newid] = $partnerattemptid;
            }
            return;
        }
        $data->parentold = $this->currentold;
        $data->table = $table;
        restore_dbops::set_backup_ids_record($this->get_restoreid(), 'qsh_child', (int)$data->id, 0, null, null, $data);
    }

    /**
     * Insert the Shield attempt row with fresh heartbeat secrets.
     *
     * @param stdClass $data
     * @param int $newattemptid
     * @return void
     */
    protected function insert_attempt(stdClass $data, int $newattemptid): void {
        global $DB;
        if ($DB->record_exists('quizaccess_shield_attempts', ['attemptid' => $newattemptid])) {
            return;
        }
        $record = clone($data);
        unset($record->id, $record->oldattemptid);
        $record->attemptid = $newattemptid;
        if (!in_array($record->status ?? '', ['clean', 'review', 'flagged'], true)) {
            $record->status = 'clean';
        }
        $record->hbkey = bin2hex(random_bytes(32));
        $record->hbnonce = bin2hex(random_bytes(16));
        $DB->insert_record('quizaccess_shield_attempts', $record);
    }

    /**
     * Attach parked rows once every attempt of the activity exists (attempt connection point).
     *
     * @return void
     */
    public function after_restore_attempt() {
        $this->attach_parked();
    }

    /**
     * Attach parked rows once the activity is restored (quiz connection point).
     *
     * @return void
     */
    public function after_restore_quiz() {
        $this->attach_parked();
    }

    /**
     * Attach rows parked because the attempt mapping did not exist yet.
     *
     * @return void
     */
    protected function attach_parked(): void {
        global $DB;
        foreach ($this->partners as $eventid => $oldattemptid) {
            $evidence = json_decode((string)$DB->get_field('quizaccess_shield_events', 'evidence', ['id' => $eventid]), true);
            $evidence['partnerattemptid'] = (int)$this->get_mappingid('quiz_attempt', $oldattemptid);
            $DB->set_field('quizaccess_shield_events', 'evidence', json_encode($evidence), ['id' => $eventid]);
        }
        $this->partners = [];
        $restoreid = $this->get_restoreid();
        $attempts = [];
        $rs = $DB->get_recordset('backup_ids_temp', ['backupid' => $restoreid, 'itemname' => 'qsh_attempt']);
        foreach ($rs as $rec) {
            $info = backup_controller_dbops::decode_backup_temp_info($rec->info);
            $newattemptid = $this->get_mappingid('quiz_attempt', $info->oldattemptid);
            if ($newattemptid) {
                $this->insert_attempt($info, (int)$newattemptid);
                $attempts[(int)$rec->itemid] = (int)$newattemptid;
            }
        }
        $rs->close();
        $rs = $DB->get_recordset('backup_ids_temp', ['backupid' => $restoreid, 'itemname' => 'qsh_child']);
        foreach ($rs as $rec) {
            $info = backup_controller_dbops::decode_backup_temp_info($rec->info);
            if (empty($attempts[(int)$info->parentold])) {
                continue;
            }
            $table = $info->table;
            $attemptid = $attempts[(int)$info->parentold];
            unset($info->id, $info->parentold, $info->table);
            $info->attemptid = $attemptid;
            if (
                $table === 'hints' && $DB->record_exists(
                    'quizaccess_shield_hints',
                    ['attemptid' => $attemptid, 'hintcode' => $info->hintcode]
                )
            ) {
                continue;
            }
            $this->map_partner($table, $info);
            $DB->insert_record('quizaccess_shield_' . $table, $info);
        }
        $rs->close();
        $DB->delete_records('backup_ids_temp', ['backupid' => $restoreid, 'itemname' => 'qsh_attempt']);
        $DB->delete_records('backup_ids_temp', ['backupid' => $restoreid, 'itemname' => 'qsh_child']);
    }
}

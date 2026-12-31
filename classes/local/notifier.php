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
 * Proctor notifications.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_shield\local;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/messagelib.php');

/**
 * Notifies proctors when an attempt gets flagged.
 *
 * @package    quizaccess_shield
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class notifier {
    /** Max recipients per notification, to keep large courses cheap. */
    public const MAX_RECIPIENTS = 50;

    /**
     * Queue a notification (sent by an ad hoc task, off the student's request).
     *
     * @param int $attemptid
     * @return void
     */
    public static function queue(int $attemptid): void {
        $task = new \quizaccess_shield\task\notify_flagged();
        $task->set_custom_data(['attemptid' => $attemptid]);
        $task->set_component('quizaccess_shield');
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Send the notification for a flagged attempt.
     *
     * @param int $attemptid
     * @return int number of messages sent
     */
    public static function send(int $attemptid): int {
        global $DB;
        $row = attempt_manager::get($attemptid);
        if (!$row || $row->status !== risk_scorer::STATUS_FLAGGED) {
            return 0;
        }
        $quiz = $DB->get_record('quiz', ['id' => $row->quizid], 'id, course, name');
        if (!$quiz) {
            return 0;
        }
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, $quiz->course, false, IGNORE_MISSING);
        if (!$cm) {
            return 0;
        }
        $context = \context_module::instance($cm->id);
        $student = \core_user::get_user($row->userid);
        $recipients = get_users_by_capability($context, 'quizaccess/shield:liveproctor', 'u.*', 'u.id ASC');
        $course = get_course($quiz->course);
        $sent = 0;
        foreach ($recipients as $recipient) {
            if ($sent >= self::MAX_RECIPIENTS) {
                break;
            }
            if ((int)$recipient->id === $row->userid || !group_access::can_see($cm, $row->userid, (int)$recipient->id)) {
                continue;
            }
            // The capability stays with somebody whose enrolment has ended or whose course is hidden, the access does not.
            if (!can_access_course($course, $recipient, '', true)) {
                continue;
            }
            $url = new \moodle_url('/mod/quiz/accessrule/shield/report.php', ['id' => $cm->id]
                + (has_capability('quizaccess/shield:viewreports', $context, $recipient)
                    ? ['mode' => 'attempt', 'attempt' => $attemptid] : ['mode' => 'live']));
            $a = (object)[
                'student' => $student ? fullname($student) : '-',
                'quiz' => format_string($quiz->name, true, ['context' => $context, 'escape' => false]),
                'score' => $row->riskscore,
                'url' => $url->out(false),
            ];
            $message = new \core\message\message();
            $message->component = 'quizaccess_shield';
            $message->name = 'attemptflagged';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $recipient;
            $message->subject = get_string('notifysubject', 'quizaccess_shield', $a);
            $message->fullmessage = get_string('notifybody', 'quizaccess_shield', $a);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = '';
            $message->smallmessage = get_string('notifysubject', 'quizaccess_shield', $a);
            $message->notification = 1;
            $message->contexturl = $a->url;
            $message->contexturlname = get_string('viewattempt', 'quizaccess_shield');
            $message->courseid = (int)$quiz->course;
            if (message_send($message)) {
                $sent++;
            }
        }
        return $sent;
    }
}

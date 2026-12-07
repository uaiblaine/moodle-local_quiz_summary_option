<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_quiz_summary_option\local;

/**
 * Decides, very early in the request, whether to skip the quiz summary of attempt page.
 *
 * mod_quiz offers no extension point around the attempt-processing flow, so the only
 * lever available is to set the finishattempt parameter before
 * mod/quiz/processattempt.php reads it. That script includes config.php as its first
 * statement, and core dispatches \core\hook\after_config from lib/setup.php once
 * $SCRIPT has been resolved and long before the target script reads its parameters.
 *
 * @package    local_quiz_summary_option
 * @copyright  2021 Catalyst IT
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class summary_page {
    /** @var string The only script this plugin ever acts on. */
    public const PROCESS_ATTEMPT_SCRIPT = '/mod/quiz/processattempt.php';

    /**
     * Force the attempt to finish immediately when the summary page is hidden.
     *
     * Acts only on a processattempt.php request sent from the last page of an attempt,
     * for a quiz whose stored option is Hide; each guard below says why it is needed.
     *
     * @return bool True when the request was rewritten to finish the attempt.
     */
    public static function maybe_skip(): bool {
        global $USER;

        if (!self::is_target_script()) {
            return false;
        }

        /* Core refuses a request without a login or a valid session key only after
           this hook, so the same two refusals come first here: a request core will
           refuse is never rewritten and never reaches the database. confirm_sesskey()
           with an empty argument would call required_param() and throw, hence the
           explicit empty check. A guest is logged in but owns no attempt to finish. */
        if (!isloggedin() || isguestuser()) {
            return false;
        }
        $sesskey = optional_param('sesskey', '', PARAM_RAW);
        if ($sesskey === '' || !confirm_sesskey($sesskey)) {
            return false;
        }

        /* A request that already carries finishattempt or timeup decides about
           finishing itself: processattempt.php reads finishattempt from $_POST
           before $_GET, so a posted value would win over the rewrite, and the timer's
           submission is core's to handle (an overdue attempt goes to the summary
           page whatever the setting says). */
        if (optional_param('finishattempt', null, PARAM_RAW) !== null) {
            return false;
        }
        if (optional_param('timeup', false, PARAM_BOOL)) {
            return false;
        }

        /* nextpage is a hidden field that mod/quiz/attempt.php sets to -1 only when
           is_last_page() is true, so it is the only signal that the student is on the
           last page. It is a navigation guard, not a security control: the field is
           posted by the browser, and a student can already post finishattempt for their
           own attempt. Do not widen it to the navigation block's "Finish attempt ..."
           link on earlier pages: core sends that click to the summary page, with its
           confirmation dialog and unanswered-question count, and skipping it would
           submit pages the student never opened. */
        if (optional_param('nextpage', 0, PARAM_INT) !== -1) {
            return false;
        }

        /* From the last page the summary can be requested two ways: the "Finish
           attempt ..." submit button, which posts next; and the navigation block
           link, which mod/quiz/module.js rewrites to thispage = -1 after blanking
           the submit button's name, so next is absent. Anything else reaching this
           point, such as a plain "Previous page", must be left to core. next is
           cleaned as PARAM_BOOL, exactly as processattempt.php cleans it, so a value
           core reads as "do not advance" ("0", "off", "") is not read here as a
           request for the summary page. */
        $next = optional_param('next', false, PARAM_BOOL);
        if (!$next && optional_param('thispage', 0, PARAM_INT) !== -1) {
            return false;
        }

        /* The quiz comes from the attempt record, restricted to the current user's own
           attempts; the posted cmid is not read. Core checks that cmid against the
           attempt only after this hook has run, and processattempt.php refuses another
           user's attempt only after require_login(), so neither may decide here. */
        $cmid = option::attempt_cmid(optional_param('attempt', 0, PARAM_INT), (int) ($USER->id ?? 0));
        if (option::is_shown($cmid)) {
            return false;
        }

        /* processattempt.php reads finishattempt through optional_param, which
           consults $_POST and then $_GET, after config.php has returned; a posted
           finishattempt was refused above, so this value is the one core reads. */
        $_GET['finishattempt'] = 1;

        return true;
    }

    /**
     * Whether the current request is for the attempt-processing script.
     *
     * Browser flow only. Attempts finished through mod_quiz_process_attempt (the Moodle
     * app and any client of the official mobile service) reach
     * quiz_attempt::process_attempt() without loading this script, so the option has
     * no effect there (stated in the help string and README.md).
     *
     * @return bool True for mod/quiz/processattempt.php.
     */
    public static function is_target_script(): bool {
        global $SCRIPT;

        return isset($SCRIPT) && $SCRIPT === self::PROCESS_ATTEMPT_SCRIPT;
    }
}

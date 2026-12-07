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

/**
 * Callbacks core looks for in a plugin's lib.php.
 *
 * Only the two course-module form callbacks live here. They have no Hooks API
 * replacement on Moodle 5.3 — course/moodleform_mod.php and
 * course/modlib.php still dispatch them through get_plugins_with_function()
 * without the migrated-to-hook flag — so lib.php remains their correct home.
 * The attempt-processing behaviour, which does have a hook, lives in
 * classes/hook_callbacks.php instead.
 *
 * @package    local_quiz_summary_option
 * @copyright  2021 Catalyst IT
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_quiz_summary_option\local\option;

/**
 * Adds the summary page option to the quiz settings form.
 *
 * @param moodleform_mod $formwrapper The course module form being built.
 * @param MoodleQuickForm $mform The form to add elements to.
 * @return void
 */
function local_quiz_summary_option_coursemodule_standard_elements(moodleform_mod $formwrapper, MoodleQuickForm $mform) {
    $current = $formwrapper->get_current();
    if (empty($current->modulename) || $current->modulename !== 'quiz') {
        return;
    }

    /* On the add path prepare_new_moduleinfo_data() sets coursemodule to the empty
       string, not to null or 0. The cast turns it into 0, which option::is_shown()
       reads as "not saved yet"; uncast, it would throw a TypeError on the int
       parameter. */
    $cmid = (int) ($current->coursemodule ?? 0);
    $shown = option::is_shown($cmid);

    $mform->addElement(
        'header',
        'local_quiz_summary_optionhdr',
        get_string('summarypageoption', 'local_quiz_summary_option')
    );
    $mform->addElement(
        'select',
        'local_quiz_summary_option',
        get_string('summaryoption', 'local_quiz_summary_option'),
        [
            option::SHOW => get_string('summaryoption_show', 'local_quiz_summary_option'),
            option::HIDE => get_string('summaryoption_hide', 'local_quiz_summary_option'),
        ]
    );
    $mform->setDefault('local_quiz_summary_option', $shown ? option::SHOW : option::HIDE);
    $mform->addHelpButton('local_quiz_summary_option', 'summaryoption', 'local_quiz_summary_option');

    if ($cmid <= 0) {
        return;
    }

    /* Publish the stored value on the form's current data. Core's
       apply_admin_locked_flags() freezes a locked element when the site value equals
       $this->current->$name, and treats a missing property as equal, so a site that
       locked quiz/local_quiz_summary_option would freeze this field to the site value
       and the next save would overwrite the teacher's choice. Edit path only: on the
       add path the property would override the site default from apply_admin_defaults(). */
    $current->local_quiz_summary_option = $shown ? option::SHOW : option::HIDE;

    if (!$shown) {
        /* formslib collapses every header after the first that holds no required or
           errored element, so a quiz with the summary page hidden looks exactly like one
           without it until the teacher expands this section. A section carrying a
           non-default value has to open. The user's own collapse state still wins, which
           is why $ignoreuserstate is left alone. */
        $mform->setExpanded('local_quiz_summary_optionhdr', true);
    }
}

/**
 * Stores the submitted summary page option after a quiz is created or updated.
 *
 * @param stdClass $moduleinfo The module data just saved by core.
 * @param stdClass $course The course the module belongs to.
 * @return stdClass The unmodified module data, as core expects it back.
 */
function local_quiz_summary_option_coursemodule_edit_post_actions($moduleinfo, $course) {
    if (empty($moduleinfo->modulename) || $moduleinfo->modulename !== 'quiz') {
        return $moduleinfo;
    }

    /* An absent property means "not submitted through the settings form", not "show".
       Core's update_module() API passes on the caller's moduleinfo with only
       modulename, scale and type added, so treating absence as the default would reset
       a teacher's Hide to Show every time another tool updated the quiz.
       The element name is frankenstyle-prefixed because it is added into mod_quiz's
       own form namespace, where apply_admin_defaults() binds any quiz admin setting
       whose name matches an element. */
    if (!property_exists($moduleinfo, 'local_quiz_summary_option')) {
        return $moduleinfo;
    }

    /* Only the select's two values are stored. The select exports null for a posted
       value that is not one of its options, and update_module() passes on whatever
       the caller set; neither may be read as Show and overwrite a stored Hide. */
    $value = $moduleinfo->local_quiz_summary_option;
    if ($value !== option::SHOW && $value !== option::HIDE) {
        return $moduleinfo;
    }

    option::set((int) $moduleinfo->coursemodule, $value === option::SHOW);

    return $moduleinfo;
}

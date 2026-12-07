# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## Unreleased

### Security

- **The summary page decision reads the quiz recorded on the attempt**, restricted to the
  current user's own attempts, instead of the `cmid` the browser posts. Core checks that `cmid`
  against the attempt only after the plugin has decided, so the plugin no longer leans on it.
  A finish request without `cmid` now follows the attempt's own quiz (2026100501).
- **Restore writes the option onto quizzes only.** A backup file carrying the element under
  another module type no longer gives that module a row.
- **The finish rewrite follows core's reading of the request** (2026100502). `next` is cleaned
  as `PARAM_BOOL`, as `processattempt.php` cleans it, so `next=0` or `next=off` is no longer
  read as a request for the summary page. A request that already carries `finishattempt` or
  `timeup` is left to core.
- **The rewrite needs a login and the session key first.** A visitor who is not logged in, the
  guest user and a request without a valid `sesskey` are refused before the attempt is looked
  up, as core refuses them later in the same request.
- **Only the select's two values are stored.** An unknown value on save, such as the `null` the
  select exports for a value outside its options, leaves the stored option alone instead of
  turning a Hide into Show.

### Changed

- The `after_config` callback checks the requested script before reading the plugin's
  configuration, so other requests pay nothing.
- Saving Show on a quiz without a stored row writes no row and logs no event: a missing row
  already means Show.
- Restore accepts `show_summary` `0` or `1` only and skips anything else, which leaves the quiz
  on Show. Other values already restored as Show; the allowlist makes that explicit. A missing or
  empty tag never reaches the plugin, since core's restore parser skips an element with no values.
- `option::purge_orphans()` refuses a batch size below 1, which would have lifted its limit.
- The form test stub moved from `classes/tests/` to `tests/classes/`, so production sites no
  longer autoload it.
- First Behat feature: *Finish attempt ...* on the last page submits a quiz whose summary page is
  hidden, and opens the summary page otherwise, in a real request.

- **Moodle 5.3 only.** `$plugin->supported` is `[503, 503]` and `$plugin->requires`
  is Moodle 5.3.0 (2026100500); CI runs one Moodle 5.03 job with the full PHP x
  database matrix. Moodle 5.1 and 5.2 stay on `MOODLE_502_STABLE`, frozen at the
  last 5.1/5.2 commit. Version numbers follow the 5.3 namespace from 2026100500.

### Added

- `LICENSE`, the GPL v3 text beside `COPYING.txt`, which the plugins directory
  looks for in the package.
- `tests/marketplace_readiness_test.php`, the fleet's file-only check of the
  plugins directory requirements.

## [v0.2.0] - 2026-08-27

First release of the fork under `github.com/uaiblaine`, targeting Moodle 5.1 and
5.2. Moodle 4.5 stays on `MOODLE_405_STABLE` and Moodle 3.9 on
`MOODLE_39_STABLE`.

### Fixed

- **Adding a quiz no longer fails on PostgreSQL.** On the add path core sets
  `coursemodule` to the empty string, which was passed straight into a bigint
  comparison; PostgreSQL rejected the bind and the quiz settings page died with
  a `dml_read_exception`. MySQL coerced the same value to `0`, which is why the
  defect only showed on half the supported databases.
- **An unrelated quiz update no longer resets a stored Hide back to Show.** The
  post-actions callback treated a missing form property as "Show". Core's own
  `update_module()` API builds a `moduleinfo` without it, so any tool using that
  API silently undid the teacher's setting.
- **Rows are no longer leaked forever.** Nothing ever deleted a row, so the
  table grew by one row per quiz and a reused course module id could make a new
  quiz inherit a deleted quiz's setting.
- **Restore is idempotent.** It inserted unconditionally into a table with a
  unique index on `cmid`, so restoring into a course module that already had a
  row aborted the whole restore.

### Added

- The plugin's own form section now opens by itself when a quiz has the summary
  page hidden. formslib collapses every header after the first that holds no
  required or errored element, so until now a quiz with Hide stored looked
  exactly like one without it until the teacher expanded the section.
- Observer on `\core\event\course_module_deleted` removing the stored option
  with its quiz.
- Daily scheduled task sweeping rows whose course module no longer exists. This
  covers course deletion, *restore and delete the current contents* and course
  import, none of which fire the module deletion event.
- `\local_quiz_summary_option\event\summary_option_updated`, logged whenever the
  stored value actually changes, so removing a submission safeguard from an
  assessed activity leaves an audit trail.
- Brazilian Portuguese language pack, kept in lockstep with English.
- PHPUnit suite covering the form callbacks, the storage layer, the request-time
  decision, the hook registration, the observer, the cleanup task and a full
  backup/restore round trip.
- `CLAUDE.md` recording the plugin's architecture and its non-obvious traps.

### Changed

- **Requires Moodle 5.1**; `$plugin->supported = [501, 502]` is now declared.
- The attempt-processing behaviour moved from the legacy `after_config` lib
  callback to `\core\hook\after_config`. The hook path has neither the legacy
  path's installed-plugin filter nor its exception containment, so the callback
  now checks that the plugin is installed and contains its own exceptions —
  without which a plugin copied onto the web nodes before the upgrade was run
  would break every quiz submission.
  The two course module form callbacks stay in `lib.php`: they have no Hooks API
  replacement on any supported branch.
- Form elements are frankenstyle-prefixed (`local_quiz_summary_option`), so they
  cannot be bound by a same-named quiz admin setting through
  `apply_admin_defaults()`.
- The global `SUMMARY_OPTION_SHOW` / `SUMMARY_OPTION_HIDE` constants became
  `\local_quiz_summary_option\local\option::SHOW` / `::HIDE`.
- Backup skips non-quiz modules instead of querying once per course module of
  every type; restore names its path element with `get_namefor()`.
- The help string and the README now state what **Hide** removes (the submission
  confirmation, the unanswered-question warning and *Return to attempt*) and
  that the option does not apply in the Moodle app. They also say that Hide acts
  on the last page only, that how much an accidental click costs is decided by
  *Attempts allowed* because a submitted attempt cannot be reopened, and that
  under Hide a late last-page click submits instead of reaching the grace-period
  screen — mod_quiz only transitions an attempt to overdue on the branch it takes
  when the attempt is not being finished.
- The stored value is published on the form's current data, so core's
  `apply_admin_locked_flags()` compares against the real current value. Without
  it a site that locked the setting through mod_quiz's admin defaults would
  freeze the field to the site value and silently overwrite the teacher's choice
  on the next save. No capability is added: mod_quiz gates strictly more
  student-impacting settings — sequential navigation, a single attempt allowed —
  with none, and all of its own capabilities answer "who may do this" rather than
  "which value may this setting take".
- CI moved from the Catalyst reusable workflow to the moodle-an-hochschulen one,
  with a job per supported branch. The previous workflow gated every job behind
  a `pre_job` eligibility check that no branch of this fork satisfies on push,
  so pushes ran zero checks and still reported success. `phpdoc` and `behat`
  are no longer disabled, and a moodle.org release workflow was added.

### Removed

- The unused `configsummaryoption` language string, left over from a settings
  page that was never built.

## [v0.1] - 2021-06-09

Initial release by Catalyst IT.

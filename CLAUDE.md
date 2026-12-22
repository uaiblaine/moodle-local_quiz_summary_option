# Claude instructions for `local_quiz_summary_option`

This file is auto-loaded as context whenever Claude works in this plugin's
directory tree. **Fleet-wide standards live in `~/dev/CLAUDE.md`** (coding
style, CI gates, lang-string rules, the `mdl` environment, git rules) — do not
repeat them here. This file keeps only what is true for this plugin.

Plugin context: a Moodle **local** plugin ("Quiz summary option") that adds a
per-quiz *Summary page* setting and, when it is set to Hide, makes
*Finish attempt ...* submit the attempt immediately instead of routing the
student through mod_quiz's summary of attempt page. It owns one table,
`local_quiz_summary_option` (`cmid`, `show_summary`, unique on `cmid`), holds no
personal data, and depends on mod_quiz's request vocabulary rather than on any
API mod_quiz publishes. Supports Moodle **5.3 only**
(`$plugin->requires = 2026100500`, `$plugin->supported = [503, 503]`; version
numbers in the 5.3 namespace, `20261005XX`). CI is the
moodle-an-hochschulen reusable workflow, one job per supported branch in
`.github/workflows/ci.yml` — **update those jobs when `supported` changes**.
Mounted into m503 and m503b at `local/quiz_summary_option`
(see `~/dev/moodle-dev/plugins.conf`).

This is a fork of `catalyst/moodle-local_quiz_summary_option`. Inherited files
keep Catalyst's copyright alongside the fork's. The fork diverges from upstream
on purpose: upstream changes are taken only when they fix something here.
`MOODLE_502_STABLE` (5.1-5.2), `MOODLE_405_STABLE` and `MOODLE_39_STABLE` are
frozen older-branch lines and must not be rebased onto `main`.

## Agent orchestration budget (fleet rule, repeated here on purpose)

Section 6 of `~/dev/CLAUDE.md` (`moodle-dev/CLAUDE.fleet.md`) is the authority and says why.
This short copy reaches sessions that do not load that file: cloud sessions and checkouts
outside `~/dev`. Every subagent gets the model and effort of its role from its agent
definition, and none runs on the session model.

| Role | model | effort | agent |
|---|---|---|---|
| Mechanical sweeps, greps, renames, counts, log reading | `haiku` | `medium` | `fleet-sweeper` |
| Checklists against evidence (handoff counts, spec lines against a sweep log, lang lockstep) | `haiku` | `high` | `fleet-checker` |
| Readers, measurers, graders | `sonnet` | `medium` | `fleet-reader` |
| Refuters and verifiers of a blocking finding | `sonnet` | `high` | `fleet-verifier` |
| Well-scoped implementation (established cause, settled design, written recipe) | `sonnet` | `medium` | `fleet-fixer` |
| Non-trivial implementation (open design, several files, long tasks) | `opus` | `medium`, `high` for tier 3 | `fleet-implementer` |
| Consolidators, critics, estimators, ADR and documentation drafters | `opus` | `medium` | `fleet-synthesist` |

- Launch the `Agent` tool with `subagent_type: "fleet-*"`; the definition carries the role's
  model and effort (`mdl claude-setup` installs them). Where they are not installed, pass
  `model` and `effort`. Aliases only; never `fable`; raise an implementer to `high` for a tier-3
  change (SQL, upgrade steps, privacy, web services, authentication, capabilities, file serving),
  to `xhigh` only for a long-horizon task whose prompt says why; never `xhigh`/`max` on Sonnet or
  Haiku.
- No long command inside a subagent: `mdl ci --matrix`, `mdl mutate` and Behat run from the
  main session in a background Bash command; a subagent runs the fast gate its prompt names and
  reports the command with its counts.
- Workflows only on the user's opt-in, every `agent()` with `agentType: 'fleet-*'`, under 10
  agents. Advisor off by default.
- Check once, in proportion: the tests of what you changed once, the tier's gate once on the
  final head, no benchmark or re-run of a passing test unless asked. Checks a rule requires
  (refusal tests, mutation sweep) stay, and a tier-3 change or a bug that is hard to reproduce
  gets as much checking as it needs.
- Do what was asked; list other work worth doing at the end and leave it alone. The same defect
  at a sibling is part of the fix.
- Think independently: another agent's finding or objection is a claim to check against the
  source, not an order, and only the owner authorises a commit, a push or a merge.

## Commands

```sh
mdl ci moodle-local_quiz_summary_option --branch MOODLE_503_STABLE  # one leg (the default branch is 5.01)
mdl ci moodle-local_quiz_summary_option --matrix                     # every leg GitHub runs
mdl phpunit m503 local_quiz_summary_option        # targeted tests
mdl purge m503                                    # after changing db/hooks.php or db/events.php
```

Any change to `db/hooks.php`, `db/events.php` or `db/tasks.php` needs a
`version.php` bump or the registration never takes effect.

## Code layout

```
lib.php                              Only the two course module form callbacks.
classes/local/option.php             Storage: is_shown/attempt_cmid/set/delete/purge_orphans + SHOW/HIDE.
                                     A missing row is Show: set() writes and logs nothing for
                                     Show on a module without a row (no audit entry by design).
classes/local/summary_page.php       The request-time decision. Read its comments before editing.
classes/hook_callbacks.php           \core\hook\after_config entry point.
classes/observer.php                 course_module_deleted -> option::delete().
classes/task/cleanup_orphans.php     Daily sweep for rows whose cm has gone.
classes/event/summary_option_updated.php
backup/moodle2/                      Module-level backup and restore of the stored flag.
tests/classes/test_form.php          moodleform_mod stub for the form callback tests (PHPUnit autoload only).
```

## Architecture gotchas

**The `nextpage == -1` guard in `summary_page::maybe_skip()` is a safety
mechanism, not an accident.** `mod/quiz/attempt.php` stamps `nextpage = -1` into
the attempt form only when `is_last_page()` is true, so it is the plugin's only
signal that the student is on the last page — nothing else is available that
early in the request. It is a navigation guard, not a security control: the
field is posted by the browser, and a student may post `finishattempt` for
their own attempt anyway. The quiz itself comes from the attempt row
(`option::attempt_cmid()`, the current user's own attempts only), never from the
posted `cmid`: core compares that `cmid` with the attempt only after the hook.
Before the attempt is looked up, `maybe_skip()` refuses what core will refuse later
(no login, the guest user, no valid `sesskey`) and leaves a request that already
carries `finishattempt` or `timeup` to core. `next` is cleaned as `PARAM_BOOL`,
exactly as `processattempt.php` cleans it: any other cleaning reads values core
treats as "do not advance" as a request for the summary page. Replacing it with core's own `$page` computation (which
would also match `thispage == -1`) looks like a bug fix and is not: the
navigation block's *Finish attempt ...* link is hijacked by
`mod/quiz/module.js` into `nav_to_page(-1)` from **any** page, so the wider
predicate would force `finishattempt` on a student sitting on page 1 of 10.
`processattempt.php` skips its own out-of-sequence check once `finishattempt` is
set, so unopened pages would be submitted unanswered with no warning. Core
deliberately sends that click to the summary page. Leave the guard alone.

**`coursemodule` is the EMPTY STRING on the add path, not null or 0.**
`prepare_new_moduleinfo_data()` sets `$data->coursemodule = ''`. Passed uncast to
the int-typed `option::is_shown()`, it throws a `TypeError` and the quiz settings
page dies; a query reached with `''` would fail differently by database
(PostgreSQL rejects it in a bigint comparison, MySQL coerces it to `0`). Cast
before any lookup. `tests/lib_test.php::test_add_form_handles_empty_string_coursemodule`
is the regression test, and the stub's default is `''` for that reason.

**An absent form property means "not submitted", never "Show".** Core's public
`update_module()` API passes on the caller's `moduleinfo` and adds only
`modulename`, a default `scale` and `type`, and it does set `modulename` to `quiz`, so the plugin's early return
does not save it. Defaulting an absent property silently reset every teacher's
Hide whenever any tool touched the quiz for another reason.

**Form element names are frankenstyle-prefixed on purpose.** They are injected
into mod_quiz's own form namespace, and `moodleform_mod::apply_admin_defaults()`
binds any `quiz` admin setting whose name matches an element — its one attempted
exclusion has its `strpos()` arguments reversed and never skips anything. The
value also rides into `quiz_add_instance()` and is discarded only by DML column
filtering. The element name and the `$moduleinfo` property read in
`local_quiz_summary_option_coursemodule_edit_post_actions()` must be renamed
together, or the absent-property guard starts firing for every save.

**The hook path is not a drop-in for the legacy `after_config` callback.**
`\core\hook\manager` enumerates `db/hooks.php` off disk with
`core_component::get_plugin_list()` — no installed-plugin filter — and
`dispatch()` has no try/catch, unlike
`\core\hook\after_config::process_legacy_callbacks()`. Both protections are
re-implemented in `hook_callbacks::after_config()`; without them a plugin copied
onto the web nodes before the upgrade is run would throw out of `config.php` and
no attempt on the site could be finished. Do not "simplify" either guard away.

**`remove_course_contents()` fires no `course_module_deleted` event.** The
observer covers deleting a single activity; course deletion, *restore and delete
the current contents* (`restore_dbops::delete_course_content()`) and course
import all go through `remove_course_contents()` instead, which just deletes the
`course_modules` rows. That is why the scheduled task exists, and why an
observer-only cleanup would leak on the highest-volume deletion path on a site.

**The form section must open itself when Hide is stored, and the stored value must
be published on `$current`.** Two separate core contracts, both invisible until
broken. formslib collapses every header after the first that holds no required or
errored element (`lib/formslib.php` — the branch is guarded by
`!isset($this->_collapsibleElements[$headername])`, which is why an explicit
`setExpanded()` from the plugin wins), so without it a quiz with Hide looks
identical to one without it. And `moodleform_mod::apply_admin_locked_flags()`
decides whether to freeze a locked element by comparing the site value against
`$this->current->$name`, treating an **absent** property as "matches" — so a site
that locked `quiz/local_quiz_summary_option` through mod_quiz's admin defaults
would freeze the field to the site value and the next save would silently
overwrite the teacher's choice. Publish it on the edit path only: on the add path
the property would override the site default `apply_admin_defaults()` is entitled
to set. Both are mutation-covered in `tests/lib_test.php`.

**`tests/classes/test_form.php` inherits `$current` and `get_current()` from
`moodleform_mod` on purpose.** `moodleform_mod` declares `protected $current` and
its own getter, so redeclaring the property as `private` is a PHP fatal, and
overriding `get_current()` to build a fresh object each call would make the stub
disagree with the real contract — a callback that writes onto the current data
could not be tested at all.

**Two known limitations, both deliberate and both documented in the help string
and README.** The option is browser-only: `mod_quiz_process_attempt` finishes
attempts for the Moodle app without loading `processattempt.php`, and mod_quiz
ships no `db/mobile.php` for a local plugin to hook. And an attempt that goes
overdue is redirected to the summary page by `processattempt.php` itself
whatever the setting says.

**Deliberately not implemented, with the reasoning — do not revisit these
without a new fact.**

*No capability, settled by evidence.* `grep -n capability mod/quiz/mod_form.php`
returns nothing: core gates strictly more student-impacting quiz settings with
none — `navmethod = sequential` bars returning to any earlier page, `attempts = 1`
makes every attempt final, `browsersecurity` locks the browser down. All of
mod_quiz's own capabilities answer "who may *do* this", never "which value may
this setting take"; `mod/quiz:manage` is the single undivided right to edit quiz
settings. A new capability would be `CAP_ALLOW` for editingteacher and manager by
default, so it would change nothing on any default site. Revisit only if the
plugin ever gains a setting that changes what a *student may do* in an attempt —
that is the boundary mod_quiz's capabilities actually draw.

*No site-level default.* Nobody has asked in five years across three branches, and
the only safe form is an add-form default that does not touch existing quizzes,
which is not what an admin would expect. The inherited `configsummaryoption` lang
string was the description half of a `settings.php` upstream never wrote; it was
deleted rather than resurrected, and the current core convention is `<name>_desc`
anyway. If one is ever added it must be applied in *both* `option::is_shown()` and
the form default in the same commit, or the settings page will lie — the runtime
path returns on a missing row before any default is consulted.

*No confirmation dialogue yet.* Recovering the submission confirmation without the
summary page is feasible and is the one genuine feature left: bind a plugin-owned
AMD module to the attempt page's finish button through
`\core\hook\output\before_footer_html_generation`. Three things decide the
design. It must be a **third value of the select**, never a change to existing
Hide rows, or an upgrade would alter behaviour on live exams. The re-submit must
use `button.click()`, never `form.submit()` — the latter drops the submitter's
`next` field, `summary_page::maybe_skip()` then falls through, and the student is
silently routed to the summary page while the dialogue makes everything look
right. And it needs a re-entrancy flag, or the re-click loops. Core's own
`mod_quiz/submission_confirmation` cannot be reused: it is bound to the summary
page's `.btn-finishattempt button` / `form#frm-finishattempt`. The cost is the
plugin's first AMD source, tracked `amd/build`, grunt, eslint and Behat.

## Testing notes

- The storage layer logs an event against the module context, so tests need a
  **real** course module. `option::set()` on a fabricated cmid silently skips
  the event (`IGNORE_MISSING`), which would hide a mistake — create a quiz.
- `resetAfterTest()` does not restore `$_GET`, `$_POST` or `$SCRIPT`.
  `summary_page_test` and `hook_callbacks_test` save and restore them in
  `setUp`/`tearDown`; without that, tests pass or fail depending on order.
- Every negative assertion in this suite carries a **control** — the same
  arrangement with one field flipped, asserted to fire. The suite this replaced
  had two tests that returned at the second guard and asserted nothing.
- `tests/backup_restore_test.php` copies core's `backup_and_restore()` helper
  shape: `MODE_IMPORT` on the backup side leaves the result unzipped so the
  restore controller can read it back directly, and lets a test edit the
  backup's XML before the restore.
- The request decision reads the attempt row, so `summary_page_test` and
  `hook_callbacks_test` create a real attempt (`mod_quiz` generator's
  `create_test_quiz()` and `create_attempt()`) as the student who owns it.
- `tests/behat/summary_page.feature` is the only proof of the rewrite in a real
  request (hook order, `$SCRIPT`, `optional_param()` reading `$_GET`); the PHPUnit
  tests call the decision directly.

## When in doubt

Follow the patterns in existing files. The codebase is internally
consistent — if a new file feels like it matches no existing shape,
re-examine the approach.

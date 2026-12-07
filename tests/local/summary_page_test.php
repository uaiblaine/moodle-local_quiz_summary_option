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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the summary page decision made during after_config.
 *
 * @package    local_quiz_summary_option
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(summary_page::class)]
final class summary_page_test extends \advanced_testcase {
    /** @var array Superglobals as they were before the test touched them. */
    private $saved = [];

    /**
     * Isolate the request superglobals, which resetAfterTest() does not restore.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();

        global $SCRIPT;
        $this->saved = ['get' => $_GET, 'post' => $_POST, 'script' => $SCRIPT ?? null];
        $_GET = [];
        $_POST = [];
    }

    /**
     * Put the superglobals back so test order cannot change another test's result.
     *
     * @return void
     */
    protected function tearDown(): void {
        global $SCRIPT;
        $_GET = $this->saved['get'];
        $_POST = $this->saved['post'];
        $SCRIPT = $this->saved['script'];

        parent::tearDown();
    }

    /**
     * Create a quiz with one question and a student's attempt on it, as that student.
     *
     * @param bool|null $show Stored option for the quiz: true Show, false Hide, null no row.
     * @return array The attempt id, the quiz's cmid and the student's user id, keyed by name.
     */
    private function create_attempt(?bool $show): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');

        /** @var \mod_quiz_generator $quizgenerator */
        $quizgenerator = $generator->get_plugin_generator('mod_quiz');
        $quizobj = $quizgenerator->create_test_quiz([['TF1', 1, 'truefalse']], ['course' => $course->id]);
        $cmid = (int) $quizobj->get_cmid();
        if ($show !== null) {
            option::set($cmid, $show);
        }

        $this->setUser($student);
        $attempt = $quizgenerator->create_attempt($quizobj->get_quizid(), $student->id);

        return ['attemptid' => (int) $attempt->id, 'cmid' => $cmid, 'userid' => (int) $student->id];
    }

    /**
     * The POST a student's browser sends when finishing an attempt from the last page.
     *
     * @param array $attempt An attempt from create_attempt().
     * @return array
     */
    private function base_request(array $attempt): array {
        return [
            'attempt' => $attempt['attemptid'],
            'cmid' => $attempt['cmid'],
            'nextpage' => -1,
            'thispage' => 0,
            'next' => 'Finish attempt ...',
        ];
    }

    /**
     * Install a request into the superglobals optional_param() reads.
     *
     * The session key of the user current at this call is added unless the request
     * names sesskey itself, as the attempt form always posts it. A user switch makes a
     * new session key, so arrange again after setUser().
     *
     * @param array $params Request parameters. A null value removes the parameter.
     * @param string $script Value of the $SCRIPT global.
     * @return void
     */
    private function arrange(array $params, string $script = summary_page::PROCESS_ATTEMPT_SCRIPT): void {
        global $SCRIPT;

        if (!array_key_exists('sesskey', $params)) {
            $params['sesskey'] = sesskey();
        }
        $SCRIPT = $script;
        $_GET = [];
        $_POST = array_filter($params, static function ($value) {
            return $value !== null;
        });
    }

    /**
     * Requests that must, and must not, be rewritten to finish the attempt.
     *
     * Each case is the base last-page submit with one field changed, so the two
     * expected-true rows are the controls for every expected-false row: if the
     * arrangement ever stopped reaching the decision at all, those two fail.
     *
     * @return array
     */
    public static function request_provider(): array {
        return [
            'last page finish button' => [[], true],
            'nav block link from the last page' => [['next' => null, 'thispage' => -1], true],
            'next page mid attempt' => [['nextpage' => 2], false],
            'nav block link from an earlier page' => [['next' => null, 'nextpage' => 2, 'thispage' => -1], false],
            'timer submit from the last page' => [['next' => null, 'thispage' => 0], false],
            'previous page' => [['next' => null, 'previous' => 1, 'thispage' => 3, 'nextpage' => 4], false],
            'summary page own finish button' => [['next' => null, 'nextpage' => null, 'thispage' => null], false],
            'no cmid supplied' => [['cmid' => null], true],
            'no attempt supplied' => [['attempt' => null], false],
            'attempt id zero' => [['attempt' => 0], false],
            'next posted as 0, which core reads as false' => [['next' => '0'], false],
            'next posted empty, which core reads as false' => [['next' => ''], false],
            'next posted as off, which core reads as false' => [['next' => 'off'], false],
            'next posted as 1' => [['next' => '1'], true],
            'timer submit carrying next' => [['timeup' => 1], false],
            'timeup posted as 0' => [['timeup' => 0], true],
            'finishattempt already posted as 0' => [['finishattempt' => 0], false],
            'finishattempt already posted as 1' => [['finishattempt' => 1], false],
            'no session key' => [['sesskey' => null], false],
            'empty session key' => [['sesskey' => ''], false],
            'wrong session key' => [['sesskey' => 'notthekey'], false],
        ];
    }

    /**
     * Only a last-page finish request on a hidden quiz is rewritten.
     *
     * @param array $overrides Fields to change in the base request; null removes one.
     * @param bool $expected Whether the request should be rewritten.
     * @return void
     */
    #[DataProvider('request_provider')]
    public function test_only_a_last_page_finish_is_rewritten(array $overrides, bool $expected): void {
        $this->resetAfterTest();
        $attempt = $this->create_attempt(false);

        $this->arrange(array_merge($this->base_request($attempt), $overrides));

        $this->assertSame($expected, summary_page::maybe_skip());
        $this->assertSame($expected, array_key_exists('finishattempt', $_GET));
    }

    /**
     * The stored value is what decides, on an otherwise identical request.
     *
     * @return void
     */
    public function test_the_stored_option_decides(): void {
        $this->resetAfterTest();
        $attempt = $this->create_attempt(null);
        $cmid = $attempt['cmid'];

        $this->arrange($this->base_request($attempt));
        $this->assertFalse(summary_page::maybe_skip(), 'No stored row must mean the summary page is shown.');

        option::set($cmid, true);
        $this->assertFalse(summary_page::maybe_skip(), 'An explicit Show must leave the request alone.');
        $this->assertArrayNotHasKey('finishattempt', $_GET);

        option::set($cmid, false);
        $this->assertTrue(summary_page::maybe_skip(), 'Hide must rewrite this exact request.');
        $this->assertSame(1, $_GET['finishattempt']);
    }

    /**
     * The quiz recorded on the attempt decides, never the cmid the browser posts.
     *
     * The posted cmid is the convenient fact: it is client-supplied and core checks
     * it against the attempt only after this hook has run.
     *
     * @return void
     */
    public function test_the_attempts_own_quiz_decides_not_the_posted_cmid(): void {
        $this->resetAfterTest();
        $hidden = $this->create_attempt(false);
        $shown = $this->create_attempt(true);

        // The student's attempt is on a Show quiz; posting a Hide quiz's cmid must not skip.
        $this->arrange(['cmid' => $hidden['cmid']] + $this->base_request($shown));
        $this->assertFalse(summary_page::maybe_skip());
        $this->assertArrayNotHasKey('finishattempt', $_GET);

        // Control: the same request once the attempt's own quiz is set to Hide.
        option::set($shown['cmid'], false);
        $this->arrange(['cmid' => $hidden['cmid']] + $this->base_request($shown));
        $this->assertTrue(summary_page::maybe_skip());
        $this->assertSame(1, $_GET['finishattempt']);
    }

    /**
     * Only the attempt's owner gets the rewrite; another user's attempt id is ignored.
     *
     * @return void
     */
    public function test_another_users_attempt_is_not_rewritten(): void {
        $this->resetAfterTest();
        $attempt = $this->create_attempt(false);
        $intruder = $this->getDataGenerator()->create_user();

        $this->setUser($intruder);
        $this->arrange($this->base_request($attempt));
        $this->assertFalse(summary_page::maybe_skip());
        $this->assertArrayNotHasKey('finishattempt', $_GET);

        // A visitor who is not logged in gets the same answer.
        $this->setUser(null);
        $this->arrange($this->base_request($attempt));
        $this->assertFalse(summary_page::maybe_skip());

        // Control: the owner sending the identical request.
        $this->setUser($attempt['userid']);
        $this->arrange($this->base_request($attempt));
        $this->assertTrue(summary_page::maybe_skip());
        $this->assertSame(1, $_GET['finishattempt']);
    }

    /**
     * The guest user is refused before the attempt is looked up, even owning one.
     *
     * A guest cannot normally start a quiz attempt; the attempt is made directly so
     * that only the guest check can refuse the request.
     *
     * @return void
     */
    public function test_the_guest_user_is_not_rewritten(): void {
        $this->resetAfterTest();
        $attempt = $this->create_attempt(false);

        /** @var \mod_quiz_generator $quizgenerator */
        $quizgenerator = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $quizid = (int) get_coursemodule_from_id('quiz', $attempt['cmid'], 0, false, MUST_EXIST)->instance;
        $guest = guest_user();
        $this->setGuestUser();
        $guestattempt = $quizgenerator->create_attempt($quizid, $guest->id);
        $this->assertTrue(isguestuser());
        $this->assertSame($attempt['cmid'], option::attempt_cmid((int) $guestattempt->id, (int) $guest->id));

        $this->arrange(['attempt' => (int) $guestattempt->id] + $this->base_request($attempt));
        $this->assertFalse(summary_page::maybe_skip());
        $this->assertArrayNotHasKey('finishattempt', $_GET);

        // Control: the student's own attempt on the same quiz.
        $this->setUser($attempt['userid']);
        $this->arrange($this->base_request($attempt));
        $this->assertTrue(summary_page::maybe_skip());
    }

    /**
     * The plugin acts on the quiz attempt-processing script and on nothing else.
     *
     * The web service entry point is the case that matters: mod_quiz_process_attempt
     * finishes attempts for the Moodle app without ever loading processattempt.php,
     * so the option is deliberately browser-only and this pins that boundary.
     *
     * @return void
     */
    public function test_other_scripts_are_left_alone(): void {
        $this->resetAfterTest();
        $request = $this->base_request($this->create_attempt(false));

        foreach (['/webservice/rest/server.php', '/mod/quiz/summary.php', '/course/view.php'] as $script) {
            $this->arrange($request, $script);
            $this->assertFalse(summary_page::maybe_skip(), "$script must not be rewritten.");
            $this->assertArrayNotHasKey('finishattempt', $_GET);
        }

        // Control: the same request on the attempt-processing script is rewritten.
        $this->arrange($request);
        $this->assertTrue(summary_page::maybe_skip());
    }
}

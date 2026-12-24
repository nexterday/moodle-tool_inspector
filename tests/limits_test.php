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

namespace tool_inspector;

use context_course;
use context_module;
use tool_inspector\local\class_inspector;
use tool_inspector\local\finder;
use tool_inspector\local\finding;
use tool_inspector\local\viewer;
use tool_inspector\local\webservice_inspector;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\inspector::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\viewer::class)]
/**
 * What people looking may not learn, and special cases in which a simple rule would give a wrong cause.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \tool_inspector\local\inspector
 * @covers    \tool_inspector\local\viewer
 */
final class limits_test extends \advanced_testcase {
    use helper;

    /**
     * Forbids a permission for a role in the course.
     *
     * @param string $role short name of the role
     * @param string[] $capabilities the permissions
     */
    private function forbid(string $role, array $capabilities): void {
        global $DB;
        $roleid = (int)$DB->get_field('role', 'id', ['shortname' => $role]);
        foreach ($capabilities as $capability) {
            assign_capability($capability, CAP_PROHIBIT, $roleid, context_course::instance($this->course->id)->id, true);
        }
        accesslib_clear_all_caches_for_unit_testing();
    }

    /**
     * Adds an attempt of the learner.
     *
     * @param \stdClass $quiz the quiz
     * @param string $state state of the attempt
     * @param int $number number of the attempt
     */
    private function add_attempt(\stdClass $quiz, string $state, int $number = 1): void {
        global $DB;
        $DB->insert_record('quiz_attempts', (object)['quiz' => $quiz->id, 'userid' => $this->student->id, 'attempt' => $number,
            'uniqueid' => 980000 + (int)$quiz->id * 10 + $number, 'layout' => '1,0', 'currentpage' => 0, 'preview' => 0,
            'state' => $state, 'timestart' => time() - 100, 'timefinish' => 0, 'timemodified' => time()]);
    }

    /**
     * Marking without names: times, extensions and locks would tell whose work it is.
     */
    public function test_blind_marking(): void {
        global $DB;
        $this->make_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id, 'blindmarking' => 1,
            'assignsubmission_onlinetext_enabled' => 1, 'cutoffdate' => time() - DAYSECS]);
        $DB->insert_record('assign_submission', (object)['assignment' => $assign->id, 'userid' => $this->student->id,
            'timecreated' => 5, 'timemodified' => 5, 'status' => 'submitted', 'groupid' => 0, 'attemptnumber' => 0, 'latest' => 1]);
        $DB->insert_record('assign_user_flags', (object)['assignment' => $assign->id, 'userid' => $this->student->id,
            'locked' => 1, 'mailed' => 0, 'extensionduedate' => time() + DAYSECS, 'workflowstate' => '', 'allocatedmarker' => 0]);
        $personal = ['assign_submitted', 'assign_final', 'assign_extension', 'assign_locked'];

        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $result = $this->person($assign);
        array_map(fn($key) => $this->assert_not_found($key, $result), $personal);
        $this->assert_found('assign_blind', $result, finding::INFO);
        $this->assertSame(finding::LIKELY, $result->get('assign_blindclosed')->certainty);
        $this->assert_not_found('assign_ok', $result);
        $rows = (new class_inspector(new viewer(), $this->course, (int)$assign->cmid))->run(0);
        $this->assertNotContains('assign_locked', array_column($rows, 'key'));

        $DB->set_field('assign', 'revealidentities', 1, ['id' => $assign->id]);
        $this->assert_found('assign_locked', $this->person($assign));
        $this->setAdminUser();
        $DB->set_field('assign', 'revealidentities', 0, ['id' => $assign->id]);
        $this->assert_found('assign_locked', $this->person($assign));
    }

    /**
     * Conditions about completion and hidden groups show neither their text nor their result.
     */
    public function test_protected_conditions(): void {
        global $DB;
        $this->make_course(['enablecompletion' => 1]);
        $generator = $this->getDataGenerator();
        $first = $generator->create_module('page', ['course' => $this->course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $group = $generator->create_group(['courseid' => $this->course->id, 'name' => 'Secret group',
            'visibility' => GROUPS_VISIBILITY_NONE, 'participation' => 0]);
        $conditions = [['type' => 'completion', 'cm' => (int)$first->cmid, 'e' => COMPLETION_COMPLETE],
            ['type' => 'group', 'id' => (int)$group->id]];
        $json = json_encode(['op' => '&', 'c' => $conditions, 'showc' => [true, true]]);
        $page = $generator->create_module('page', ['course' => $this->course->id, 'availability' => $json]);
        $DB->insert_record('course_modules_completion', (object)['coursemoduleid' => $first->cmid,
            'userid' => $this->student->id, 'completionstate' => COMPLETION_COMPLETE_FAIL, 'timemodified' => 5]);
        $teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);
        $open = $this->assert_found('restrict_cm', $this->person($page));
        $this->assertStringContainsString('Secret group', json_encode($open->steps));
        $this->assertSame('MDL-75582', $open->bug);

        $this->forbid('editingteacher', ['report/progress:view', 'moodle/course:viewhiddengroups']);
        $closed = $this->assert_found('restrict_cm', $this->person($page));
        $this->assertStringNotContainsString('Secret group', json_encode($closed));
        $this->assertNotContains(false, array_column($closed->steps, 'ok'));
        $this->assertNotSame('MDL-75582', $closed->bug);
    }

    /**
     * Separate groups can be set for one activity only: own group, other group, no group, access to all groups.
     */
    public function test_groups_of_activity(): void {
        $this->make_course();
        $generator = $this->getDataGenerator();
        $forum = $generator->create_module('forum', ['course' => $this->course->id, 'groupmode' => SEPARATEGROUPS]);
        $own = $generator->create_group(['courseid' => $this->course->id]);
        $other = $generator->create_group(['courseid' => $this->course->id]);
        $inother = $generator->create_and_enrol($this->course, 'student');
        $innone = $generator->create_and_enrol($this->course, 'student');
        $teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        groups_add_member($own->id, $this->student->id);
        groups_add_member($own->id, $teacher->id);
        groups_add_member($other->id, $inother->id);
        $this->setUser($teacher);
        $people = [$this->student, $inother, $innone];
        $may = fn() => array_map(fn($person) => (new viewer())->may_inspect(
            $this->course,
            (int)$person->id,
            get_fast_modinfo($this->course)->cms[$forum->cmid]
        ), $people);
        $this->assertSame([true, true, true], $may());
        $this->forbid('editingteacher', ['moodle/site:accessallgroups']);
        $this->assertSame([true, false, false], $may());
        $this->assertSame(2, (new class_inspector(new viewer(), $this->course, (int)$forum->cmid))->count());
        groups_remove_member($own->id, $teacher->id);
        $this->assertSame([false, false, false], $may());
        $this->assertSame(0, (new class_inspector(new viewer(), $this->course, (int)$forum->cmid))->count());
    }

    /**
     * The lists of people follow the rules of the page "Participants".
     */
    public function test_participants(): void {
        global $DB;
        $this->make_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $this->student->id]);
        $this->setUser($teacher);
        $ids = fn() => array_column((new finder(new viewer()))->people('', $this->course), 'id');
        $this->assertContains((int)$this->student->id, $ids());
        $this->forbid('editingteacher', ['moodle/course:viewsuspendedusers']);
        $this->assertSame([(int)$teacher->id], $ids());
        $this->assertFalse((new viewer())->may_inspect($this->course, (int)$this->student->id));
        $this->assertSame(1, (new class_inspector(new viewer(), $this->course, (int)$page->cmid))->count());
        $this->forbid('editingteacher', ['moodle/course:viewparticipants']);
        $this->assertSame([], $ids());
    }

    /**
     * Courses without the permission do not push usable courses out of the list.
     */
    public function test_many_courses(): void {
        $this->make_course(['shortname' => 'zzz']);
        $generator = $this->getDataGenerator();
        $teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        for ($i = 0; $i <= finder::LIMIT; $i++) {
            $generator->enrol_user($teacher->id, $generator->create_course(['shortname' => "a$i"])->id, 'student');
        }
        $this->setUser($teacher);
        $this->assertSame([(int)$this->course->id], array_column((new finder(new viewer()))->courses(''), 'id'));
    }

    /**
     * Guest access opens a course for people without an enrolment, which Moodle does not say about other people.
     */
    public function test_guest_access(): void {
        global $DB;
        $this->make_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $this->student = $this->getDataGenerator()->create_user();
        $this->assertFalse($this->person($page)->is_open());
        $where = ['courseid' => $this->course->id, 'enrol' => 'guest'];
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, $where);
        $result = $this->person($page);
        $this->assert_found('enrol_asguest', $result, finding::INFO);
        $this->assertTrue($result->is_open());
        $this->assertNull($result->allowed);
        $DB->set_field('enrol', 'password', 'key', $where);
        $this->assert_found('enrol_none', $this->person($page));
        $DB->set_field('enrol', 'password', '', $where);
        $DB->set_field('course', 'visible', 0, ['id' => $this->course->id]);
        $this->assertFalse($this->person($page)->is_open());
    }

    /**
     * One allowed protocol is enough for a web service. The end date of an allowed account gives no verdict.
     */
    public function test_protocols(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $id = $DB->insert_record('external_services', (object)['name' => 'Test', 'enabled' => 1, 'restrictedusers' => 1,
            'timecreated' => time()]);
        $DB->insert_record('external_services_users', (object)['externalserviceid' => $id, 'userid' => $user->id,
            'validuntil' => time() + DAYSECS, 'timecreated' => time()]);
        $DB->insert_record('external_tokens', (object)['token' => 'abcdef0123456789', 'tokentype' => 0, 'userid' => $user->id,
            'externalserviceid' => $id, 'contextid' => SYSCONTEXTID, 'creatorid' => 2, 'timecreated' => time()]);
        $service = $DB->get_record('external_services', ['id' => $id]);
        $CFG->enablewebservices = 1;
        $CFG->webserviceprotocols = 'rest,soap';
        $roleid = $this->getDataGenerator()->create_role();
        role_assign($roleid, $user->id, \context_system::instance());
        assign_capability('webservice/rest:use', CAP_ALLOW, $roleid, SYSCONTEXTID, true);
        assign_capability('webservice/soap:use', CAP_PROHIBIT, $roleid, SYSCONTEXTID, true);
        $inspected = webservice_inspector::inspect($service, $user, '');
        $this->assertTrue($inspected->passes(), json_encode($inspected->steps));
        $this->assertStringContainsString('wrong way round', json_encode($inspected->steps));
        assign_capability('webservice/rest:use', CAP_PROHIBIT, $roleid, SYSCONTEXTID, true);
        $this->assertFalse(webservice_inspector::inspect($service, $user, '')->passes());
    }

    /**
     * A failing grade completes an activity that only asks for any grade.
     */
    public function test_failing_grade_completes(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $this->make_course(['enablecompletion' => 1]);
        foreach ([0 => 'completion_done', 1 => 'completion_failed'] as $pass => $expected) {
            $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id, 'grade' => 10,
                'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionusegrade' => 1, 'completionpassgrade' => $pass,
                'gradepass' => 5]);
            $this->add_attempt($quiz, 'finished');
            $DB->insert_record('quiz_grades', (object)['quiz' => $quiz->id, 'userid' => $this->student->id, 'grade' => 2,
                'timemodified' => 5]);
            quiz_update_grades($DB->get_record('quiz', ['id' => $quiz->id]), (int)$this->student->id);
            $this->assert_found($expected, $this->person($quiz), $pass ? finding::BLOCK : finding::OK);
        }
    }

    /**
     * Prepared attempts, attempts that wait for their grade, extra time, and people who only make previews.
     */
    public function test_quiz_states(): void {
        global $DB;
        $this->make_course();
        $settings = ['course' => $this->course->id, 'attempts' => 1, 'grade' => 10];
        $prepared = $this->getDataGenerator()->create_module('quiz', $settings);
        $this->add_attempt($prepared, 'notstarted');
        $result = $this->person($prepared);
        $this->assert_not_found('quiz_used', $result);
        $this->assert_found('grade_noattempt', $result);

        $submitted = $this->getDataGenerator()->create_module('quiz', $settings);
        $this->add_attempt($submitted, 'submitted');
        $result = $this->person($submitted);
        $this->assert_found('quiz_used', $result);
        $this->assert_found('grade_submitted', $result);

        $late = $this->getDataGenerator()->create_module('quiz', $settings + ['timeclose' => time() - 60,
            'overduehandling' => 'graceperiod', 'graceperiod' => HOURSECS]);
        $this->assert_found('dates_late', $this->person($late));
        $this->add_attempt($late, 'overdue');
        $result = $this->person($late);
        $this->assert_not_found('dates_late', $result);
        $this->assert_found('quiz_open', $result, finding::INFO);
        $DB->set_field('quiz', 'graceperiod', 10, ['id' => $late->id]);
        $result = $this->person($late);
        $this->assert_found('dates_late', $result);
        $this->assert_found('quiz_openlate', $result, finding::INFO);

        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->assert_not_found('dates_late', $this->person($late));
    }

    /**
     * The course total depends on grades hidden for one person, not only on hidden columns.
     */
    public function test_hidden_total(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $this->make_course();
        grade_set_setting((int)$this->course->id, 'report_user_showtotalsifcontainhidden', 0);
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id]);
        $item = \grade_item::fetch(['iteminstance' => $assign->id, 'itemmodule' => 'assign', 'courseid' => $this->course->id]);
        $item->update_final_grade($this->student->id, 50);
        grade_regrade_final_grades((int)$this->course->id);
        $this->assert_not_found('grade_totalhidden', $this->person());
        $DB->set_field('grade_grades', 'hidden', 1, ['itemid' => $item->id, 'userid' => $this->student->id]);
        $this->assert_found('grade_totalhidden', $this->person());
        $DB->set_field('grade_grades', 'hidden', 0, ['itemid' => $item->id]);
        $DB->set_field('grade_items', 'hidden', 1, ['id' => $item->id]);
        $this->assert_found('grade_totalhidden', $this->person());
    }

    /**
     * A grade locked in the gradebook closes the assignment. Work that was submitted can then no longer be changed.
     */
    public function test_locked_grade(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $this->make_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id,
            'assignsubmission_onlinetext_enabled' => 1, 'submissiondrafts' => 0]);
        $DB->insert_record('assign_submission', (object)['assignment' => $assign->id, 'userid' => $this->student->id,
            'timecreated' => 5, 'timemodified' => 5, 'status' => 'submitted', 'groupid' => 0, 'attemptnumber' => 0, 'latest' => 1]);
        $this->assertStringContainsString('can still be changed', $this->person($assign)->get('assign_submitted')->text);
        $item = \grade_item::fetch(['iteminstance' => $assign->id, 'itemmodule' => 'assign', 'courseid' => $this->course->id]);
        $item->update_final_grade($this->student->id, 50);
        \grade_grade::fetch(['itemid' => $item->id, 'userid' => $this->student->id])->set_locked(1);
        $result = $this->person($assign);
        $this->assert_found('assign_gradelocked', $result);
        $this->assertStringNotContainsString('can still be changed', $result->get('assign_submitted')->text);
        $this->assert_not_found('assign_ok', $result);
    }

    /**
     * Phases and late work of a workshop, and people for whom dates do not count.
     */
    public function test_workshop_and_free_people(): void {
        global $DB;
        $this->make_course();
        $workshop = $this->getDataGenerator()->create_module('workshop', ['course' => $this->course->id,
            'submissionend' => time() - 60]);
        $this->assert_found('dates_phase', $this->person($workshop), finding::INFO);
        $DB->set_field('workshop', 'phase', 20, ['id' => $workshop->id]);
        $this->assert_found('dates_late', $this->person($workshop));
        $DB->set_field('workshop', 'latesubmissions', 1, ['id' => $workshop->id]);
        $this->assert_found('dates_ok', $this->person($workshop), finding::OK);

        $data = $this->getDataGenerator()->create_module('data', ['course' => $this->course->id,
            'timeavailableto' => time() - 60]);
        $this->assert_found('dates_late', $this->person($data));
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->assert_found('dates_free', $this->person($data), finding::OK);
    }

    /**
     * Settings that stop nobody: a policy tool without a policy, diverted emails with an exception, locks that are off.
     */
    public function test_harmless_settings(): void {
        global $CFG, $DB;
        $this->make_course();
        $CFG->sitepolicyhandler = 'tool_policy';
        $DB->set_field('user', 'policyagreed', 0, ['id' => $this->student->id]);
        $this->assert_not_found('account_policy', $this->person());
        $CFG->sitepolicyhandler = '';
        $CFG->sitepolicy = 'https://example.com/policy';
        $this->assert_found('account_policy', $this->person());

        $CFG->divertallemailsto = 'test@example.com';
        $this->assert_found('message_diverted', $this->person());
        $CFG->divertallemailsexcept = preg_quote($this->student->email, '/');
        $this->assert_not_found('message_diverted', $this->person());

        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $this->course->id]);
        $context = context_module::instance($forum->cmid);
        $context->set_locked(true);
        $CFG->contextlocking = 0;
        $this->assert_not_found('forum_noreply', $this->person($forum));
        $CFG->contextlocking = 1;
        $this->assert_found('forum_noreply', $this->person($forum));
        $explain = fn(int $userid) => \tool_inspector\local\util\permission_explainer::explain(
            'mod/forum:replypost',
            $context,
            $userid
        )->allowed;
        $this->assertFalse($explain((int)$this->student->id));
        $CFG->contextlockappliestoadmin = 0;
        $this->assertTrue($explain((int)get_admin()->id));
        $CFG->contextlockappliestoadmin = 1;
        $this->assertFalse($explain((int)get_admin()->id));
    }
}

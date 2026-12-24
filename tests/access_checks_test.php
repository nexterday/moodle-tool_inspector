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
use tool_inspector\local\check;
use tool_inspector\local\finding;
use tool_inspector\local\inspector;
use tool_inspector\local\subject;
use tool_inspector\local\viewer;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\inspector::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\account::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\enrolment::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\visibility::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\history::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\util\context_health::class)]
/**
 * Creates faults around accounts, enrolment and visibility and expects their exact cause.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \tool_inspector\local\inspector
 * @covers    \tool_inspector\local\check\account
 * @covers    \tool_inspector\local\check\enrolment
 * @covers    \tool_inspector\local\check\visibility
 * @covers    \tool_inspector\local\check\history
 * @covers    \tool_inspector\local\util\context_health
 */
final class access_checks_test extends \advanced_testcase {
    use helper;

    /**
     * Without a fault no cause is named.
     */
    public function test_nothing_wrong(): void {
        $this->make_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $result = $this->person($page);
        $this->assertTrue($result->allowed);
        $this->assertSame([], $result->filter([finding::BLOCK], finding::ACCESS));
        $this->assertSame([], $result->filter([finding::BLOCK], finding::USE));
        $this->assertSame([], $result->filter([finding::UNKNOWN, finding::WARNING]));
        $this->assert_found('enrol_path', $result, finding::INFO);
        $this->assert_found('cm_visible', $result, finding::OK);
    }

    /**
     * States of the account that lock people out.
     */
    public function test_account(): void {
        global $DB;
        $this->make_course();
        $states = [
            'account_suspended' => ['suspended', 1],
            'account_unconfirmed' => ['confirmed', 0],
            'account_nologin' => ['auth', 'nologin'],
        ];
        foreach ($states as $key => [$field, $value]) {
            $before = $DB->get_field('user', $field, ['id' => $this->student->id]);
            $DB->set_field('user', $field, $value, ['id' => $this->student->id]);
            $result = $this->person();
            $this->assertFalse($result->allowed);
            $this->assert_found($key, $result);
            $DB->set_field('user', $field, $before, ['id' => $this->student->id]);
        }
    }

    /**
     * Pages Moodle puts before all others, and a login that fails.
     */
    public function test_interruptions(): void {
        global $CFG, $DB;
        $this->make_course();
        set_user_preference('auth_forcepasswordchange', 1, $this->student);
        $this->assert_found('account_password', $this->person());
        unset_user_preference('auth_forcepasswordchange', $this->student);

        $CFG->handlebounces = true;
        set_user_preferences(['email_bounce_count' => 20, 'email_send_count' => 21], $this->student);
        $result = $this->person();
        $this->assert_found('account_bounce', $result);
        $this->assert_found('message_bounced', $result);
        $CFG->handlebounces = false;
        $this->assert_not_found('account_bounce', $this->person());

        $DB->set_field('user', 'firstname', '', ['id' => $this->student->id]);
        $this->assert_found('account_profile', $this->person());
        $DB->set_field('user', 'firstname', 'Sam', ['id' => $this->student->id]);

        $DB->set_field('user', 'auth', 'ldap', ['id' => $this->student->id]);
        $this->assert_found('account_auth', $this->person());
        $DB->set_field('user', 'auth', 'manual', ['id' => $this->student->id]);

        set_config('lockoutthreshold', 3);
        set_config('lockoutduration', HOURSECS);
        set_user_preference('login_lockout', time(), $this->student);
        $this->assert_found('account_locked', $this->person());
        unset_user_preference('login_lockout', $this->student);

        set_config('maintenance_enabled', 1);
        $this->assert_found('account_maintenance', $this->person());
        set_config('maintenance_enabled', 0);

        set_config('sitepolicy', 'https://example.com/policy');
        $this->assert_found('account_policy', $this->person());
    }

    /**
     * Enrolments that do not count.
     */
    public function test_enrolment(): void {
        global $DB;
        $this->make_course();
        $id = $DB->get_field('user_enrolments', 'id', ['userid' => $this->student->id], MUST_EXIST);
        $enrolid = $DB->get_field('user_enrolments', 'enrolid', ['id' => $id]);
        $faults = [
            'enrol_suspended' => ['user_enrolments', 'status', ENROL_USER_SUSPENDED, $id],
            'enrol_future' => ['user_enrolments', 'timestart', time() + DAYSECS, $id],
            'enrol_ended' => ['user_enrolments', 'timeend', time() - DAYSECS, $id],
            'enrol_instance' => ['enrol', 'status', ENROL_INSTANCE_DISABLED, $enrolid],
        ];
        foreach ($faults as $key => [$table, $field, $value, $rowid]) {
            $before = $DB->get_field($table, $field, ['id' => $rowid]);
            $DB->set_field($table, $field, $value, ['id' => $rowid]);
            $result = $this->person();
            $this->assertFalse($result->allowed, $key);
            $this->assert_found($key, $result);
            $DB->set_field($table, $field, $before, ['id' => $rowid]);
        }
        // The same enrolment at another moment.
        $DB->set_field('user_enrolments', 'timeend', time() + DAYSECS, ['id' => $id]);
        $this->assert_found('enrol_path_until', $this->person(), finding::INFO);
        $this->assertSame(finding::BLOCK, $this->person(null, time() + WEEKSECS)->get('enrol_ended')->status);

        $DB->delete_records('user_enrolments', ['id' => $id]);
        $this->assert_found('enrol_none', $this->person());
    }

    /**
     * Somebody who was unenrolled still sees the course through a role in the category.
     */
    public function test_still_sees_course(): void {
        global $DB;
        $this->make_course();
        $instance = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->unenrol_user($instance, $this->student->id);
        $this->assertFalse($this->person()->allowed);

        $manager = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($manager, $this->student->id, \context_coursecat::instance($this->course->category));
        $result = $this->person();
        $this->assertTrue($result->allowed);
        $finding = $this->assert_found('enrol_role', $result, finding::INFO);
        $this->assertNotEmpty($finding->steps);
        $this->assert_not_found('enrol_none', $result);
    }

    /**
     * Two enrolments: one ended, the other keeps the course open.
     */
    public function test_second_enrolment(): void {
        global $DB;
        $this->make_course();
        $this->getDataGenerator()->enrol_user($this->student->id, $this->course->id, 'student', 'self');
        $sql = "UPDATE {user_enrolments} SET timeend = ?
                 WHERE userid = ? AND enrolid IN (SELECT id FROM {enrol} WHERE enrol = 'manual')";
        $DB->execute($sql, [time() - DAYSECS, $this->student->id]);
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['courseid' => $this->course->id, 'enrol' => 'self']);
        $result = $this->person();
        $this->assertTrue($result->allowed);
        $this->assert_found('enrol_path', $result, finding::INFO);
        $this->assert_found('enrol_ended', $result, finding::OK);
    }

    /**
     * Enrolled without a role.
     */
    public function test_no_role(): void {
        $this->make_course();
        role_unassign_all(['userid' => $this->student->id]);
        $this->assert_found('enrol_norole', $this->person(), finding::WARNING);
    }

    /**
     * Hidden course and hidden category.
     */
    public function test_hidden_course(): void {
        $this->make_course(['visible' => 0]);
        $result = $this->person();
        $this->assertFalse($result->allowed);
        $this->assert_found('course_hidden', $result);

        $category = $this->getDataGenerator()->create_category();
        $this->course = $this->getDataGenerator()->create_course(['category' => $category->id]);
        $this->getDataGenerator()->enrol_user($this->student->id, $this->course->id);
        $category->hide();
        $this->assert_found('course_hiddencategory', $this->person());
    }

    /**
     * Hidden, stealth and deleted activities, hidden sections.
     */
    public function test_visibility(): void {
        global $CFG, $DB;
        $this->make_course(['numsections' => 2]);
        $generator = $this->getDataGenerator();
        $hidden = $generator->create_module('page', ['course' => $this->course->id, 'visible' => 0]);
        $finding = $this->assert_found('cm_hidden', $this->person($hidden));
        $this->assertStringContainsString('modedit.php', $finding->fixurl->out(false));

        $CFG->allowstealth = 1;
        $stealth = $generator->create_module('page', ['course' => $this->course->id, 'visibleoncoursepage' => 0]);
        $result = $this->person($stealth);
        $this->assertTrue($result->allowed);
        $this->assert_found('cm_stealth', $result, finding::INFO);

        $page = $generator->create_module('page', ['course' => $this->course->id, 'section' => 1]);
        $section = get_fast_modinfo($this->course->id)->get_section_info(1);
        \core_courseformat\formatactions::section($this->course)->update($section, ['visible' => 0]);
        $this->assert_found('section_hidden', $this->person($page));
        $section = get_fast_modinfo($this->course->id)->get_section_info(1);
        \core_courseformat\formatactions::section($this->course)->update($section, ['visible' => 1]);

        $DB->set_field('course_modules', 'deletioninprogress', 1, ['id' => $page->cmid]);
        rebuild_course_cache((int)$this->course->id, true);
        $this->assert_found('cm_deleting', $this->person($page));

        $this->assert_found('cm_none', $this->person((object)['cmid' => 99999999]));
        $DB->set_field('modules', 'visible', 0, ['name' => 'page']);
        rebuild_course_cache((int)$this->course->id, true);
        $this->assert_found('cm_moduleoff', $this->person($hidden));
    }

    /**
     * Without the permission to view, Moodle hides an activity and says nothing.
     */
    public function test_no_view_permission(): void {
        global $DB;
        $this->make_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id]);
        $student = $DB->get_field('role', 'id', ['shortname' => 'student']);
        $context = context_module::instance($quiz->cmid);
        assign_capability('mod/quiz:view', CAP_PROHIBIT, $student, $context->id);
        $finding = $this->assert_found('cm_noview', $this->person($quiz));
        $this->assertStringContainsString($quiz->name, implode(' ', array_column($finding->steps, 'text')));
    }

    /**
     * A damaged context path (MDL-72574).
     */
    public function test_damaged_context(): void {
        global $DB;
        $this->make_course();
        $context = context_course::instance($this->course->id);
        $DB->set_field('context', 'path', '/1/99999999/' . $context->id, ['id' => $context->id]);
        $finding = $this->person()->get('enrol_context');
        $this->assertNotNull($finding);
        $this->assertSame('MDL-72574', $finding->bug);
        $this->assertNotNull($this->content()->get('content_context'));
    }

    /**
     * Moodle refuses, and no check knows why: the alarm is raised.
     */
    public function test_unexplained(): void {
        $this->make_course(['visible' => 0]);
        $subject = new subject(new viewer(), $this->student, get_course($this->course->id));
        $result = (new inspector([]))->run(check::PERSON, $subject);
        $this->assertFalse($result->allowed);
        $this->assertNotNull($result->get('unexplained'));
    }

    /**
     * A check of another plugin that names a wrong cause or fails is not believed.
     */
    public function test_foreign_checks(): void {
        $this->make_course();
        $wrong = new class implements check {
            /** @var bool Whether the check fails. */
            public bool $fails = false;

            #[\Override]
            public function get_name(): string {
                return 'foreign';
            }

            #[\Override]
            public function applies(string $scope, subject $subject): bool {
                return true;
            }

            #[\Override]
            public function is_core_access(): bool {
                return true;
            }

            #[\Override]
            public function run(subject $subject): array {
                if ($this->fails) {
                    throw new \RuntimeException('Broken');
                }
                return [new finding('foreign', finding::BLOCK, 'Not true')];
            }
        };
        $subject = new subject(new viewer(), $this->student, get_course($this->course->id));
        $result = (new inspector([$wrong]))->run(check::PERSON, $subject);
        $this->assertSame(finding::REPORTED, $result->get('foreign')->certainty);
        $this->assertTrue($result->is_open());

        $wrong->fails = true;
        $result = (new inspector([$wrong]))->run(check::PERSON, $subject);
        $this->assertNotNull($result->get('checkfailed'));
        $this->assertDebuggingCalled();
    }

    /**
     * Changes from the log, only on request.
     */
    public function test_history(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        set_config('buffersize', 0, 'logstore_standard');
        get_log_manager(true);
        $this->make_course();
        $this->assert_not_found('history_some', $this->person());
        $finding = $this->assert_found('history_some', $this->person(null, 0, true), finding::INFO);
        $this->assertGreaterThanOrEqual(2, count($finding->steps));
    }
}

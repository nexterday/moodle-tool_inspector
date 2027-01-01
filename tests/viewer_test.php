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

use core_external\external_api;
use tool_inspector\local\check;
use tool_inspector\local\class_inspector;
use tool_inspector\local\finder;
use tool_inspector\local\finding;
use tool_inspector\local\inspector;
use tool_inspector\local\subject;
use tool_inspector\local\viewer;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\viewer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\finder::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\class_inspector::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\external\search::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\external\check_class::class)]
/**
 * Who may see whom and what.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \tool_inspector\local\viewer
 * @covers    \tool_inspector\local\finder
 * @covers    \tool_inspector\local\class_inspector
 * @covers    \tool_inspector\external\search
 * @covers    \tool_inspector\external\check_class
 */
final class viewer_test extends \advanced_testcase {
    use helper;

    /**
     * Separate groups: own group, other group, no group, and somebody with access to all groups.
     */
    public function test_groups(): void {
        $this->make_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $generator = $this->getDataGenerator();
        $page = $generator->create_module('page', ['course' => $this->course->id]);
        $own = $generator->create_group(['courseid' => $this->course->id]);
        $other = $generator->create_group(['courseid' => $this->course->id]);
        $inown = $this->student;
        $inother = $generator->create_and_enrol($this->course, 'student');
        $innone = $generator->create_and_enrol($this->course, 'student');
        $outside = $generator->create_user();
        groups_add_member($own->id, $inown->id);
        groups_add_member($other->id, $inother->id);
        $roleid = $generator->create_role(['archetype' => 'editingteacher']);
        $context = \context_course::instance($this->course->id);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $roleid, $context->id, true);
        $limited = $generator->create_and_enrol($this->course, 'editingteacher');
        role_assign($roleid, $limited->id, $context->id);
        $teacher = $generator->create_and_enrol($this->course, 'editingteacher');

        $may = function (\stdClass $user) use ($inown, $inother, $innone, $outside): array {
            $this->setUser($user);
            $viewer = new viewer();
            return array_map(
                fn($person) => $viewer->may_inspect($this->course, (int)$person->id),
                [$inown, $inother, $innone, $outside]
            );
        };
        // Somebody without a group of their own sees nobody.
        $this->assertSame([false, false, false, false], $may($limited));
        $this->assertSame([], (new finder(new viewer()))->people('', $this->course));
        $this->assertSame(0, (new class_inspector(new viewer(), $this->course, (int)$page->cmid))->count());
        $this->assertSame([], (new class_inspector(new viewer(), $this->course, (int)$page->cmid))->run(0));

        groups_add_member($own->id, $limited->id);
        $this->assertSame([true, false, false, false], $may($limited));
        $ids = array_column((new finder(new viewer()))->people('', $this->course), 'id');
        $this->assertEqualsCanonicalizing([(int)$inown->id, (int)$limited->id], $ids);
        $rows = (new class_inspector(new viewer(), $this->course, (int)$page->cmid))->run(0);
        $this->assertEqualsCanonicalizing([(int)$inown->id, (int)$limited->id], array_column($rows, 'userid'));
        $profile = (new \moodle_url('/user/view.php', ['id' => $inother->id, 'course' => $this->course->id]))->out(false);
        $this->assertSame([], (new finder(new viewer()))->people($profile, $this->course));

        $this->assertSame([true, true, true, false], $may($teacher));
        $this->assertSame([true, true, true, true], $may(get_admin()));
        $this->assertSame([false, false, false, false], $may($inown));
    }

    /**
     * Teachers learn neither the state of an account nor stored values.
     */
    public function test_teacher_sees_less(): void {
        global $CFG, $DB;
        $this->make_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $DB->set_field('user', 'suspended', 1, ['id' => $this->student->id]);
        $user = $DB->get_record('user', ['id' => $this->student->id]);
        $this->setUser($teacher);
        $result = (new inspector())->run(check::PERSON, new subject(new viewer(), $user, $this->course));
        $this->assertNull($result->get('account_suspended'));
        $this->assertSame(finding::BLOCK, $result->get('account_detail')->status);
        $this->assertStringNotContainsStringIgnoringCase('suspend', json_encode($result->findings));
        $this->assertSame([], array_filter(array_column($result->findings, 'evidence')));

        // A setting about emails is no reason against access.
        $DB->set_field('user', 'suspended', 0, ['id' => $this->student->id]);
        $CFG->noemailever = true;
        $result = $this->person();
        $this->assertTrue($result->is_open());
        $this->assertNull($result->get('account_detail'));
        $this->assertSame(finding::MESSAGE, $result->get('message_detail')->topic);
        $CFG->noemailever = false;
        $DB->set_field('user', 'suspended', 1, ['id' => $this->student->id]);

        $this->setAdminUser();
        $result = (new inspector())->run(check::PERSON, new subject(new viewer(), $user, $this->course));
        $this->assertNotNull($result->get('account_suspended'));
        $this->assertNotEmpty($result->get('account_suspended')->evidence);
    }

    /**
     * Search for people by everything support staff has at hand.
     */
    public function test_people(): void {
        global $CFG;
        $this->make_course();
        $user = $this->getDataGenerator()->create_user(['username' => 'zz.unusual', 'email' => 'Zoe.Q@example.org',
            'idnumber' => 'ID-77', 'firstname' => 'Zoe', 'lastname' => "Quinn & O'Neill"]);
        $finder = new finder(new viewer());
        $link = $CFG->wwwroot . '/user/profile.php?id=' . $user->id;
        foreach (['zz.unusual', 'Zoe.Q@example.org', 'ID-77', 'zoe quin', 'Quinn, Zoe', (string)$user->id, $link] as $text) {
            $this->assertContains((int)$user->id, array_column($finder->people($text, null), 'id'), $text);
        }
        $this->assertSame([], $finder->people('', null));
        $this->assertSame([], $finder->people('%', null));
        $this->assertSame([], $finder->people("x' OR 1=1", null));

        // A teacher cannot find people of other courses, and emails only when they are visible anyway.
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);
        $finder = new finder(new viewer());
        $this->assertSame([], $finder->people('zz.unusual', null));
        $this->assertSame([], $finder->people('zz.unusual', $this->course));
        set_config('showuseridentity', '');
        $this->assertSame([], $finder->people($this->student->email, $this->course));
        set_config('showuseridentity', 'email');
        $this->assertCount(1, $finder->people($this->student->email, $this->course));
    }

    /**
     * Pasted addresses.
     */
    public function test_links(): void {
        global $CFG, $DB;
        $this->make_course(['numsections' => 1]);
        $generator = $this->getDataGenerator();
        $forum = $generator->create_module('forum', ['course' => $this->course->id]);
        $discussion = $generator->get_plugin_generator('mod_forum')->create_discussion([
            'course' => $this->course->id, 'forum' => $forum->id, 'userid' => $this->student->id]);
        $section = $DB->get_field('course_sections', 'id', ['course' => $this->course->id, 'section' => 1]);
        $id = (int)$this->course->id;
        $cmid = (int)$forum->cmid;
        $links = [
            "/course/view.php?id=$id" => ['course' => $id],
            "/course/section.php?id=$section" => ['course' => $id],
            "/grade/report/grader/index.php?id=$id" => ['course' => $id],
            "/mod/forum/view.php?id=$cmid#p1" => ['cm' => $cmid],
            "/mod/forum/index.php?id=$id" => ['course' => $id],
            "/mod/forum/discuss.php?d={$discussion->id}" => ['cm' => $cmid],
            "/mod/quiz/review.php?attempt=5&cmid=$cmid" => ['cm' => $cmid],
            "/course/modedit.php?update=$cmid&return=1" => ['cm' => $cmid],
            "/user/view.php?id=5&course=$id" => ['user' => 5, 'course' => $id],
            "/mod/forum/view.php?id[]=1" => [],
            "/mod/quiz/review.php?attempt=999999999" => [],
        ];
        foreach ($links as $link => $expected) {
            $this->assertSame($expected, finder::parse_link($CFG->wwwroot . $link), $link);
        }
        $this->assertSame([], finder::parse_link('https://elsewhere.example/course/view.php?id=2'));
        $this->assertSame([], finder::parse_link($CFG->wwwroot . '.elsewhere.example/course/view.php?id=2'));
    }

    /**
     * Search through the web service, with rights.
     */
    public function test_search_service(): void {
        global $CFG;
        $this->make_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'name' => 'Reading & "notes"']);
        $other = $this->getDataGenerator()->create_course(['fullname' => 'Unrelated place']);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);
        $search = function (string $kind, string $query, int $courseid = 0): array {
            $_POST['sesskey'] = sesskey();
            return external_api::call_external_function('tool_inspector_search', [
                'kind' => $kind, 'query' => $query, 'courseid' => $courseid]);
        };
        $id = (int)$this->course->id;
        $this->assertSame('Reading & "notes"', $search('activity', 'reading', $id)['data'][0]['name']);
        $this->assertCount(1, $search('course', '')['data']);
        $this->assertCount(0, $search('course', 'Unrelated')['data']);
        $this->assertNotEmpty($search('capability', 'quiz:attempt', $id)['data']);
        $this->assertTrue($search('person', 'a')['error']);
        $this->assertTrue($search('person', 'a', (int)$other->id)['error']);
        $this->assertTrue($search('nonsense', 'a', $id)['error']);
        $this->setUser($this->student);
        $this->assertTrue($search('person', 'a', $id)['error']);
        $this->assertSame('nopermissions', $search('course', '')['exception']->errorcode);
        $this->setAdminUser();
        $this->assertCount(1, $search('course', 'Unrelated')['data']);
        $link = $CFG->wwwroot . '/mod/page/view.php?id=' . $page->cmid;
        $this->assertSame((string)$id, $search('course', $link)['data'][0]['id']);
        $this->assertSame((string)$page->cmid, $search('activity', $link, $id)['data'][0]['id']);
    }

    /**
     * The search for courses refuses people who may inspect nothing. An empty list would look like a fault.
     */
    public function test_search_courses_refused(): void {
        global $DB;
        $this->make_course();
        $generator = $this->getDataGenerator();
        // A failed call takes back the transaction that PHPUnit has opened.
        $this->preventResetByRollback();
        $search = function (string $query): array {
            $_POST['sesskey'] = sesskey();
            return external_api::call_external_function('tool_inspector_search', ['kind' => 'course', 'query' => $query]);
        };
        $suspended = $generator->create_and_enrol(
            $this->course,
            'editingteacher',
            null,
            'manual',
            0,
            0,
            ENROL_USER_SUSPENDED
        );
        $people = [
            'student' => $this->student,
            'suspended teacher' => $suspended,
            'no course' => $generator->create_user(),
            'guest' => guest_user(),
        ];
        foreach ($people as $name => $person) {
            $this->setUser($person);
            foreach (['', 'nothing has this name'] as $query) {
                $result = $search($query);
                $this->assertTrue($result['error'], $name);
                $this->assertSame('nopermissions', $result['exception']->errorcode, $name);
            }
        }

        // The right in one course is enough, and a search without a result stays an empty list.
        $teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $generator->enrol_user($teacher->id, $generator->create_course()->id, 'student');
        $manager = $generator->create_user();
        role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $manager->id, \context_system::instance());
        foreach ([$teacher, $manager] as $person) {
            $this->setUser($person);
            $this->assertFalse($search('')['error']);
            $this->assertNotEmpty($search('')['data']);
            $this->assertSame([], $search('nothing has this name')['data']);
        }
    }

    /**
     * A whole class through the web service, in pieces.
     */
    public function test_class_service(): void {
        $this->make_course();
        $generator = $this->getDataGenerator();
        $group = $generator->create_group(['courseid' => $this->course->id]);
        $condition = ['type' => 'group', 'id' => (int)$group->id];
        $page = $generator->create_module('page', [
            'course' => $this->course->id,
            'availability' => json_encode(['op' => '&', 'c' => [$condition], 'showc' => [true]]),
        ]);
        for ($i = 0; $i < class_inspector::CHUNK + 4; $i++) {
            $user = $generator->create_and_enrol($this->course, 'student');
            if ($i % 2) {
                groups_add_member($group->id, $user->id);
            }
        }
        $check = function (int $after) use ($page): array {
            $_POST['sesskey'] = sesskey();
            return external_api::call_external_function('tool_inspector_check_class', [
                'cmid' => (int)$page->cmid, 'after' => $after]);
        };
        $first = $check(0)['data'];
        $this->assertCount(class_inspector::CHUNK, $first['rows']);
        $second = $check($first['next'])['data'];
        $this->assertSame(0, $second['next']);
        $rows = array_merge($first['rows'], $second['rows']);
        $this->assertCount(class_inspector::CHUNK + 5, $rows);
        $this->assertCount(27, array_filter($rows, fn($row) => $row['usable']));
        $keys = array_unique(array_column(array_filter($rows, fn($row) => !$row['open']), 'key'));
        $this->assertSame(['restrict_cm'], array_values($keys));

        $this->setUser($this->student);
        $this->assertTrue($check(0)['error']);
        // Somebody with the right to inspect but without a view of the hidden activity learns nothing about it.
        $roleid = $generator->create_role();
        $context = \context_course::instance($this->course->id);
        assign_capability(viewer::INSPECT, CAP_ALLOW, $roleid, $context->id);
        assign_capability('moodle/course:viewparticipants', CAP_ALLOW, $roleid, $context->id);
        $helper = $generator->create_and_enrol($this->course, 'student');
        role_assign($roleid, $helper->id, $context->id);
        $this->setUser($helper);
        $this->assertTrue($check(0)['error']);
        $this->assertSame([], (new finder(new viewer()))->activities('', $this->course));
    }
}

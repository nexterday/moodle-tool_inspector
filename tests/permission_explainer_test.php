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

use context;
use context_course;
use context_coursecat;
use context_module;
use context_system;
use tool_inspector\local\util\permission_explainer;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\util\permission_explainer::class)]
/**
 * Tests for the explanation of permissions.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \tool_inspector\local\util\permission_explainer
 */
final class permission_explainer_test extends \advanced_testcase {
    /**
     * Names are plain text, because the templates escape them.
     */
    public function test_names_are_plain_text(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['fullname' => 'Biology & Chemistry']);
        $user = $generator->create_and_enrol($course, 'student');
        $explained = permission_explainer::explain('mod/quiz:attempt', context_course::instance($course->id), (int)$user->id);
        $texts = implode(' ', array_column($explained->steps, 'text'));
        $this->assertStringContainsString('Biology & Chemistry', $texts);
        $this->assertStringNotContainsString('&amp;', $texts);
    }

    /**
     * The explanation gives the same answer as Moodle for many random combinations of roles and overrides.
     */
    public function test_agrees_with_moodle(): void {
        $this->resetAfterTest();
        mt_srand(20261224);
        $generator = $this->getDataGenerator();
        $category = $generator->create_category();
        $course = $generator->create_course(['category' => $category->id]);
        $page = $generator->create_module('page', ['course' => $course->id]);
        $contexts = [
            context_system::instance(),
            context_coursecat::instance($category->id),
            context_course::instance($course->id),
            context_module::instance($page->cmid),
        ];
        $capability = 'mod/page:view';
        $permissions = [CAP_INHERIT, CAP_ALLOW, CAP_PREVENT, CAP_PROHIBIT];
        $seen = ['yes' => 0, 'no' => 0];
        for ($round = 0; $round < 60; $round++) {
            $user = $generator->create_user();
            for ($i = 0; $i < 3; $i++) {
                $roleid = $generator->create_role();
                foreach ($contexts as $context) {
                    // Prohibitions are rare, else they would decide nearly every round.
                    $permission = $permissions[mt_rand(0, 9) === 0 ? 3 : mt_rand(0, 2)];
                    if ($permission !== CAP_INHERIT) {
                        assign_capability($capability, $permission, $roleid, $context->id, true);
                    }
                }
                role_assign($roleid, $user->id, $contexts[mt_rand(0, 3)]->id);
            }
            accesslib_clear_all_caches_for_unit_testing();
            foreach ($contexts as $context) {
                $expected = has_capability($capability, $context, $user);
                $explained = permission_explainer::explain($capability, $context, (int)$user->id);
                $this->assertSame($expected, $explained->allowed, json_encode($explained->steps));
                $this->assertNotEmpty($explained->steps);
                $seen[$expected ? 'yes' : 'no']++;
            }
        }
        $this->assertGreaterThan(20, min($seen));
    }

    /**
     * Special people and places.
     */
    public function test_special_cases(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = context_course::instance($course->id);
        $user = $generator->create_and_enrol($course, 'editingteacher');
        $explain = fn(string $name, context $where, $who) => permission_explainer::explain($name, $where, (int)$who->id);

        $this->assertSame('admin', $explain('moodle/course:update', $context, get_admin())->reason);
        $this->assertSame('missing', $explain('mod/nothing:here', $context, $user)->reason);
        $this->assertSame('guest', $explain('moodle/course:update', $context, guest_user())->reason);
        $this->assertSame('allowed', $explain('moodle/course:update', $context, $user)->reason);
        $this->assertSame('notset', $explain('moodle/site:config', context_system::instance(), $user)->reason);

        $prohibiting = $generator->create_role();
        assign_capability('moodle/course:update', CAP_PROHIBIT, $prohibiting, $context->id);
        role_assign($prohibiting, $user->id, $context->id);
        $explained = $explain('moodle/course:update', $context, $user);
        $this->assertSame('prohibited', $explained->reason);
        $this->assertCount(1, $explained->decisive);
        $this->assertSame($prohibiting, (int)$explained->decisive[0]->roleid);
        $this->assertFalse(has_capability('moodle/course:update', $context, $user));

        role_unassign($prohibiting, $user->id, $context->id);
        set_config('contextlocking', 1);
        $context->set_locked(true);
        $this->assertSame('locked', $explain('moodle/course:update', $context, $user)->reason);
        $this->assertFalse(has_capability('moodle/course:update', $context, $user));
        $context->set_locked(false);

        delete_user($DB->get_record('user', ['id' => $user->id]));
        $this->assertSame('deleted', $explain('moodle/course:update', $context, $user)->reason);
    }
}

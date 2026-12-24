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

use core_availability\info_module;
use tool_inspector\local\finding;
use tool_inspector\local\subject;
use tool_inspector\local\util\restriction_explainer;
use tool_inspector\local\viewer;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/helper.php');
require_once($CFG->libdir . '/completionlib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\util\restriction_explainer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\restriction::class)]
/**
 * Tests for the explanation of restrictions.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \tool_inspector\local\util\restriction_explainer
 * @covers    \tool_inspector\local\check\restriction
 */
final class restriction_explainer_test extends \advanced_testcase {
    use helper;

    /**
     * Builds a random group of conditions.
     *
     * @param array $groups ids of groups
     * @param int $depth remaining depth
     * @param bool $root whether it is the outer group
     * @return \stdClass
     */
    private function random_tree(array $groups, int $depth, bool $root = true): \stdClass {
        $op = ['&', '|', '!&', '!|'][mt_rand(0, 3)];
        $children = [];
        for ($i = mt_rand(1, 3); $i > 0; $i--) {
            if ($depth > 0 && mt_rand(0, 2) === 0) {
                $children[] = $this->random_tree($groups, $depth - 1, false);
            } else if (mt_rand(0, 5) === 0) {
                // A plugin that does not exist: Moodle ignores the condition.
                $children[] = (object)['type' => 'nothing'];
            } else if (mt_rand(0, 1)) {
                $children[] = (object)['type' => 'group', 'id' => $groups[array_rand($groups)]];
            } else {
                $direction = ['>=', '<'][mt_rand(0, 1)];
                $children[] = (object)['type' => 'date', 'd' => $direction, 't' => time() + [-DAYSECS, DAYSECS][mt_rand(0, 1)]];
            }
        }
        $tree = (object)['op' => $op, 'c' => $children];
        if ($root && in_array($op, ['&', '!|'], true)) {
            $tree->showc = array_fill(0, count($children), true);
        } else if ($root) {
            $tree->show = true;
        }
        return $tree;
    }

    /**
     * The explanation gives the same answer as Moodle for many random combinations of conditions.
     */
    public function test_agrees_with_moodle(): void {
        global $DB;
        $this->make_course();
        mt_srand(20261224);
        $generator = $this->getDataGenerator();
        $groups = [];
        for ($i = 0; $i < 4; $i++) {
            $groups[] = (int)$generator->create_group(['courseid' => $this->course->id])->id;
        }
        groups_add_member($groups[0], $this->student->id);
        groups_add_member($groups[1], $this->student->id);
        $page = $generator->create_module('page', ['course' => $this->course->id]);
        $seen = [0, 0];
        for ($round = 0; $round < 80; $round++) {
            $json = json_encode($this->random_tree($groups, 2));
            $DB->set_field('course_modules', 'availability', $json, ['id' => $page->cmid]);
            rebuild_course_cache((int)$this->course->id, true);
            $subject = new subject(new viewer(), $this->student, get_course($this->course->id), (int)$page->cmid);
            $information = '';
            $expected = (new info_module($subject->cm))->is_available($information, false, (int)$this->student->id);
            $explainer = new restriction_explainer(new info_module($subject->cm), $subject);
            $this->assertSame($expected, $explainer->evaluate($json), $json);
            $seen[(int)$expected]++;
        }
        $this->assertGreaterThan(10, min($seen));
    }

    /**
     * Restrictions of the activity: group, silent, future date, ignored and damaged.
     */
    public function test_activity(): void {
        $this->make_course();
        $generator = $this->getDataGenerator();
        $group = $generator->create_group(['courseid' => $this->course->id, 'name' => 'Lab A']);
        $condition = ['type' => 'group', 'id' => (int)$group->id];
        $page = $generator->create_module('page', [
            'course' => $this->course->id,
            'availability' => json_encode(['op' => '&', 'c' => [$condition], 'showc' => [false]]),
        ]);
        $result = $this->person($page);
        $finding = $this->assert_found('restrict_cm', $result);
        $texts = implode(' ', array_column($finding->steps, 'text'));
        $this->assertStringContainsString('Lab A', $texts);
        $this->assertStringContainsString('neither the activity nor a reason', $texts);
        // The person concerned is not told what the teacher hides on purpose.
        $this->assertStringNotContainsString('Lab A', $finding->reply);
        $this->assertStringContainsString('Lab A', $finding->detail);
        $this->assertTrue($finding->canfix);

        groups_add_member($group->id, $this->student->id);
        $this->assert_found('restrict_cm_ok', $this->person($page), finding::OK);

        $tomorrow = time() + DAYSECS;
        $condition = ['type' => 'date', 'd' => '>=', 't' => $tomorrow];
        $page = $generator->create_module('page', [
            'course' => $this->course->id,
            'availability' => json_encode(['op' => '&', 'c' => [$condition], 'showc' => [true]]),
        ]);
        $this->assert_found('restrict_cm', $this->person($page));
        $this->assert_found('restrict_cm_ok', $this->person($page, $tomorrow + 10), finding::OK);

        $roleid = $generator->create_role();
        assign_capability('moodle/course:ignoreavailabilityrestrictions', CAP_ALLOW, $roleid, \context_system::instance());
        role_assign($roleid, $this->student->id, \context_course::instance($this->course->id));
        $this->assert_found('restrict_cm_ignored', $this->person($page), finding::INFO);
    }

    /**
     * Restriction of the section around the activity.
     */
    public function test_section(): void {
        global $DB;
        $this->make_course(['numsections' => 2]);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'section' => 1]);
        $json = json_encode(['op' => '&', 'c' => [['type' => 'date', 'd' => '<', 't' => time() - DAYSECS]], 'showc' => [true]]);
        $DB->set_field('course_sections', 'availability', $json, ['course' => $this->course->id, 'section' => 1]);
        rebuild_course_cache((int)$this->course->id, true);
        $this->assert_found('restrict_section', $this->person($page));
    }

    /**
     * A condition of a plugin that is switched off lets nobody through.
     */
    public function test_missing_plugin(): void {
        global $DB;
        $this->make_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $json = json_encode(['op' => '&', 'c' => [['type' => 'nothing']], 'showc' => [true]]);
        $DB->set_field('course_modules', 'availability', $json, ['id' => $page->cmid]);
        rebuild_course_cache((int)$this->course->id, true);
        $subject = new subject(new viewer(), $this->student, get_course($this->course->id), (int)$page->cmid);
        $explainer = new restriction_explainer(new info_module($subject->cm), $subject);
        // Moodle ignores a condition it does not know, so the way is open.
        $this->assertTrue($explainer->evaluate((string)$subject->cm->availability));
        $this->assertTrue($explainer->unknown);
        $this->assertTrue((bool)$subject->cm->uservisible);
        $future = ['type' => 'date', 'd' => '>=', 't' => time() + DAYSECS];
        $either = json_encode(['op' => '|', 'c' => [['type' => 'nothing'], $future], 'show' => true]);
        $DB->set_field('course_modules', 'availability', $either, ['id' => $page->cmid]);
        rebuild_course_cache((int)$this->course->id, true);
        $result = $this->person($page);
        $this->assert_found('restrict_cm', $result);
        $this->assert_found('restrict_cm_unknown', $result, finding::WARNING);
        $this->assertFalse($explainer->evaluate('not json'));
        $this->resetDebugging();
        $result = $this->content();
        $this->resetDebugging();
        $this->assertNotNull($result->get('content_conditiontype'));
    }

    /**
     * A failing grade keeps the next activity locked (MDL-75582).
     */
    public function test_failing_grade(): void {
        global $DB;
        $this->make_course(['enablecompletion' => 1]);
        $generator = $this->getDataGenerator();
        $first = $generator->create_module('page', ['course' => $this->course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $condition = ['type' => 'completion', 'cm' => (int)$first->cmid, 'e' => COMPLETION_COMPLETE];
        $second = $generator->create_module('page', [
            'course' => $this->course->id,
            'availability' => json_encode(['op' => '&', 'c' => [$condition], 'showc' => [true]]),
        ]);
        $DB->insert_record('course_modules_completion', (object)[
            'coursemoduleid' => $first->cmid,
            'userid' => $this->student->id,
            'completionstate' => COMPLETION_COMPLETE_FAIL,
            'timemodified' => time(),
        ]);
        \cache::make('core', 'completion')->purge();
        $finding = $this->assert_found('restrict_cm', $this->person($second));
        $this->assertSame('MDL-75582', $finding->bug);
    }
}

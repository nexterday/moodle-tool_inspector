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
 * Helpers for the tests of the inspector.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_inspector;

use stdClass;
use tool_inspector\local\check;
use tool_inspector\local\finding;
use tool_inspector\local\inspector;
use tool_inspector\local\result;
use tool_inspector\local\subject;
use tool_inspector\local\viewer;

/**
 * Creates courses and runs inspections.
 */
trait helper {
    /** @var stdClass The course. */
    protected stdClass $course;
    /** @var stdClass A learner in the course. */
    protected stdClass $student;

    /**
     * Creates a course with one learner. The administrator looks.
     *
     * @param array $settings settings of the course
     */
    protected function make_course(array $settings = []): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        \availability_group\condition::wipe_static_cache();
        $this->course = $this->getDataGenerator()->create_course($settings);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
    }

    /**
     * Inspects the learner.
     *
     * @param stdClass|null $module the activity
     * @param int $time moment, 0 for now
     * @param bool $deep whether the slow checks run
     * @return result
     */
    protected function person(?stdClass $module = null, int $time = 0, bool $deep = false): result {
        global $DB;
        \course_modinfo::clear_instance_cache();
        accesslib_clear_all_caches_for_unit_testing();
        $user = $DB->get_record('user', ['id' => $this->student->id], '*', MUST_EXIST);
        $subject = new subject(new viewer(), $user, get_course($this->course->id), (int)($module->cmid ?? 0), $time);
        $subject->deep = $deep;
        $result = (new inspector())->run(check::PERSON, $subject);
        $this->assertNull($result->get('checkfailed'), 'A check failed: ' . json_encode($result->get('checkfailed')));
        return $result;
    }

    /**
     * Looks for damage in the course.
     *
     * @param stdClass|null $module the activity
     * @return result
     */
    protected function content(?stdClass $module = null): result {
        \course_modinfo::clear_instance_cache();
        $subject = new subject(new viewer(), null, get_course($this->course->id), (int)($module->cmid ?? 0));
        $result = (new inspector())->run(check::CONTENT, $subject);
        $this->assertNull($result->get('checkfailed'), 'A check failed: ' . json_encode($result->get('checkfailed')));
        return $result;
    }

    /**
     * Checks that a result names a confirmed cause and agrees with Moodle.
     *
     * @param string $key name of the finding
     * @param result $result the result
     * @param string $status expected state
     * @return finding
     */
    protected function assert_found(string $key, result $result, string $status = finding::BLOCK): finding {
        $keys = implode(', ', array_map(fn(finding $f) => "{$f->status}:{$f->key}", $result->findings));
        $finding = $result->get($key);
        $this->assertNotNull($finding, "Expected {$key}, found {$keys}");
        $this->assertSame($status, $finding->status, $key);
        $this->assertSame(finding::CONFIRMED, $finding->certainty, $key);
        $this->assertNull($result->get('unexplained'), $keys);
        $this->assertNull($result->get('contradiction'), $keys);
        return $finding;
    }

    /**
     * Checks that a finding is absent.
     *
     * @param string $key name of the finding
     * @param result $result the result
     */
    protected function assert_not_found(string $key, result $result): void {
        $this->assertNull($result->get($key), "Did not expect {$key}");
    }
}

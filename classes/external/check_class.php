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

declare(strict_types=1);

namespace tool_inspector\external;

use context_course;
use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use tool_inspector\local\class_inspector;
use tool_inspector\local\viewer;

/**
 * Checks the next group of people of a course for one activity.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class check_class extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module'),
            'after' => new external_value(PARAM_INT, 'Last user id of the group before', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Checks the next group.
     *
     * @param int $cmid course module
     * @param int $after last user id of the group before
     * @return array
     */
    public static function execute(int $cmid, int $after = 0): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'after' => $after]);
        // The course always comes from the activity itself.
        $courseid = $DB->get_field('course_modules', 'course', ['id' => $params['cmid']], MUST_EXIST);
        $course = get_course($courseid);
        $viewer = new viewer();
        if ($viewer->site) {
            self::validate_context(context_system::instance());
        } else {
            $context = context_course::instance((int)$course->id);
            self::validate_context($context);
            require_capability(viewer::INSPECT, $context);
            require_capability('moodle/course:viewparticipants', $context);
        }
        $cm = get_fast_modinfo($course)->cms[$params['cmid']] ?? null;
        if ($cm && !$viewer->may_open($cm)) {
            throw new \required_capability_exception($cm->context, 'moodle/course:viewhiddenactivities', 'nopermissions', '');
        }
        \core\session\manager::write_close();
        $rows = (new class_inspector($viewer, $course, $params['cmid']))->run($params['after']);
        return [
            'rows' => $rows,
            'next' => count($rows) < class_inspector::CHUNK ? 0 : (int)end($rows)['userid'],
        ];
    }

    /**
     * Results.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'rows' => new external_multiple_structure(new external_single_structure([
                'userid' => new external_value(PARAM_INT, 'Person'),
                'name' => new external_value(PARAM_RAW, 'Name as plain text'),
                'open' => new external_value(PARAM_BOOL, 'Whether the person can open the activity'),
                'usable' => new external_value(PARAM_BOOL, 'Whether the person can also use it'),
                'key' => new external_value(PARAM_ALPHANUMEXT, 'Name of the cause'),
                'cause' => new external_value(PARAM_RAW, 'Cause as plain text'),
            ])),
            'next' => new external_value(PARAM_INT, 'Value for the next call, 0 at the end'),
        ]);
    }
}

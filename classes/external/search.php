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
use tool_inspector\local\finder;
use tool_inspector\local\viewer;

/**
 * Search for the pickers.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class search extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'kind' => new external_value(PARAM_ALPHA, 'person, course, activity or capability'),
            'query' => new external_value(PARAM_RAW_TRIMMED, 'Text or pasted address'),
            'courseid' => new external_value(PARAM_INT, 'Course to search in, 0 for the whole site', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Searches.
     *
     * @param string $kind person, course, activity or capability
     * @param string $query text or pasted address
     * @param int $courseid course to search in, 0 for the whole site
     * @return array[]
     */
    public static function execute(string $kind, string $query, int $courseid = 0): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'kind' => $kind,
            'query' => $query,
            'courseid' => $courseid,
        ]);
        $viewer = new viewer();
        $course = $params['courseid'] ? get_course($params['courseid']) : null;
        if ($course && !$viewer->site) {
            $context = context_course::instance((int)$course->id);
            self::validate_context($context);
            require_capability(viewer::INSPECT, $context);
        } else {
            self::validate_context(context_system::instance());
            // Without a course only the own courses can be searched.
            if ($params['kind'] !== 'course') {
                require_capability(viewer::SITE, context_system::instance());
            }
        }
        $query = \core_text::substr($params['query'], 0, 500);
        $finder = new finder($viewer);
        if (!$course && !$finder->has_course()) {
            // An empty list would look like a fault to somebody who may inspect nothing.
            throw new \required_capability_exception(context_system::instance(), viewer::INSPECT, 'nopermissions', '');
        }
        $results = match ($params['kind']) {
            'person' => $finder->people($query, $course),
            'course' => $finder->courses($query),
            'activity' => $finder->activities($query, $course),
            'capability' => $finder->capabilities($query),
            default => throw new \invalid_parameter_exception('Unknown kind'),
        };
        return array_map(fn(array $r) => ['id' => (string)$r['id']] + $r, $results);
    }

    /**
     * Results.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(PARAM_RAW, 'Id or name'),
            'name' => new external_value(PARAM_RAW, 'Name as plain text'),
            'detail' => new external_value(PARAM_RAW, 'Second line as plain text'),
        ]));
    }
}

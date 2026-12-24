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
 * Web services used by the pages of the plugin.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'tool_inspector_search' => [
        'classname' => 'tool_inspector\external\search',
        'description' => 'Searches people, courses, activities and permissions for the pickers.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tool/inspector:inspect',
    ],
    'tool_inspector_check_class' => [
        'classname' => 'tool_inspector\external\check_class',
        'description' => 'Checks the next group of people of a course for one activity.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'tool/inspector:inspect',
    ],
];

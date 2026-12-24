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
 * Links to the inspector in courses and profiles.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_inspector\local\viewer;

/**
 * Adds a link to the menu of the course.
 *
 * @param navigation_node $navigation menu of the course
 * @param stdClass $course the course
 * @param context $context context of the course
 */
function tool_inspector_extend_navigation_course(navigation_node $navigation, stdClass $course, context $context): void {
    if ((int)$course->id === (int)SITEID || !has_capability(viewer::INSPECT, $context)) {
        return;
    }
    $navigation->add(
        get_string('pluginname', 'tool_inspector'),
        new moodle_url('/admin/tool/inspector/index.php', ['course' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'tool_inspector',
        new pix_icon('i/search', '')
    );
}

/**
 * Adds a link to the profile of a person.
 *
 * @param \core_user\output\myprofile\tree $tree the profile
 * @param stdClass $user the person
 * @param bool $iscurrentuser whether it is the own profile
 * @param stdClass|null $course course in which the profile is open
 */
function tool_inspector_myprofile_navigation(
    \core_user\output\myprofile\tree $tree,
    stdClass $user,
    bool $iscurrentuser,
    ?stdClass $course
): void {
    $viewer = new viewer();
    $params = ['user' => $user->id];
    if ($course && (int)$course->id !== (int)SITEID) {
        if (!$viewer->may_inspect($course, (int)$user->id)) {
            return;
        }
        $params['course'] = $course->id;
    } else if (!$viewer->site) {
        return;
    }
    $tree->add_node(new \core_user\output\myprofile\node(
        'reports',
        'tool_inspector',
        get_string('profilelink', 'tool_inspector'),
        null,
        new moodle_url('/admin/tool/inspector/index.php', $params)
    ));
}

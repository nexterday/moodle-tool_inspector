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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

/**
 * Pages of the inspector for browser tests.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_tool_inspector extends behat_base {
    /**
     * Address of a page that needs no further data.
     *
     * @param string $page one person, site, web services or messages
     * @return moodle_url
     */
    protected function resolve_page_url(string $page): moodle_url {
        $files = ['one person' => 'index', 'site' => 'site', 'web services' => 'webservice', 'messages' => 'messages'];
        return new moodle_url('/admin/tool/inspector/' . $files[strtolower($page)] . '.php');
    }

    /**
     * Address of a page for a course or an activity.
     *
     * @param string $type one person, whole class, health, permissions
     * @param string $identifier short name of the course or ID number of the activity
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        global $DB;
        $files = ['one person' => 'index', 'whole class' => 'classcheck', 'health' => 'health', 'permissions' => 'permission'];
        $courseid = $DB->get_field('course', 'id', ['shortname' => $identifier]);
        $params = $courseid ? ['course' => $courseid]
            : ['cm' => $DB->get_field('course_modules', 'id', ['idnumber' => $identifier], MUST_EXIST)];
        return new moodle_url('/admin/tool/inspector/' . $files[strtolower($type)] . '.php', $params);
    }
}

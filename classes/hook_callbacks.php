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

namespace tool_inspector;

use core\hook\output\before_http_headers;
use moodle_url;
use navigation_node;

/**
 * Adds the inspector to the menu of an activity.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * Adds a link to the menu of an activity. Admin tools have no callback of their own for it.
     *
     * @param before_http_headers $hook called before the page is written
     */
    public static function extend_activity_menu(before_http_headers $hook): void {
        global $PAGE;
        // The property has to be read first: the page has no magic isset().
        $cm = $PAGE->cm;
        if (!$cm || $PAGE->context->contextlevel !== CONTEXT_MODULE) {
            return;
        }
        if (!has_capability(local\viewer::INSPECT, $PAGE->context->get_course_context())) {
            return;
        }
        $menu = $PAGE->settingsnav->find('modulesettings', navigation_node::TYPE_SETTING);
        if ($menu) {
            $menu->add(
                get_string('pluginname', 'tool_inspector'),
                new moodle_url('/admin/tool/inspector/index.php', ['cm' => $cm->id]),
                navigation_node::TYPE_SETTING,
                null,
                'tool_inspector'
            );
        }
    }
}

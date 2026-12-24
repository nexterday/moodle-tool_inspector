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

namespace tool_inspector\output;

use context_module;
use tool_inspector\local\finder;
use tool_inspector\local\request;

/**
 * Frame of all pages: menu, pickers and messages.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page {
    /** @var string[] Pages for a course. */
    private const COURSEPAGES = ['index', 'classcheck', 'health', 'permission'];
    /** @var string[] Pages for the site. */
    private const SITEPAGES = ['site', 'webservice', 'messages'];

    /**
     * Data for the menu.
     *
     * @param request $request the request
     * @return array
     */
    public static function menu(request $request): array {
        $pages = array_merge(self::COURSEPAGES, $request->viewer->site ? self::SITEPAGES : []);
        $tabs = [];
        foreach ($pages as $page) {
            $tabs[] = [
                'name' => get_string('page_' . $page, 'tool_inspector'),
                'url' => $request->url($page)->out(false),
                'active' => $page === $request->page,
            ];
        }
        return ['tabs' => $tabs, 'intro' => get_string('intro_' . $request->page, 'tool_inspector')];
    }

    /**
     * Data for the pickers.
     *
     * @param request $request the request
     * @param string[] $fields any of: start, person, course, activity
     * @param array $extra further data for the template
     * @return array
     */
    public static function picker(request $request, array $fields, array $extra = []): array {
        $data = [
            'action' => (new \moodle_url("/admin/tool/inspector/{$request->page}.php"))->out(false),
            'courseid' => $request->course ? (int)$request->course->id : 0,
            'notice' => $request->notice,
        ];
        foreach ($fields as $field) {
            $data['has' . $field] = true;
        }
        if ($request->user) {
            $data['person'] = ['id' => (int)$request->user->id, 'name' => fullname($request->user)];
        }
        if ($request->course) {
            $context = \context_course::instance((int)$request->course->id);
            $data['course'] = [
                'id' => (int)$request->course->id,
                'name' => format_string($request->course->fullname, true, ['context' => $context, 'escape' => false]),
            ];
            $data['canactivity'] = true;
        }
        if ($request->cmid) {
            $cm = get_fast_modinfo($request->course)->cms[$request->cmid] ?? null;
            $data['activity'] = ['id' => $request->cmid, 'name' => $cm ? format_string($cm->name, true, [
                'context' => context_module::instance($request->cmid),
                'escape' => false,
            ]) : get_string('unknownactivity', 'tool_inspector', $request->cmid)];
        }
        return $data + $extra + ['limit' => finder::LIMIT];
    }
}

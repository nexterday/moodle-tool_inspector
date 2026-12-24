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
 * Checks a whole class for one activity.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use tool_inspector\local\class_inspector;
use tool_inspector\local\request;
use tool_inspector\output\page;

require_login(null, false);

$request = new request('classcheck');
$request->user = null;
$count = 0;
if ($request->cmid) {
    require_capability('moodle/course:viewparticipants', $request->viewer->site ? context_system::instance() : $request->context);
    $count = (new class_inspector($request->viewer, $request->course, $request->cmid))->count();
    $request->log();
    $PAGE->requires->js_call_amd('tool_inspector/classcheck', 'init');
}

$PAGE->requires->js_call_amd('tool_inspector/picker', 'init');
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('tool_inspector/menu', page::menu($request));
echo $OUTPUT->render_from_template('tool_inspector/picker', page::picker(
    $request,
    ['course', 'activity'],
    ['button' => get_string('choose', 'tool_inspector')]
));
if ($request->cmid) {
    echo $OUTPUT->render_from_template('tool_inspector/classcheck', [
        'cmid' => $request->cmid,
        'count' => $count,
        'any' => $count > 0,
        'personurl' => (new moodle_url('/admin/tool/inspector/index.php', ['cm' => $request->cmid]))->out(false),
    ]);
} else {
    echo $OUTPUT->render_from_template('tool_inspector/start', ['text' => get_string('start_classcheck', 'tool_inspector')]);
}
echo $OUTPUT->footer();

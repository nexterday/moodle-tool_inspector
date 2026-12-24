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
 * What is broken in a course or activity?
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use tool_inspector\local\check;
use tool_inspector\local\inspector;
use tool_inspector\local\request;
use tool_inspector\local\subject;
use tool_inspector\output\page;
use tool_inspector\output\report;

require_login(null, false);

$request = new request('health');
$request->user = null;
$result = null;
if ($request->course) {
    if (!$request->viewer->site) {
        // Names of hidden activities and files are part of the result.
        require_capability('moodle/course:manageactivities', $request->context);
    }
    $subject = new subject($request->viewer, null, $request->course, $request->cmid);
    $result = (new inspector())->run(check::CONTENT, $subject);
    $request->log();
}

$PAGE->requires->js_call_amd('tool_inspector/picker', 'init');
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('tool_inspector/menu', page::menu($request));
echo $OUTPUT->render_from_template('tool_inspector/picker', page::picker(
    $request,
    ['course', 'activity'],
    ['button' => get_string('inspect', 'tool_inspector')]
));
echo $result ? $OUTPUT->render_from_template('tool_inspector/health', report::health($result))
    : $OUTPUT->render_from_template('tool_inspector/start', ['text' => get_string('start_health', 'tool_inspector')]);
echo $OUTPUT->footer();

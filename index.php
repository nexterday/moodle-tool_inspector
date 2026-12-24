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
 * Why can somebody (not) see or use something?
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

$request = new request('index');
$when = optional_param('when', '', PARAM_RAW_TRIMMED);
$history = optional_param('history', 0, PARAM_BOOL);

// The field of the browser has no time zone. It is read in the time zone of the person looking.
$time = 0;
if (preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/', $when, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
    $time = make_timestamp((int)$m[1], (int)$m[2], (int)$m[3], (int)$m[4], (int)$m[5]);
}

$ready = $request->user !== null;
$result = null;
if ($ready) {
    $subject = new subject($request->viewer, $request->user, $request->course, $request->cmid, $time);
    $subject->deep = (bool)$history;
    $result = (new inspector())->run(check::PERSON, $subject);
    $request->log();
}

$PAGE->requires->js_call_amd('tool_inspector/picker', 'init');
$PAGE->requires->js_call_amd('core/copy_to_clipboard');
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('tool_inspector/menu', page::menu($request));
echo $OUTPUT->render_from_template('tool_inspector/picker', page::picker(
    $request,
    ['start', 'person', 'course', 'activity', 'when'],
    ['when' => $time ? $when : '', 'button' => get_string('inspect', 'tool_inspector')]
));
if ($result) {
    $data = report::person($subject, $result);
    $data['historyurl'] = $request->course && !$history
        ? $request->url('index', ['history' => 1] + ($time ? ['when' => $when] : []))->out(false) : '';
    echo $OUTPUT->render_from_template('tool_inspector/person', $data);
} else {
    echo $OUTPUT->render_from_template('tool_inspector/start', ['text' => get_string('start_index', 'tool_inspector')]);
}
echo $OUTPUT->footer();

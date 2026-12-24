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
 * Why does a call to a web service fail?
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use tool_inspector\local\request;
use tool_inspector\local\webservice_inspector;
use tool_inspector\output\page;
use tool_inspector\output\report;

require_login(null, false);

$request = new request('webservice', true);
$serviceid = optional_param('service', 0, PARAM_INT);
$function = optional_param('function', '', PARAM_ALPHANUMEXT);
$services = [];
foreach ($DB->get_records('external_services', null, 'name, id', 'id, name') as $record) {
    $services[] = ['id' => (int)$record->id, 'name' => $record->name, 'selected' => (int)$record->id === $serviceid];
}

$data = null;
if ($request->user && $serviceid) {
    $service = $DB->get_record('external_services', ['id' => $serviceid], '*', MUST_EXIST);
    $inspection = webservice_inspector::inspect($service, $request->user, $function);
    $passes = $inspection->passes();
    $data = [
        'verdict' => [
            'colour' => $passes ? 'success' : 'danger',
            'icon' => $passes ? 'fa-circle-check' : 'fa-circle-xmark',
            'title' => get_string($passes ? 'webservice_yes' : 'webservice_no', 'tool_inspector'),
            'text' => get_string('webservice_note', 'tool_inspector'),
        ],
        'steps' => report::steps($inspection->steps),
        'name' => $function,
    ];
    $request->log();
}

$PAGE->requires->js_call_amd('tool_inspector/picker', 'init');
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('tool_inspector/menu', page::menu($request));
echo $OUTPUT->render_from_template('tool_inspector/picker', page::picker($request, ['person', 'service'], [
    'services' => $services,
    'function' => $function,
    'button' => get_string('inspect', 'tool_inspector'),
]));
echo $data ? $OUTPUT->render_from_template('tool_inspector/permission', $data)
    : $OUTPUT->render_from_template('tool_inspector/start', ['text' => get_string('start_webservice', 'tool_inspector')]);
echo $OUTPUT->footer();

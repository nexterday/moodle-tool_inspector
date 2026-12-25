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
 * Why does somebody have a permission or not?
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use tool_inspector\local\request;
use tool_inspector\local\util\permission_explainer;
use tool_inspector\output\page;
use tool_inspector\output\report;

require_login(null, false);

$request = new request('permission');
$capability = optional_param('capability', '', PARAM_CAPABILITY);
$context = $request->cmid ? context_module::instance($request->cmid) : $request->context;
if (!$request->viewer->site && $request->course) {
    require_capability('moodle/role:review', $context);
}

$data = null;
$info = $capability !== '' ? get_capability_info($capability) : null;
if ($request->user && $info) {
    $explained = permission_explainer::explain($capability, $context, (int)$request->user->id);
    $matches = $explained->allowed === has_capability($capability, $context, $request->user);
    $a = (object)[
        'person' => fullname($request->user),
        'capability' => get_capability_string($capability),
        'context' => $context->get_context_name(false, false, false),
    ];
    $colour = $explained->allowed ? 'success' : 'danger';
    $data = [
        'verdict' => [
            'colour' => $matches ? $colour : 'warning',
            'icon' => $matches ? ($explained->allowed ? 'fa-circle-check' : 'fa-circle-xmark') : 'fa-circle-question',
            'title' => get_string($explained->allowed ? 'permission_yes' : 'permission_no', 'tool_inspector', $a),
            'text' => get_string($matches ? 'p_reason_' . $explained->reason : 'permission_mismatch', 'tool_inspector'),
        ],
        'steps' => report::steps($explained->steps),
        'name' => $capability,
        'changeurl' => has_capability('moodle/role:override', $context) ? (new moodle_url(
            '/admin/roles/permissions.php',
            ['contextid' => $context->id, 'capability' => $capability]
        ))->out(false) : '',
    ];
    $request->log();
}

$PAGE->requires->js_call_amd('tool_inspector/picker', 'init');
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('tool_inspector/menu', page::menu($request));
echo $OUTPUT->render_from_template('tool_inspector/picker', page::picker(
    $request,
    ['person', 'course', 'activity', 'capability'],
    [
        'capability' => $info ? ['id' => $capability, 'name' => get_capability_string($capability)] : null,
        'button' => get_string('inspect', 'tool_inspector'),
    ]
));
echo $data ? $OUTPUT->render_from_template('tool_inspector/permission', $data)
    : $OUTPUT->render_from_template('tool_inspector/start', ['text' => get_string('start_permission', 'tool_inspector')]);
echo $OUTPUT->footer();

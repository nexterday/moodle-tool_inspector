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
 * Where does a message come from?
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use tool_inspector\local\message_finder;
use tool_inspector\local\request;
use tool_inspector\output\page;

require_login(null, false);

$request = new request('messages', true);
$text = core_text::substr(optional_param('text', '', PARAM_RAW_TRIMMED), 0, 500);
$results = $text !== '' ? message_finder::find($text) : [];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('tool_inspector/menu', page::menu($request));
echo $OUTPUT->render_from_template('tool_inspector/messages', [
    'action' => (new moodle_url('/admin/tool/inspector/messages.php'))->out(false),
    'text' => $text,
    'searched' => $text !== '',
    'results' => $results,
    'found' => (bool)$results,
]);
echo $OUTPUT->footer();

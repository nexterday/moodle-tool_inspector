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
 * What is wrong with the site?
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

$request = new request('site', true);
$request->user = null;
$request->course = null;
$request->cmid = 0;
$deep = optional_param('deep', 0, PARAM_BOOL);
if ($deep) {
    // The deep search is expensive. A link on another page must not be able to start it.
    require_sesskey();
    core_php_time_limit::raise(300);
}
$subject = new subject($request->viewer);
$subject->deep = (bool)$deep;
$data = report::health((new inspector())->run(check::SITE, $subject));
$data['deepurl'] = $deep ? '' : (new moodle_url('/admin/tool/inspector/site.php'))->out(false);
$data['sesskey'] = sesskey();
$request->log();

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('tool_inspector/menu', page::menu($request));
echo $OUTPUT->render_from_template('tool_inspector/health', $data);
echo $OUTPUT->footer();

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

namespace tool_inspector\local\util;

use core\task\manager;
use stdClass;

/**
 * Tells whether a scheduled task runs as it should.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class task_health {
    /**
     * State of a scheduled task.
     *
     * @param string $classname class of the task
     * @return stdClass|null ok, text and name; null if the task does not exist
     */
    public static function describe(string $classname): ?stdClass {
        $task = manager::get_scheduled_task($classname);
        if (!$task) {
            return null;
        }
        $last = (int)$task->get_last_run_time();
        $a = (object)['name' => $task->get_name(), 'date' => userdate($last, get_string('strftimedatetimeshort', 'langconfig'))];
        $key = match (true) {
            (bool)$task->get_disabled() => 'task_disabled',
            $task->get_fail_delay() > 0 => 'task_failing',
            !$last => 'task_never',
            default => 'task_ran',
        };
        return (object)['ok' => $key === 'task_ran', 'text' => get_string($key, 'tool_inspector', $a), 'name' => $a->name];
    }

    /**
     * Time of the last run of cron, 0 if it never ran.
     *
     * @return int
     */
    public static function last_cron(): int {
        return (int)get_config('tool_task', 'lastcronstart');
    }
}

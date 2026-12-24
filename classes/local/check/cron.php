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

namespace tool_inspector\local\check;

use tool_inspector\local\check;
use tool_inspector\local\check_base;
use tool_inspector\local\finding;
use tool_inspector\local\subject;
use tool_inspector\local\util\task_health;

/**
 * Checks whether background work runs. Without it nearly everything arrives late or never.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class cron extends check_base {
    /** @var string Scope of the check. */
    protected const SCOPE = check::SITE;
    /** @var string Topic of the findings. */
    protected const TOPIC = finding::SITE;

    /** @var string[] Tasks people notice at once when they stop. */
    private const TASKS = [
        '\core\task\completion_regular_task',
        '\core\task\completion_daily_task',
        '\core\task\context_cleanup_task',
        '\core\task\send_new_user_passwords_task',
        '\mod_forum\task\cron_task',
        '\mod_quiz\task\update_overdue_attempts',
        '\mod_assign\task\cron_task',
        '\enrol_cohort\task\enrol_cohort_sync',
        '\enrol_meta\task\enrol_meta_sync',
        '\enrol_database\task\sync_enrolments',
        '\enrol_ldap\task\sync_enrolments',
    ];

    #[\Override]
    public function run(subject $subject): array {
        global $DB;
        $url = '/admin/tool/task/scheduledtasks.php';
        $label = get_string('fix_tasks', 'tool_inspector');
        $findings = [];
        $last = task_health::last_cron();
        if (!$last) {
            $findings[] = $this->warning('cron_never')->fix($url, $label);
        } else if ($last < time() - HOURSECS) {
            $findings[] = $this->warning('cron_late', $this->date($last))->evidence('lastcronstart', $last)->fix($url, $label);
        }
        $tasks = [];
        foreach (self::TASKS as $class) {
            $component = explode('\\', $class)[1];
            if (str_starts_with($component, 'enrol_') && !enrol_is_enabled(substr($component, 6))) {
                continue;
            }
            $task = task_health::describe($class);
            if ($task && !$task->ok) {
                $tasks[$class] = $task->text;
            }
        }
        if ($tasks) {
            $finding = $this->warning('cron_task', count($tasks))->fix($url, $label);
            foreach ($tasks as $class => $text) {
                $finding->step(false, $text)->evidence('task', $class);
            }
            $findings[] = $finding;
        }
        $failing = $DB->count_records_select('task_adhoc', 'faildelay > 0');
        if ($failing) {
            $findings[] = $this->warning('cron_adhocfailing', $failing)->fix('/admin/tool/task/adhoctasks.php', $label);
        }
        $waiting = $DB->count_records_select('task_adhoc', 'nextruntime < ? AND faildelay = 0', [time() - DAYSECS]);
        if ($waiting) {
            $findings[] = $this->warning('cron_adhocwaiting', $waiting)->fix('/admin/tool/task/adhoctasks.php', $label);
        }
        return $findings ?: [$this->ok('cron_ok', $this->date($last))];
    }
}

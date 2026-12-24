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

namespace tool_inspector\local;

use core\di;
use core\hook\manager;
use tool_inspector\hook\collect_checks;

/**
 * All checks: those of this plugin and those other plugins add through the hook.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class registry {
    /** @var string[] Checks of this plugin, in the order in which they are shown. */
    public const CORE = [
        'account', 'enrolment', 'visibility', 'restriction', 'dates', 'quiz', 'assignment', 'forum',
        'grade', 'completion', 'message', 'blocks', 'history',
        'structure', 'files', 'quiz_questions', 'question_bank', 'gradebook', 'course_cache',
        'cron', 'settings', 'caches', 'site_data',
    ];

    /**
     * Returns the checks.
     *
     * @return check[]
     */
    public static function get_checks(): array {
        $checks = [];
        foreach (self::CORE as $name) {
            $class = '\\tool_inspector\\local\\check\\' . $name;
            $checks[] = new $class();
        }
        $hook = new collect_checks();
        di::get(manager::class)->dispatch($hook);
        return array_merge($checks, $hook->get_checks());
    }
}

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

use context_course;
use tool_inspector\local\check;
use tool_inspector\local\check_base;
use tool_inspector\local\finding;
use tool_inspector\local\subject;

/**
 * Shows what changed for the person lately. Runs only on request, because logs can be very large.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class history extends check_base {
    /** @var int Days to look back. */
    public const DAYS = 90;
    /** @var int Largest number of entries. */
    private const LIMIT = 20;

    /** @var string[] Events about access. */
    private const EVENTS = [
        '\core\event\user_enrolment_created',
        '\core\event\user_enrolment_updated',
        '\core\event\user_enrolment_deleted',
        '\core\event\role_assigned',
        '\core\event\role_unassigned',
        '\core\event\group_member_added',
        '\core\event\group_member_removed',
    ];

    #[\Override]
    public function applies(string $scope, subject $subject): bool {
        return $scope === check::PERSON && $subject->course !== null && $subject->deep;
    }

    #[\Override]
    public function run(subject $subject): array {
        global $DB;
        $context = context_course::instance((int)$subject->course->id);
        if (!$subject->viewer->can('report/log:view', $context)) {
            return [$this->info('history_protected')];
        }
        $readers = get_log_manager()->get_readers('\core\log\sql_reader');
        $reader = reset($readers);
        if (!$reader) {
            return [$this->info('history_nolog')];
        }
        [$insql, $params] = $DB->get_in_or_equal(self::EVENTS, SQL_PARAMS_NAMED);
        $select = "courseid = :courseid AND relateduserid = :userid AND timecreated > :since AND eventname $insql";
        $params += [
            'courseid' => $subject->course->id,
            'userid' => $subject->user->id,
            'since' => time() - self::DAYS * DAYSECS,
        ];
        $events = $reader->get_events_select($select, $params, 'timecreated DESC', 0, self::LIMIT);
        if (!$events) {
            return [$this->info('history_none', self::DAYS)];
        }
        $finding = $this->info('history_some', self::DAYS);
        foreach ($events as $event) {
            $finding->step(null, $this->date($event->timecreated) . ': ' . $event::get_name());
        }
        return [$finding];
    }
}

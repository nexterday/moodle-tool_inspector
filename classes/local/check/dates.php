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

/**
 * Opening and closing dates of activities that can be opened but not used.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class dates extends check_base {
    /** @var string Topic of the findings. */
    protected const TOPIC = finding::USE;
    /** @var bool Part of the quick check for classes. */
    protected const COREACCESS = true;

    /** @var string[][] Fields with the start and the end, by module. */
    private const FIELDS = [
        'choice' => ['timeopen', 'timeclose'],
        'data' => ['timeavailablefrom', 'timeavailableto'],
        'feedback' => ['timeopen', 'timeclose'],
        'lesson' => ['available', 'deadline'],
        'scorm' => ['timeopen', 'timeclose'],
        'workshop' => ['submissionstart', 'submissionend'],
    ];

    /** @var string[] Permission with which the dates do not count, by module. */
    private const FREE = [
        'data' => 'mod/data:manageentries',
        'lesson' => 'mod/lesson:manage',
        'scorm' => 'mod/scorm:viewreport',
        'workshop' => 'mod/workshop:ignoredeadlines',
    ];

    #[\Override]
    public function applies(string $scope, subject $subject): bool {
        return $scope === check::PERSON && $subject->cm !== null && isset(self::FIELDS[$subject->cm->modname]);
    }

    #[\Override]
    public function run(subject $subject): array {
        global $CFG, $DB;
        [$from, $to] = self::FIELDS[$subject->cm->modname];
        $record = $DB->get_record($subject->cm->modname, ['id' => $subject->cm->instance], '*', MUST_EXIST);
        if ($subject->cm->modname === 'lesson') {
            require_once($CFG->dirroot . '/mod/lesson/locallib.php');
            $lesson = new \lesson($record, $subject->cm, $subject->course);
            $lesson->update_effective_access($subject->user->id);
            $record = $lesson->properties();
        }
        $phase = $subject->cm->modname === 'workshop' ? $this->phase($record) : null;
        if ($phase) {
            return [$phase];
        }
        $free = self::FREE[$subject->cm->modname] ?? null;
        if ($free && has_capability($free, \context_module::instance((int)$subject->cm->id), $subject->user)) {
            return [$this->ok('dates_free')->evidence('capability', $free)];
        }
        if (!empty($record->latesubmissions)) {
            // Late work is accepted, so the end does not count.
            $record->$to = 0;
        }
        $findings = [];
        if ($record->$from && $record->$from > $subject->time) {
            $findings[] = $this->block('dates_early', $this->date($record->$from))->evidence($from, $record->$from);
        }
        if ($record->$to && $record->$to < $subject->time) {
            $findings[] = $this->block('dates_late', $this->date($record->$to))->evidence($to, $record->$to);
        }
        foreach ($findings as $finding) {
            $this->fix_activity($finding, $subject);
        }
        return $findings ?: [$this->ok('dates_ok')];
    }

    /**
     * Work can be submitted to a workshop only in one phase, or in two if late work is accepted.
     *
     * @param \stdClass $workshop the workshop
     * @return finding|null null if the dates decide
     */
    private function phase(\stdClass $workshop): ?finding {
        $names = [10 => 'phasesetup', 30 => 'phaseassessment', 40 => 'phaseevaluation', 50 => 'phaseclosed'];
        $phase = (int)$workshop->phase;
        if (($phase === 30 && $workshop->latesubmissions) || !isset($names[$phase])) {
            return null;
        }
        return $this->info('dates_phase', get_string($names[$phase], 'workshop'))->evidence('workshop.phase', $phase);
    }
}

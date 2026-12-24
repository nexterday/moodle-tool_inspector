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
 * Checks the gradebook of a course.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class gradebook extends check_base {
    /** @var string Scope of the check. */
    protected const SCOPE = check::CONTENT;
    /** @var string Topic of the findings. */
    protected const TOPIC = finding::CONTENT;

    #[\Override]
    public function applies(string $scope, subject $subject): bool {
        return $scope === check::CONTENT && $subject->course !== null && !$subject->cmid;
    }

    #[\Override]
    public function run(subject $subject): array {
        global $DB;
        $courseid = (int)$subject->course->id;
        $findings = [];
        $pending = $DB->count_records_select('grade_items', 'courseid = ? AND needsupdate <> 0', [$courseid]);
        if ($pending) {
            $findings[] = $this->warning('gradebook_pending', $pending)->evidence('grade_items.needsupdate', $pending);
        }
        $freeze = get_config('core', 'gradebook_calculations_freeze_' . $courseid);
        if ($freeze) {
            $findings[] = $this->warning('gradebook_frozen')->evidence('gradebook_calculations_freeze_' . $courseid, $freeze);
        }
        $sql = "SELECT gi.iteminstance, COUNT(gi.id) AS amount
                  FROM {grade_items} gi
                 WHERE gi.courseid = ? AND gi.itemtype = 'category'
              GROUP BY gi.iteminstance
                HAVING COUNT(gi.id) > 1";
        $doubles = $DB->get_records_sql($sql, [$courseid]);
        if ($doubles) {
            $findings[] = $this->warning('gradebook_double', count($doubles))->bug('MDL-86278')
                ->evidence('grade_items.iteminstance', implode(', ', array_keys($doubles)));
        }
        $findings = array_merge($findings, $this->lost_items($courseid));
        foreach ($findings as $finding) {
            $this->fix_course($finding, $subject, '/grade/edit/tree/index.php', 'fix_gradebook', 'moodle/grade:manage');
        }
        return $findings ?: [$this->ok('gradebook_ok')];
    }

    /**
     * Grade items of activities that no longer exist.
     *
     * @param int $courseid the course
     * @return finding[]
     */
    private function lost_items(int $courseid): array {
        global $DB;
        $sql = "SELECT gi.id, gi.itemname
                  FROM {grade_items} gi
             LEFT JOIN {modules} m ON m.name = gi.itemmodule
             LEFT JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = gi.iteminstance AND cm.course = gi.courseid
                 WHERE gi.courseid = ? AND gi.itemtype = 'mod' AND cm.id IS NULL
              ORDER BY gi.id";
        $lost = $DB->get_records_sql($sql, [$courseid], 0, 20);
        if (!$lost) {
            return [];
        }
        $names = array_map(fn($item) => $this->name($item->itemname), $lost);
        $finding = $this->warning('gradebook_lost', implode(', ', $names));
        return [$finding->evidence('grade_items.id', implode(', ', array_keys($lost)))];
    }
}

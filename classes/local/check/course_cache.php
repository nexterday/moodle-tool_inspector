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
 * Compares what Moodle keeps in its cache about a course with the database.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_cache extends check_base {
    /** @var string Scope of the check. */
    protected const SCOPE = check::CONTENT;
    /** @var string Topic of the findings. */
    protected const TOPIC = finding::CONTENT;

    #[\Override]
    public function applies(string $scope, subject $subject): bool {
        return $scope === check::CONTENT && $subject->course !== null;
    }

    #[\Override]
    public function run(subject $subject): array {
        global $DB;
        $modinfo = get_fast_modinfo($subject->course);
        $sql = "SELECT cm.id, cm.visible, cm.section, cm.availability
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module
                 WHERE cm.course = ? AND m.visible = 1";
        $stored = $DB->get_records_sql($sql, [$subject->course->id]);
        $listed = [];
        foreach ($DB->get_fieldset_select('course_sections', 'sequence', 'course = ?', [$subject->course->id]) as $sequence) {
            foreach (array_filter(explode(',', (string)$sequence)) as $id) {
                $listed[(int)$id] = true;
            }
        }
        $different = [];
        foreach ($stored as $id => $record) {
            $cm = $modinfo->cms[$id] ?? null;
            if (!$cm) {
                // Activities missing in the order of the sections are reported by another check.
                if (isset($listed[$id])) {
                    $different[] = $id;
                }
            } else if (
                (int)$cm->visible !== (int)$record->visible || (string)$cm->availability !== (string)$record->availability
                || (isset($listed[$id]) && (int)$cm->section !== (int)$record->section)
            ) {
                $different[] = $id;
            }
        }
        $different = array_merge($different, array_keys(array_diff_key($modinfo->cms, $stored)));
        if (!$different) {
            return [$this->ok('cache_course_ok')];
        }
        $finding = $this->warning('cache_course_stale', count($different))->bug('MDL-77851');
        return [$finding->evidence('course_modules.id', implode(', ', array_slice($different, 0, 20)))
            ->evidence('course.cacherev', $subject->course->cacherev)
            ->fix('/admin/purgecaches.php', get_string('fix_purge', 'tool_inspector'))];
    }
}

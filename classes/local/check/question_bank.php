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
 * Checks the question banks of a course.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class question_bank extends check_base {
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
        $course = context_course::instance((int)$subject->course->id);
        $params = ['path' => $DB->sql_like_escape($course->path) . '/%', 'courseid' => $course->id];
        $inside = "(ctx.id = :courseid OR " . $DB->sql_like('ctx.path', ':path') . ")";
        $findings = [];

        $sql = "SELECT COUNT(qc.id)
                  FROM {question_categories} qc
                  JOIN {context} ctx ON ctx.id = qc.contextid
             LEFT JOIN {question_categories} parent ON parent.id = qc.parent
                 WHERE $inside AND qc.parent <> 0 AND (parent.id IS NULL OR parent.contextid <> qc.contextid)";
        $count = $DB->count_records_sql($sql, $params);
        if ($count) {
            $findings[] = $this->warning('bank_parent', $count)
                ->step(null, get_string('script_categories', 'tool_inspector'));
        }

        $sql = "SELECT COUNT(qbe.id)
                  FROM {question_bank_entries} qbe
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                  JOIN {context} ctx ON ctx.id = qc.contextid
                 WHERE $inside
                       AND NOT EXISTS (SELECT 1 FROM {question_versions} qv
                                         JOIN {question} q ON q.id = qv.questionid
                                        WHERE qv.questionbankentryid = qbe.id)";
        $count = $DB->count_records_sql($sql, $params);
        if ($count) {
            $findings[] = $this->warning('bank_noversion', $count);
        }

        $sql = "SELECT q.qtype, COUNT(q.id) AS amount
                  FROM {question} q
                  JOIN {question_versions} qv ON qv.questionid = q.id
                  JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                  JOIN {context} ctx ON ctx.id = qc.contextid
                 WHERE $inside
              GROUP BY q.qtype";
        $total = 0;
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $total += $row->amount;
            if (!\core_component::get_plugin_directory('qtype', $row->qtype)) {
                $findings[] = $this->warning('bank_type', ['type' => $row->qtype, 'count' => $row->amount]);
            }
        }
        $findings = array_merge($findings, $this->migration($course));
        return $findings ?: [$this->ok('bank_ok', $total)];
    }

    /**
     * Questions left in the course itself. Since Moodle 5.0 they belong into a question bank activity.
     *
     * @param context_course $course the course
     * @return finding[]
     */
    private function migration(context_course $course): array {
        global $CFG, $DB;
        if ((int)$CFG->branch < 500) {
            return [];
        }
        $sql = "SELECT COUNT(qbe.id)
                  FROM {question_bank_entries} qbe
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                 WHERE qc.contextid = ?";
        $count = $DB->count_records_sql($sql, [$course->id]);
        if (!$count) {
            return [];
        }
        return [$this->warning('bank_migration', $count)->bug('MDL-86259')
            ->fix('/admin/tool/task/adhoctasks.php', get_string('fix_tasks', 'tool_inspector'))];
    }
}

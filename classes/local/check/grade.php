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
use context_module;
use grade_grade;
use grade_item;
use moodle_url;
use stdClass;
use tool_inspector\local\check;
use tool_inspector\local\check_base;
use tool_inspector\local\finding;
use tool_inspector\local\subject;

/**
 * Checks why a grade does not show or does not change. Never shows a grade itself.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grade extends check_base {
    /** @var string Topic of the findings. */
    protected const TOPIC = finding::GRADE;

    #[\Override]
    public function applies(string $scope, subject $subject): bool {
        return $scope === check::PERSON && $subject->course !== null && (!$subject->cmid || $subject->cm);
    }

    #[\Override]
    public function run(subject $subject): array {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $context = context_course::instance((int)$subject->course->id);
        $viewer = $subject->viewer;
        if (!$viewer->can('moodle/grade:viewall', $context) || !$viewer->can('moodle/grade:viewhidden', $context)) {
            return [$this->info('grade_protected')];
        }
        if ($this->is_anonymous($subject)) {
            return [$this->info('grade_blind')];
        }
        $findings = $this->report($subject, $context);
        $where = ['courseid' => $subject->course->id];
        $where += $subject->cm
            ? ['itemtype' => 'mod', 'itemmodule' => $subject->cm->modname, 'iteminstance' => $subject->cm->instance]
            : ['itemtype' => 'course'];
        $items = grade_item::fetch_all($where) ?: [];
        if (!$items) {
            if ($subject->cm && plugin_supports('mod', $subject->cm->modname, FEATURE_GRADE_HAS_GRADE, false)) {
                $findings[] = $this->fix_activity($this->info('grade_noitem'), $subject);
            }
            return $findings;
        }
        foreach ($items as $item) {
            if ((int)$item->gradetype === GRADE_TYPE_NONE) {
                $findings[] = $this->fix_activity($this->info('grade_noitem'), $subject);
                continue;
            }
            $findings = array_merge($findings, $this->item($subject, $item), $this->value($subject, $item));
        }
        return array_filter($findings, fn(finding $f) => $f->status === finding::BLOCK)
            ? $findings : array_merge([$this->ok('grade_ok')], $findings);
    }

    /**
     * Settings of the course that hide all grades.
     *
     * @param subject $subject person, course and activity
     * @param context_course $context the course
     * @return finding[]
     */
    private function report(subject $subject, context_course $context): array {
        $findings = [];
        if (!$subject->course->showgrades) {
            $finding = $this->block('grade_courseoff')->evidence('course.showgrades', 0);
            $findings[] = $this->fix_course($finding, $subject, '/course/edit.php', 'fix_course', 'moodle/course:update');
        }
        $user = $subject->user;
        if (!has_capability('gradereport/user:view', $context, $user) || !has_capability('moodle/grade:view', $context, $user)) {
            $findings[] = $this->block('grade_noview')->evidence('capability', 'gradereport/user:view, moodle/grade:view')->fix(
                new moodle_url('/admin/roles/permissions.php', ['contextid' => $context->id]),
                get_string('fix_permissions', 'tool_inspector'),
                'moodle/role:override',
                $context
            );
        }
        return $findings;
    }

    /**
     * State of the grade item.
     *
     * @param subject $subject person, course and activity
     * @param grade_item $item the grade item
     * @return finding[]
     */
    private function item(subject $subject, grade_item $item): array {
        global $CFG;
        $findings = [];
        $hidden = (int)$item->get_hidden();
        $active = $hidden === 1 || $hidden > $subject->time;
        if ($active && $subject->is_module('quiz') && $this->review_hides_marks((int)$subject->cm->instance, $hidden)) {
            $finding = $this->block('grade_quizreview')->evidence('grade_items.hidden', $hidden);
            $findings[] = $this->fix_activity($finding, $subject);
        } else if ($hidden === 1) {
            $findings[] = $this->fix_grades($this->block('grade_itemhidden')->evidence('grade_items.hidden', 1), $subject);
        } else if ($hidden > $subject->time) {
            $finding = $this->block('grade_itemuntil', $this->date($hidden))->evidence('grade_items.hidden', $hidden);
            $findings[] = $this->fix_grades($finding, $subject);
        }
        if ($item->needsupdate) {
            $findings[] = $this->fix_grades($this->warning('grade_pending')->evidence('grade_items.needsupdate', 1), $subject);
        }
        if ($item->is_course_item()) {
            $show = grade_get_setting(
                (int)$subject->course->id,
                'report_user_showtotalsifcontainhidden',
                $CFG->grade_report_user_showtotalsifcontainhidden ?? 0
            );
            if (!$show && $this->hides_total($subject, $item)) {
                $finding = $this->block('grade_totalhidden')->evidence('report_user_showtotalsifcontainhidden', 0);
                $findings[] = $this->fix_course(
                    $finding,
                    $subject,
                    '/grade/edit/settings/index.php',
                    'fix_gradesettings',
                    'moodle/grade:manage'
                );
            }
        }
        return $findings;
    }

    /**
     * Whether a hidden grade contributes to the course total of the person. Moodle's own rule decides.
     *
     * @param subject $subject person and course
     * @param grade_item $total the course total
     * @return bool
     */
    private function hides_total(subject $subject, grade_item $total): bool {
        $items = grade_item::fetch_all(['courseid' => $subject->course->id]) ?: [];
        $grades = [];
        foreach ($items as $id => $item) {
            $where = ['itemid' => $id, 'userid' => $subject->user->id];
            $grades[$id] = grade_grade::fetch($where) ?: new grade_grade($where, false);
            $grades[$id]->grade_item = $item;
        }
        $affected = grade_grade::get_hiding_affected($grades, $items);
        return array_key_exists((int)$total->id, $affected['altered']);
    }

    /**
     * Whether the review options are the reason why the grade item of a quiz is hidden.
     *
     * @param int $quizid the quiz
     * @param int $hidden 1 or a date until which the grade item is hidden
     * @return bool
     */
    private function review_hides_marks(int $quizid, int $hidden): bool {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $quiz = $DB->get_record('quiz', ['id' => $quizid], 'reviewmarks, timeclose', MUST_EXIST);
        if ($quiz->reviewmarks & \mod_quiz\question\display_options::LATER_WHILE_OPEN) {
            // Moodle keeps the grade visible then. Somebody has hidden it by hand, or the quiz itself is hidden.
            return false;
        }
        $later = $quiz->reviewmarks & \mod_quiz\question\display_options::AFTER_CLOSE;
        return $hidden === ($later && $quiz->timeclose ? (int)$quiz->timeclose : 1);
    }

    /**
     * State of the grade of the person.
     *
     * @param subject $subject person, course and activity
     * @param grade_item $item the grade item
     * @return finding[]
     */
    private function value(subject $subject, grade_item $item): array {
        $grade = grade_grade::fetch(['itemid' => $item->id, 'userid' => $subject->user->id]);
        if (!$grade || $grade->finalgrade === null) {
            return $this->without_value($subject);
        }
        $findings = [];
        $hidden = (int)$grade->hidden;
        if ($hidden === 1 || $hidden > $subject->time) {
            $finding = $hidden === 1 ? $this->block('grade_hidden') : $this->block('grade_hiddenuntil', $this->date($hidden));
            $findings[] = $this->fix_grades($finding->evidence('grade_grades.hidden', $hidden), $subject);
        }
        if ($grade->is_overridden()) {
            $finding = $this->info('grade_overridden', $this->date($grade->overridden));
            $findings[] = $this->fix_grades($finding->evidence('grade_grades.overridden', $grade->overridden), $subject);
        }
        if ($grade->is_locked()) {
            $finding = $this->info('grade_locked')->evidence('grade_grades.locked', $grade->locked);
            $findings[] = $this->fix_grades($finding, $subject);
        }
        if ($grade->is_excluded()) {
            $findings[] = $this->fix_grades($this->info('grade_excluded'), $subject);
        }
        return $findings;
    }

    /**
     * Why there is no grade yet.
     *
     * @param subject $subject person, course and activity
     * @return finding[]
     */
    private function without_value(subject $subject): array {
        global $DB;
        $userid = $subject->user->id;
        if ($subject->is_module('quiz')) {
            $where = ['quiz' => $subject->cm->instance, 'userid' => $userid];
            $states = $DB->get_records('quiz_attempts', $where, 'attempt', 'id, state, preview, sumgrades');
            return [$this->quiz_reason($states)];
        }
        if ($subject->is_module('assign')) {
            $assign = $DB->get_record('assign', ['id' => $subject->cm->instance], 'id, markingworkflow', MUST_EXIST);
            $flags = $DB->get_record('assign_user_flags', ['assignment' => $assign->id, 'userid' => $userid], 'workflowstate');
            $graded = $DB->record_exists_select(
                'assign_grades',
                'assignment = ? AND userid = ? AND grade >= 0',
                [$assign->id, $userid]
            );
            if ($assign->markingworkflow && $graded && (!$flags || $flags->workflowstate !== 'released')) {
                $finding = $this->block('grade_workflow')
                    ->evidence('assign_user_flags.workflowstate', $flags ? $flags->workflowstate : null);
                return [$finding->fix(
                    new moodle_url('/mod/assign/view.php', ['id' => $subject->cm->id, 'action' => 'grading']),
                    get_string('fix_grading', 'tool_inspector'),
                    'mod/assign:grade',
                    context_module::instance((int)$subject->cm->id)
                )];
            }
        }
        return [$this->block('grade_none')];
    }

    /**
     * Why a quiz gave no grade.
     *
     * @param stdClass[] $attempts attempts of the person
     * @return finding
     */
    private function quiz_reason(array $attempts): finding {
        $attempts = array_filter($attempts, fn(stdClass $a) => $a->state !== 'notstarted');
        $real = array_filter($attempts, fn(stdClass $a) => !$a->preview);
        if (!$attempts) {
            return $this->block('grade_noattempt');
        }
        if (!$real) {
            return $this->block('grade_previews')->evidence('quiz_attempts.preview', 1);
        }
        $finished = array_filter($real, fn(stdClass $a) => $a->state === 'finished');
        if (!$finished && array_filter($real, fn(stdClass $a) => $a->state === 'submitted')) {
            return $this->block('grade_submitted')->evidence('quiz_attempts.state', 'submitted');
        }
        if (!$finished) {
            return $this->block('grade_unfinished')->evidence('quiz_attempts.state', end($real)->state);
        }
        $marked = array_filter($finished, fn(stdClass $a) => $a->sumgrades !== null);
        return $this->block($marked ? 'grade_notsent' : 'grade_manual')->evidence('quiz_attempts.sumgrades', null);
    }

    /**
     * Adds a link to the grader report.
     *
     * @param finding $finding the finding
     * @param subject $subject person, course and activity
     * @return finding
     */
    private function fix_grades(finding $finding, subject $subject): finding {
        return $this->fix_course($finding, $subject, '/grade/edit/tree/index.php', 'fix_gradebook', 'moodle/grade:manage');
    }
}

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

use completion_info;
use context_course;
use core_completion\cm_completion_details;
use tool_inspector\local\check;
use tool_inspector\local\check_base;
use tool_inspector\local\finding;
use tool_inspector\local\subject;
use tool_inspector\local\util\task_health;

/**
 * Checks why an activity or a course is not marked as complete.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class completion extends check_base {
    /** @var string Topic of the findings. */
    protected const TOPIC = finding::COMPLETION;

    #[\Override]
    public function applies(string $scope, subject $subject): bool {
        return $scope === check::PERSON && $subject->course !== null && (!$subject->cmid || $subject->cm);
    }

    #[\Override]
    public function run(subject $subject): array {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        if (empty($CFG->enablecompletion)) {
            return [$this->info('completion_siteoff')->evidence('enablecompletion', 0)
                ->fix('/admin/settings.php?section=optionalsubsystems', get_string('fix_features', 'tool_inspector'))];
        }
        if (!$subject->course->enablecompletion) {
            $finding = $this->info('completion_courseoff')->evidence('course.enablecompletion', 0);
            return [$this->fix_course($finding, $subject, '/course/edit.php', 'fix_course', 'moodle/course:update')];
        }
        $context = context_course::instance((int)$subject->course->id);
        if (!$subject->viewer->can('report/progress:view', $context)) {
            return [$this->info('completion_protected')];
        }
        $info = new completion_info($subject->course);
        if (!$info->is_tracked_user($subject->user->id)) {
            return [$this->info('completion_untracked')->evidence('capability', 'moodle/course:isincompletionreports')];
        }
        return $subject->cm ? $this->activity($subject) : $this->course($subject, $info);
    }

    /**
     * Completion of one activity.
     *
     * @param subject $subject person, course and activity
     * @return finding[]
     */
    private function activity(subject $subject): array {
        $details = cm_completion_details::get_instance($subject->cm, (int)$subject->user->id);
        if (!$details->has_completion()) {
            return [$this->fix_activity($this->info('completion_off')->evidence('course_modules.completion', 0), $subject)];
        }
        $state = $details->get_overall_completion();
        $key = match (true) {
            $details->is_overall_complete() => 'completion_done',
            $state === COMPLETION_COMPLETE_FAIL => 'completion_failed',
            $details->is_manual() => 'completion_manual',
            default => 'completion_open',
        };
        $finding = $key === 'completion_done' ? $this->ok($key) : $this->block($key);
        $finding->evidence('completionstate', $state);
        foreach ($details->get_details() as $rule => $detail) {
            // The rule "receive a grade" is fulfilled by a failing grade as well.
            $done = in_array((int)$detail->status, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true)
                || ($rule === 'completionusegrade' && (int)$detail->status === COMPLETION_COMPLETE_FAIL);
            $finding->step($done, $this->name(strip_tags($detail->description)))->evidence((string)$rule, $detail->status);
        }
        if ($details->overridden_by()) {
            $finding->step(null, get_string('t_overridden', 'tool_inspector'));
        }
        if ($key === 'completion_open' && $this->is_pass_or_attempts_bug($subject)) {
            $finding->bug('MDL-79631');
        }
        return [$this->fix_activity($finding, $subject)];
    }

    /**
     * Whether a quiz asks for "passing grade or all attempts", for which a bug is known.
     *
     * @param subject $subject person, course and activity
     * @return bool
     */
    private function is_pass_or_attempts_bug(subject $subject): bool {
        global $DB;
        if (!$subject->is_module('quiz')) {
            return false;
        }
        $quiz = $DB->get_record('quiz', ['id' => $subject->cm->instance], 'attempts, completionattemptsexhausted');
        $where = ['quiz' => $subject->cm->instance, 'userid' => $subject->user->id, 'preview' => 0, 'state' => 'finished'];
        return $quiz && $quiz->completionattemptsexhausted && $quiz->attempts
            && $DB->count_records('quiz_attempts', $where) >= $quiz->attempts;
    }

    /**
     * Completion of the whole course.
     *
     * @param subject $subject person, course and activity
     * @param completion_info $info completion of the course
     * @return finding[]
     */
    private function course(subject $subject, completion_info $info): array {
        if (!$info->has_criteria()) {
            $finding = $this->info('completion_nocriteria');
            return [$this->fix_course($finding, $subject, '/course/completion.php', 'fix_completion', 'moodle/course:update')];
        }
        if ($info->is_course_complete($subject->user->id)) {
            return [$this->ok('completion_coursedone')];
        }
        $open = 0;
        $steps = [];
        foreach ($info->get_completions($subject->user->id) as $completion) {
            $done = $completion->is_complete();
            $open += $done ? 0 : 1;
            $title = $completion->get_criteria()->get_title_detailed();
            $steps[] = ['ok' => $done, 'text' => $this->name(strip_tags((string)$title)), 'level' => 0];
        }
        $finding = $this->block($open ? 'completion_courseopen' : 'completion_coursewaiting');
        $finding->steps = array_slice($steps, 0, 50);
        $task = $open ? null : task_health::describe('\core\task\completion_regular_task');
        if ($task) {
            $finding->step($task->ok, $task->text);
        }
        return [$this->fix_course($finding, $subject, '/course/completion.php', 'fix_completion', 'moodle/course:update')];
    }
}

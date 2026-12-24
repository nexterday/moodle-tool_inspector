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

use assign;
use context_course;
use context_module;
use stdClass;
use tool_inspector\local\check;
use tool_inspector\local\check_base;
use tool_inspector\local\finding;
use tool_inspector\local\subject;
use tool_inspector\local\util\permission_explainer;

/**
 * Checks why nothing can be submitted to an assignment.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class assignment extends check_base {
    /** @var string Topic of the findings. */
    protected const TOPIC = finding::USE;
    /** @var bool Part of the quick check for classes. */
    protected const COREACCESS = true;

    /** @var string Date of the submission. */
    private string $submitted = '';

    #[\Override]
    public function applies(string $scope, subject $subject): bool {
        return $scope === check::PERSON && $subject->is_module('assign');
    }

    #[\Override]
    public function run(subject $subject): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $context = context_module::instance((int)$subject->cm->id);
        $assign = new assign($context, $subject->cm, $subject->course);
        $userid = (int)$subject->user->id;
        $findings = $this->permission($subject, $context);
        $findings = array_merge($findings, $this->is_anonymous($subject)
            ? $this->without_names($subject, $assign->get_instance($userid))
            : $this->with_names($subject, $assign));
        if (!$assign->is_any_submission_plugin_enabled()) {
            $findings[] = $this->info('assign_offline');
        }
        foreach ($findings as $finding) {
            if (!$finding->fixurl) {
                $this->fix_activity($finding, $subject);
            }
        }
        $closed = array_filter(
            $findings,
            fn(finding $f) => $f->status === finding::BLOCK || in_array($f->key, ['assign_final', 'assign_blind'], true)
        );
        if (!$closed) {
            array_unshift($findings, $this->ok('assign_ok'));
        }
        return $findings;
    }

    /**
     * Everything that is known about the person.
     *
     * @param subject $subject person, course and activity
     * @param assign $assign the assignment
     * @return finding[]
     */
    private function with_names(subject $subject, assign $assign): array {
        $userid = (int)$subject->user->id;
        $flags = $assign->get_user_flags($userid, false) ?: null;
        $findings = array_merge(
            $this->dates($subject, $assign->get_instance($userid), $flags),
            $this->submission($assign, $userid, $flags)
        );
        $explained = array_filter(
            $findings,
            fn(finding $f) => $f->status === finding::BLOCK || $f->key === 'assign_final'
        );
        if (!$explained && $subject->is_now() && !$assign->submissions_open($userid, true)) {
            // The only reason that is left in Moodle: the grade is locked in the gradebook.
            $context = context_course::instance((int)$subject->course->id);
            $sees = $subject->viewer->can('moodle/grade:viewall', $context);
            $findings[] = $this->block($sees ? 'assign_gradelocked' : 'assign_closed');
            $explained = true;
        }
        foreach ($findings as $finding) {
            if ($explained && $finding->key === 'assign_submitted') {
                $finding->text = get_string('f_assign_submittedclosed', 'tool_inspector', $this->submitted);
            }
        }
        return $findings;
    }

    /**
     * Marked without names: a time or an extension would tell a teacher whose work it is.
     *
     * @param subject $subject person, course and activity
     * @param stdClass $instance settings of the assignment
     * @return finding[]
     */
    private function without_names(subject $subject, stdClass $instance): array {
        $findings = [];
        if ($instance->allowsubmissionsfromdate > $subject->time) {
            $findings[] = $this->block('dates_early', $this->date($instance->allowsubmissionsfromdate));
        }
        if ($instance->cutoffdate && $instance->cutoffdate < $subject->time) {
            $finding = $this->block('assign_blindclosed', $this->date($instance->cutoffdate));
            $finding->certainty = finding::LIKELY;
            $findings[] = $finding;
        }
        $findings[] = $this->info('assign_blind');
        return $findings;
    }

    /**
     * Permission to submit.
     *
     * @param subject $subject person, course and activity
     * @param context_module $context the assignment
     * @return finding[]
     */
    private function permission(subject $subject, context_module $context): array {
        if (has_capability('mod/assign:submit', $context, $subject->user)) {
            return [];
        }
        $finding = $this->block('assign_nosubmit')->evidence('capability', 'mod/assign:submit');
        if (has_capability('moodle/role:review', $context)) {
            $finding->steps = permission_explainer::explain('mod/assign:submit', $context, (int)$subject->user->id)->steps;
        }
        return [$finding];
    }

    /**
     * Dates that count for the person: override first, then extension.
     *
     * @param subject $subject person, course and activity
     * @param stdClass $instance settings that count for the person
     * @param stdClass|null $flags extension and lock
     * @return finding[]
     */
    private function dates(subject $subject, stdClass $instance, ?stdClass $flags): array {
        $findings = [];
        if ($instance->allowsubmissionsfromdate > $subject->time) {
            $findings[] = $this->block('dates_early', $this->date($instance->allowsubmissionsfromdate))
                ->evidence('assign.allowsubmissionsfromdate', $instance->allowsubmissionsfromdate);
        }
        $extension = (int)($flags->extensionduedate ?? 0);
        $end = $instance->cutoffdate ? max((int)$instance->cutoffdate, $extension) : 0;
        if ($end && $end < $subject->time) {
            $findings[] = $this->block('dates_late', $this->date($end))->evidence('assign.cutoffdate', $instance->cutoffdate)
                ->evidence('assign_user_flags.extensionduedate', $extension);
        }
        if ($extension) {
            $findings[] = $this->info('assign_extension', $this->date($extension));
        }
        return $findings;
    }

    /**
     * State of the submission.
     *
     * @param assign $assign the assignment
     * @param int $userid the person
     * @param stdClass|null $flags extension and lock
     * @return finding[]
     */
    private function submission(assign $assign, int $userid, ?stdClass $flags): array {
        $instance = $assign->get_instance($userid);
        $findings = [];
        if ($flags && $flags->locked) {
            $findings[] = $this->block('assign_locked')->evidence('assign_user_flags.locked', 1);
        }
        if ($instance->teamsubmission) {
            $group = $assign->get_submission_group($userid);
            if (!$group && $instance->preventsubmissionnotingroup) {
                $findings[] = $this->block('assign_nogroup');
            }
            $submission = $assign->get_group_submission($userid, $group ? (int)$group->id : 0, false);
        } else {
            $submission = $assign->get_user_submission($userid, false);
        }
        if ($submission && $submission->status === ASSIGN_SUBMISSION_STATUS_SUBMITTED) {
            $key = $instance->submissiondrafts ? 'assign_final' : 'assign_submitted';
            $this->submitted = $this->date($submission->timemodified);
            $findings[] = $this->info($key, $this->submitted);
        }
        return $findings;
    }
}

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

use context_module;
use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use moodle_url;
use stdClass;
use tool_inspector\local\check;
use tool_inspector\local\check_base;
use tool_inspector\local\finding;
use tool_inspector\local\subject;
use tool_inspector\local\util\permission_explainer;

/**
 * Checks why a quiz that opens cannot be attempted.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class quiz extends check_base {
    /** @var string Topic of the findings. */
    protected const TOPIC = finding::USE;
    /** @var bool Part of the quick check for classes. */
    protected const COREACCESS = true;

    /** @var string[] Access rules of Moodle this check covers itself or that never refuse an attempt. */
    private const KNOWNRULES = ['delaybetweenattempts', 'ipaddress', 'numattempts', 'offlineattempts', 'openclosedate',
        'password', 'seb', 'securewindow', 'timelimit'];

    #[\Override]
    public function applies(string $scope, subject $subject): bool {
        return $scope === check::PERSON && $subject->is_module('quiz');
    }

    #[\Override]
    public function run(subject $subject): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $settings = quiz_settings::create((int)$subject->cm->instance, (int)$subject->user->id);
        $quiz = $settings->get_quiz();
        $context = context_module::instance((int)$subject->cm->id);
        $attempts = $this->find_attempts($subject, (int)$quiz->id);
        $findings = array_merge(
            $this->permission($subject, $context),
            $this->dates($subject, $quiz, $attempts),
            $this->attempts($subject, $settings, $attempts)
        );
        if (!$settings->has_questions()) {
            $findings[] = $this->block('quiz_empty')->fix(
                new moodle_url('/mod/quiz/edit.php', ['cmid' => $subject->cm->id]),
                get_string('fix_quiz', 'tool_inspector'),
                'mod/quiz:manage',
                $context
            );
        }
        if (!array_filter($findings, fn(finding $f) => $f->status === finding::BLOCK)) {
            array_unshift($findings, $this->ok('quiz_ok'));
        }
        return array_merge($findings, $this->rules($subject, $settings, $quiz));
    }

    /**
     * Permission to attempt, and the preview permission that turns attempts into previews.
     *
     * @param subject $subject person, course and activity
     * @param context_module $context the quiz
     * @return finding[]
     */
    private function permission(subject $subject, context_module $context): array {
        $user = $subject->user;
        $review = has_capability('moodle/role:review', $context);
        $preview = has_capability('mod/quiz:preview', $context, $user);
        if ($preview && !is_siteadmin($user)) {
            $finding = $this->info('quiz_preview')->evidence('capability', 'mod/quiz:preview');
            $capability = 'mod/quiz:preview';
        } else if (!$preview && !has_capability('mod/quiz:attempt', $context, $user)) {
            $finding = $this->block('quiz_noattempt')->evidence('capability', 'mod/quiz:attempt');
            $capability = 'mod/quiz:attempt';
        } else {
            return [];
        }
        if ($review) {
            $finding->steps = permission_explainer::explain($capability, $context, (int)$user->id)->steps;
        }
        return [$finding->fix(
            new moodle_url('/admin/roles/permissions.php', ['contextid' => $context->id, 'capability' => $capability]),
            get_string('fix_permissions', 'tool_inspector'),
            'moodle/role:override',
            $context
        )];
    }

    /**
     * Opening and closing time, with overrides already applied.
     *
     * @param subject $subject person, course and activity
     * @param stdClass $quiz settings that count for the person
     * @param stdClass[] $attempts attempts of the person
     * @return finding[]
     */
    private function dates(subject $subject, stdClass $quiz, array $attempts): array {
        global $DB;
        $findings = [];
        // Dates do not stop somebody who only makes previews.
        $previews = has_capability('mod/quiz:preview', context_module::instance((int)$subject->cm->id), $subject->user);
        if (!$previews && $quiz->timeopen && $quiz->timeopen > $subject->time) {
            $findings[] = $this->block('dates_early', $this->date($quiz->timeopen))->evidence('quiz.timeopen', $quiz->timeopen);
        }
        if (!$previews && $quiz->timeclose && $this->end($quiz, $attempts) < $subject->time) {
            $findings[] = $this->block('dates_late', $this->date($quiz->timeclose))->evidence('quiz.timeclose', $quiz->timeclose);
        }
        foreach ($findings as $finding) {
            $this->fix_activity($finding, $subject);
        }
        $groups = array_merge([0], groups_get_user_groups((int)$subject->course->id, (int)$subject->user->id, true)[0] ?? []);
        [$insql, $params] = $DB->get_in_or_equal($groups);
        $params = array_merge([$quiz->id, $subject->user->id], $params);
        if ($DB->record_exists_select('quiz_overrides', "quiz = ? AND (userid = ? OR groupid $insql)", $params)) {
            $findings[] = $this->info('quiz_override')->fix(
                new moodle_url('/mod/quiz/overrides.php', ['cmid' => $subject->cm->id]),
                get_string('fix_overrides', 'tool_inspector'),
                'mod/quiz:manageoverrides',
                context_module::instance((int)$subject->cm->id)
            );
        }
        return $findings;
    }

    /**
     * Attempts of the person. Attempts that Moodle has only prepared do not count, because starting uses them.
     *
     * @param subject $subject person, course and activity
     * @param int $quizid the quiz
     * @return stdClass[]
     */
    private function find_attempts(subject $subject, int $quizid): array {
        global $DB;
        return $DB->get_records_select(
            'quiz_attempts',
            "quiz = ? AND userid = ? AND preview = 0 AND state <> 'notstarted'",
            [$quizid, $subject->user->id],
            'attempt',
            'id, attempt, state, timestart, timefinish, timecheckstate, preview'
        );
    }

    /**
     * Whether the last attempt can still be open.
     *
     * @param stdClass[] $attempts attempts of the person
     * @return bool
     */
    private function has_open(array $attempts): bool {
        return $attempts && in_array(end($attempts)->state, [quiz_attempt::IN_PROGRESS, quiz_attempt::OVERDUE], true);
    }

    /**
     * Last moment. Who has begun may have extra time to hand in.
     *
     * @param stdClass $quiz settings that count for the person
     * @param stdClass[] $attempts attempts of the person
     * @return int
     */
    private function end(stdClass $quiz, array $attempts): int {
        $extra = $quiz->overduehandling === 'graceperiod' && $this->has_open($attempts) ? (int)$quiz->graceperiod : 0;
        return (int)$quiz->timeclose + $extra;
    }

    /**
     * Attempts that were used, are open, or have to wait.
     *
     * @param subject $subject person, course and activity
     * @param quiz_settings $settings the quiz
     * @param stdClass[] $attempts attempts of the person
     * @return finding[]
     */
    private function attempts(subject $subject, quiz_settings $settings, array $attempts): array {
        $quiz = $settings->get_quiz();
        $last = $attempts ? end($attempts) : null;
        if ($this->has_open($attempts)) {
            $over = $quiz->timeclose && $this->end($quiz, $attempts) < $subject->time;
            return [$this->info($over ? 'quiz_openlate' : 'quiz_open', $this->date($last->timestart))
                ->evidence('quiz_attempts.state', $last->state)];
        }
        if ($quiz->attempts && count($attempts) >= $quiz->attempts) {
            $finding = $this->block('quiz_used', ['used' => count($attempts), 'allowed' => (int)$quiz->attempts]);
            return [$this->fix_activity($finding->evidence('quiz.attempts', $quiz->attempts), $subject)];
        }
        if ($last && class_exists('\quizaccess_delaybetweenattempts')) {
            $rule = \quizaccess_delaybetweenattempts::make($settings, $subject->time, false);
            $reason = $rule ? $rule->prevent_new_attempt(count($attempts), $last) : false;
            if ($reason) {
                $finding = $this->block('quiz_delay', $this->name(strip_tags((string)$reason)));
                return [$this->fix_activity($finding, $subject)];
            }
        }
        return [];
    }

    /**
     * Rules that depend on the place, the browser or a password, and rules of other plugins.
     *
     * @param subject $subject person, course and activity
     * @param quiz_settings $settings the quiz
     * @param stdClass $quiz settings that count for the person
     * @return finding[]
     */
    private function rules(subject $subject, quiz_settings $settings, stdClass $quiz): array {
        global $DB;
        $findings = [];
        if ((string)$quiz->password !== '') {
            $findings[] = $this->fix_activity($this->info('quiz_password'), $subject);
        }
        if ((string)$quiz->subnet !== '') {
            $findings[] = $this->fix_activity($this->info('quiz_subnet')->evidence('quiz.subnet', $quiz->subnet), $subject);
        }
        if ($DB->record_exists_select('quizaccess_seb_quizsettings', 'quizid = ? AND requiresafeexambrowser <> 0', [$quiz->id])) {
            $findings[] = $this->fix_activity($this->info('quiz_seb'), $subject);
        }
        $manager = $settings->get_access_manager($subject->time);
        foreach ($manager->get_active_rule_names() as $class) {
            $name = preg_replace('/^\\\\?quizaccess_/', '', $class);
            if (!in_array($name, self::KNOWNRULES, true)) {
                $findings[] = $this->hint('quiz_otherrule', $name)->evidence('quizaccess', $name);
            }
        }
        return $findings;
    }
}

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

use context;
use context_module;
use moodle_url;
use stdClass;
use tool_inspector\local\check;
use tool_inspector\local\check_base;
use tool_inspector\local\finding;
use tool_inspector\local\subject;
use tool_inspector\local\util\html_files;

/**
 * Checks the questions of a quiz before learners find the problem.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class quiz_questions extends check_base {
    /** @var string Scope of the check. */
    protected const SCOPE = check::CONTENT;
    /** @var string Topic of the findings. */
    protected const TOPIC = finding::CONTENT;

    #[\Override]
    public function applies(string $scope, subject $subject): bool {
        return $scope === check::CONTENT && $subject->course !== null
            && ($subject->is_module('quiz') || !$subject->cmid);
    }

    #[\Override]
    public function run(subject $subject): array {
        global $CFG;
        require_once($CFG->libdir . '/questionlib.php');
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $findings = [];
        foreach (get_fast_modinfo($subject->course)->get_instances_of('quiz') as $cm) {
            if (!$subject->cmid || (int)$cm->id === $subject->cmid) {
                foreach ($this->quiz($cm) as $finding) {
                    $finding->text = $this->name($cm->name, $cm->context) . ': ' . $finding->text;
                    $findings[] = $finding->fix(
                        new moodle_url('/mod/quiz/edit.php', ['cmid' => $cm->id]),
                        get_string('fix_quiz', 'tool_inspector'),
                        'mod/quiz:manage',
                        $cm->context
                    );
                }
            }
        }
        return $findings ?: [$this->ok('quizcheck_ok')];
    }

    /**
     * Checks one quiz.
     *
     * @param \cm_info $cm the quiz
     * @return finding[]
     */
    private function quiz(\cm_info $cm): array {
        global $DB;
        $context = context_module::instance((int)$cm->id);
        $slots = \mod_quiz\question\bank\qbank_helper::get_question_structure((int)$cm->instance, $context);
        if (!$slots) {
            return [$this->warning('quizcheck_empty')];
        }
        $findings = [];
        $random = [];
        $entries = [];
        foreach ($slots as $slot) {
            if ($slot->filtercondition) {
                $random[] = $slot;
                continue;
            }
            $findings = array_merge($findings, $this->slot($slot));
            if ($slot->questionbankentryid) {
                $entries[] = (int)$slot->questionbankentryid;
            }
        }
        $findings = array_merge($findings, $this->random($random, $entries), $this->shared($context, $entries));
        $sum = (float)$DB->get_field('quiz', 'sumgrades', ['id' => $cm->instance]);
        if ($sum <= 0) {
            $findings[] = $this->warning('quizcheck_nomarks')->evidence('quiz.sumgrades', $sum);
        }
        return $findings;
    }

    /**
     * Checks one fixed question.
     *
     * @param stdClass $slot the question in the quiz
     * @return finding[]
     */
    private function slot(stdClass $slot): array {
        global $DB;
        if ($slot->qtype === 'missingtype') {
            // The placeholder no longer names the missing type.
            $id = (int)$slot->questionid;
            $original = $id ? (string)$DB->get_field('question', 'qtype', ['id' => $id]) : '';
            $key = $original ? 'quizcheck_type' : 'quizcheck_missing';
            return [$this->warning($key, ['slot' => $slot->slot, 'type' => $original])->evidence('quiz_slots.id', $slot->slotid)];
        }
        $findings = [];
        $a = ['slot' => $slot->slot, 'name' => $this->name($slot->name)];
        if ($slot->status === 'draft') {
            $findings[] = $this->warning('quizcheck_draft', $a)->evidence('question_versions.status', $slot->status);
        }
        $bank = $slot->contextid ? context::instance_by_id((int)$slot->contextid, IGNORE_MISSING) : false;
        if (!$bank) {
            $findings[] = $this->warning('quizcheck_context', $a)->evidence('question_categories.contextid', $slot->contextid)
                ->step(null, get_string('script_categories', 'tool_inspector'));
            return $findings;
        }
        foreach ($this->images($slot, (int)$slot->contextid) as $problem => $file) {
            $findings[] = $this->warning('quizcheck_image_' . $problem, $a + ['file' => $file])
                ->evidence('question.id', $slot->questionid);
        }
        $latest = $DB->get_field('question_versions', 'MAX(version)', ['questionbankentryid' => $slot->questionbankentryid]);
        if ($slot->requestedversion !== null && (int)$slot->requestedversion < (int)$latest) {
            $findings[] = $this->info('quizcheck_oldversion', $a + ['used' => $slot->requestedversion, 'latest' => $latest]);
        }
        return $findings;
    }

    /**
     * Problems with images in the question, its answers and its feedback.
     *
     * @param stdClass $slot the question in the quiz
     * @param int $contextid context of the question bank
     * @return string[]
     */
    private function images(stdClass $slot, int $contextid): array {
        global $DB;
        $id = (int)$slot->questionid;
        $problems = html_files::problems((string)$slot->questiontext, $contextid, 'question', 'questiontext', $id);
        $problems += html_files::problems((string)$slot->generalfeedback, $contextid, 'question', 'generalfeedback', $id);
        foreach ($DB->get_records('question_answers', ['question' => $id], 'id', 'id, answer, feedback') as $answer) {
            $problems += html_files::problems((string)$answer->answer, $contextid, 'question', 'answer', (int)$answer->id);
            $feedback = (string)$answer->feedback;
            $problems += html_files::problems($feedback, $contextid, 'question', 'answerfeedback', (int)$answer->id);
        }
        foreach ($DB->get_records('question_hints', ['questionid' => $id], 'id', 'id, hint') as $hint) {
            $problems += html_files::problems((string)$hint->hint, $contextid, 'question', 'hint', (int)$hint->id);
        }
        return $problems;
    }

    /**
     * Checks random questions: does the category exist, and does it hold enough questions?
     *
     * @param stdClass[] $slots random questions
     * @param int[] $entries fixed questions, which are not drawn again
     * @return finding[]
     */
    private function random(array $slots, array $entries): array {
        global $DB;
        $findings = [];
        $needed = [];
        foreach ($slots as $slot) {
            $categoryid = (int)$slot->category;
            $category = $DB->get_record('question_categories', ['id' => $categoryid], 'id, name, contextid');
            if (!$category) {
                $findings[] = $this->warning('quizcheck_nocategory', $slot->slot)->evidence('question_categories.id', $categoryid);
                continue;
            }
            $stored = $slot->filtercondition['cat'] ?? null;
            if ($stored && (string)$stored !== $categoryid . ',' . $slot->contextid) {
                $findings[] = $this->warning('quizcheck_setcontext', $slot->slot)->bug('MDL-86691')
                    ->evidence('filtercondition.cat', $stored)->evidence('questionscontextid', $slot->contextid)
                    ->step(null, get_string('script_setreferences', 'tool_inspector'));
            }
            $key = json_encode($slot->filtercondition['filter'] ?? $slot->filtercondition);
            $needed[$key] ??= ['count' => 0, 'filter' => $slot->filtercondition['filter'] ?? [], 'name' => $category->name];
            $needed[$key]['count']++;
        }
        foreach ($needed as $need) {
            $loader = new \core_question\local\bank\random_question_loader(new \qubaid_list([]));
            $questions = array_keys($loader->get_filtered_questions($need['filter'], 0));
            $free = array_diff($questions, $this->fixed_questions($entries));
            if (count($free) < $need['count']) {
                $a = ['name' => $this->name($need['name']), 'has' => count($free), 'needs' => $need['count']];
                $findings[] = $this->warning('quizcheck_toofew', $a);
            }
        }
        return $findings;
    }

    /**
     * All versions of the fixed questions of the quiz.
     *
     * @param int[] $entries questions of the quiz
     * @return int[]
     */
    private function fixed_questions(array $entries): array {
        global $DB;
        if (!$entries) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_unique($entries));
        return $DB->get_fieldset_select('question_versions', 'questionid', "questionbankentryid $insql", $params);
    }

    /**
     * Questions that other quizzes use as well. A change there changes this quiz.
     *
     * @param context_module $context the quiz
     * @param int[] $entries questions of the quiz
     * @return finding[]
     */
    private function shared(context_module $context, array $entries): array {
        global $DB;
        if (!$entries) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_unique($entries), SQL_PARAMS_NAMED);
        $sql = "SELECT COUNT(DISTINCT qr.usingcontextid)
                  FROM {question_references} qr
                 WHERE qr.questionbankentryid $insql AND qr.component = 'mod_quiz' AND qr.usingcontextid <> :contextid";
        $count = $DB->count_records_sql($sql, $params + ['contextid' => $context->id]);
        return $count ? [$this->info('quizcheck_shared', $count)] : [];
    }
}

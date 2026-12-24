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

namespace tool_inspector;

use context_course;
use context_module;
use mod_quiz\quiz_settings;
use stdClass;
use tool_inspector\local\finding;
use tool_inspector\local\util\known_bugs;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/helper.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\structure::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\files::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\quiz_questions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\question_bank::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\gradebook::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\course_cache::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\util\html_files::class)]
/**
 * Damages courses, files, quizzes, question banks and gradebooks and expects the exact finding.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \tool_inspector\local\check\structure
 * @covers    \tool_inspector\local\check\files
 * @covers    \tool_inspector\local\check\quiz_questions
 * @covers    \tool_inspector\local\check\question_bank
 * @covers    \tool_inspector\local\check\gradebook
 * @covers    \tool_inspector\local\check\course_cache
 * @covers    \tool_inspector\local\util\html_files
 */
final class content_checks_test extends \advanced_testcase {
    use helper;

    /**
     * A healthy course has no warning.
     */
    public function test_healthy(): void {
        $this->make_course(['numsections' => 2]);
        $this->make_quiz();
        $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id]);
        $result = $this->content();
        $bad = $result->filter([finding::WARNING, finding::BLOCK, finding::UNKNOWN]);
        $this->assertSame([], array_map(fn(finding $f) => $f->key . ' ' . $f->text, $bad));
        foreach (['content_structure_ok', 'files_ok', 'quizcheck_ok', 'gradebook_ok', 'cache_course_ok', 'bank_ok'] as $key) {
            $this->assertNotNull($result->get($key), $key);
        }
    }

    /**
     * Creates a quiz with one question in its own question bank.
     *
     * @param array $question settings of the question
     * @return stdClass the quiz with the ids of question and category
     */
    private function make_quiz(array $question = []): stdClass {
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id, 'grade' => 10, 'sumgrades' => 1]);
        $questions = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questions->create_question_category(['contextid' => context_module::instance($quiz->cmid)->id]);
        $quiz->questionid = $questions->create_question('truefalse', null, $question + ['category' => $category->id])->id;
        $quiz->categoryid = $category->id;
        quiz_add_quiz_question($quiz->questionid, $quiz);
        quiz_settings::create((int)$quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        return $quiz;
    }

    /**
     * Sections and activities that do not fit together.
     */
    public function test_structure(): void {
        global $DB;
        $this->make_course(['numsections' => 2]);
        $generator = $this->getDataGenerator();
        $page = $generator->create_module('page', ['course' => $this->course->id, 'section' => 1]);
        $where = ['course' => $this->course->id, 'section' => 1];
        $faults = [
            'content_ghost' => $page->cmid . ',99999999',
            'content_twice' => $page->cmid . ',' . $page->cmid,
            'content_unlisted' => '',
        ];
        foreach ($faults as $key => $sequence) {
            $DB->set_field('course_sections', 'sequence', $sequence, $where);
            $finding = $this->assert_found($key, $this->content(), finding::WARNING);
            $this->assertStringContainsString('fix_course_sequence', $finding->steps[0]['text']);
        }
        $DB->set_field('course_sections', 'sequence', $page->cmid, $where);
        $right = $DB->get_field('course_modules', 'section', ['id' => $page->cmid]);
        $wrong = $DB->get_field('course_sections', 'id', ['section' => 2] + $where);
        $DB->set_field('course_modules', 'section', $wrong, ['id' => $page->cmid]);
        $this->assert_found('content_wrongsection', $this->content(), finding::WARNING);
        $DB->set_field('course_modules', 'section', $right, ['id' => $page->cmid]);

        $DB->set_field('course_modules', 'deletioninprogress', 1, ['id' => $page->cmid]);
        $this->assert_found('content_deleting', $this->content(), finding::WARNING);
        $DB->set_field('course_modules', 'deletioninprogress', 0, ['id' => $page->cmid]);

        $context = context_module::instance($page->cmid);
        $DB->set_field('context', 'path', '/1/2/' . $context->id, ['id' => $context->id]);
        $this->assert_found('content_cmcontext', $this->content(), finding::WARNING);
        $DB->set_field('context', 'path', $context->path, ['id' => $context->id]);

        $DB->delete_records('page', ['id' => $page->id]);
        $this->assert_found('content_noinstance', $this->content(), finding::WARNING);
    }

    /**
     * Restrictions that can never be fulfilled, and an outdated course cache.
     */
    public function test_conditions_and_cache(): void {
        global $DB;
        $this->make_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'name' => 'Week 1']);
        $this->assert_found('cache_course_ok', $this->content(), finding::OK);
        $json = json_encode(['op' => '&', 'c' => [['type' => 'group', 'id' => 99999999]], 'showc' => [true]]);
        $DB->set_field('course_modules', 'availability', $json, ['id' => $page->cmid]);
        $result = $this->content();
        $this->assertStringContainsString('Week 1', $this->assert_found('content_condition', $result, finding::WARNING)->text);
        // The value was changed behind the back of Moodle, so the stored copy is old.
        $this->assert_found('cache_course_stale', $result, finding::WARNING);
        rebuild_course_cache((int)$this->course->id, true);
        $this->assert_not_found('cache_course_stale', $this->content());
    }

    /**
     * Missing, lost, temporary and unencrypted files.
     */
    public function test_files(): void {
        global $CFG, $DB;
        $this->make_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $context = context_module::instance($page->cmid);
        $set = fn(string $html) => $DB->set_field('page', 'content', $html, ['id' => $page->id]);
        $set('<img src="@@PLUGINFILE@@/my%20picture.png?time=1" alt="">');
        $this->assertStringContainsString('my picture.png', $this->assert_found(
            'files_missing',
            $this->content($page),
            finding::WARNING
        )->text);
        $file = get_file_storage()->create_file_from_string(['contextid' => $context->id, 'component' => 'mod_page',
            'filearea' => 'content', 'itemid' => 0, 'filepath' => '/', 'filename' => 'my picture.png'], 'content of the picture');
        $this->assert_found('files_ok', $this->content($page), finding::OK);
        $hash = $file->get_contenthash();
        unlink($CFG->dataroot . '/filedir/' . substr($hash, 0, 2) . '/' . substr($hash, 2, 2) . '/' . $hash);
        $this->assert_found('files_lost', $this->content($page), finding::WARNING);

        $set('<img src="' . $CFG->wwwroot . '/draftfile.php/5/user/draft/123/a.png" alt="">');
        $this->assert_found('files_draft', $this->content($page), finding::WARNING);
        $set('<img src="' . $CFG->wwwroot . '/brokenfile.php#/5/user/draft/123/a.png" alt="">');
        $this->assert_found('files_broken', $this->content($page), finding::WARNING);
        $set('<img src="http://example.com/a.png" alt="">');
        $CFG->wwwroot = str_replace('http:', 'https:', $CFG->wwwroot);
        $this->assert_found('files_insecure', $this->content($page), finding::WARNING);
    }

    /**
     * Questions that are missing, drafts, without image, without type, without place.
     */
    public function test_quiz_questions(): void {
        global $DB;
        $this->make_course();
        $quiz = $this->make_quiz();
        $this->assert_found('quizcheck_ok', $this->content($quiz), finding::OK);

        $image = '<img src="@@PLUGINFILE@@/graph.png" alt="">';
        $DB->set_field('question', 'questiontext', $image, ['id' => $quiz->questionid]);
        \question_bank::notify_question_edited($quiz->questionid);
        $this->assertStringContainsString('graph.png', $this->assert_found(
            'quizcheck_image_missing',
            $this->content($quiz),
            finding::WARNING
        )->text);

        $DB->set_field('question_versions', 'status', 'draft', ['questionid' => $quiz->questionid]);
        $this->assert_found('quizcheck_draft', $this->content($quiz), finding::WARNING);

        $DB->set_field('question', 'qtype', 'nothinghere', ['id' => $quiz->questionid]);
        $this->assert_found('quizcheck_type', $this->content($quiz), finding::WARNING);

        $other = $this->make_quiz();
        $DB->set_field('quiz', 'sumgrades', 0, ['id' => $other->id]);
        $this->assert_found('quizcheck_nomarks', $this->content($other), finding::WARNING);
        $DB->delete_records('question_references', ['usingcontextid' => context_module::instance($other->cmid)->id]);
        $this->assert_found('quizcheck_missing', $this->content($other), finding::WARNING);

        $empty = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id]);
        $this->assert_found('quizcheck_empty', $this->content($empty), finding::WARNING);
    }

    /**
     * Random questions: too few, category gone, and the wrong place after a restore (MDL-86691).
     */
    public function test_random_questions(): void {
        global $DB;
        $this->make_course();
        $quiz = $this->make_quiz();
        $filter = ['category' => ['jointype' => \core\output\datafilter::JOINTYPE_ANY, 'values' => [$quiz->categoryid],
            'filteroptions' => ['includesubcategories' => false]]];
        $structure = quiz_settings::create((int)$quiz->id)->get_structure();
        $structure->add_random_questions(1, 2, ['filter' => $filter, 'cat' => $quiz->categoryid . ',' .
            context_module::instance($quiz->cmid)->id]);
        $finding = $this->assert_found('quizcheck_toofew', $this->content($quiz), finding::WARNING);
        $this->assertStringContainsString('need 2 questions', $finding->text);
        $this->assertStringContainsString('only 0', $finding->text);
        $questions = $this->getDataGenerator()->get_plugin_generator('core_question');
        $questions->create_question('truefalse', null, ['category' => $quiz->categoryid]);
        $questions->create_question('truefalse', null, ['category' => $quiz->categoryid]);
        $this->assert_not_found('quizcheck_toofew', $this->content($quiz));
        $this->assert_not_found('quizcheck_setcontext', $this->content($quiz));

        foreach ($DB->get_records('question_set_references') as $set) {
            $condition = json_decode($set->filtercondition, true);
            $condition['cat'] = $quiz->categoryid . ',99999999';
            $DB->set_field('question_set_references', 'filtercondition', json_encode($condition), ['id' => $set->id]);
        }
        $finding = $this->assert_found('quizcheck_setcontext', $this->content($quiz), finding::WARNING);
        $this->assertSame(known_bugs::affects('MDL-86691') ? 'MDL-86691' : '', $finding->bug);
    }

    /**
     * Question banks with broken categories, versions and types.
     */
    public function test_question_bank(): void {
        global $DB;
        $this->make_course();
        $quiz = $this->make_quiz();
        $this->assert_found('bank_ok', $this->content(), finding::OK);
        $parent = $DB->get_field('question_categories', 'parent', ['id' => $quiz->categoryid]);
        $DB->set_field('question_categories', 'parent', 99999999, ['id' => $quiz->categoryid]);
        $this->assert_found('bank_parent', $this->content(), finding::WARNING);
        $DB->set_field('question_categories', 'parent', $parent, ['id' => $quiz->categoryid]);
        $DB->set_field('question', 'qtype', 'nothinghere', ['id' => $quiz->questionid]);
        $this->assert_found('bank_type', $this->content(), finding::WARNING);
        $DB->delete_records('question_versions', ['questionid' => $quiz->questionid]);
        $this->assert_found('bank_noversion', $this->content(), finding::WARNING);
    }

    /**
     * Questions that were not moved into a question bank activity (MDL-86259).
     */
    public function test_migration(): void {
        global $CFG, $DB;
        $this->make_course();
        $questions = $this->getDataGenerator()->get_plugin_generator('core_question');
        $context = context_course::instance($this->course->id);
        $category = $questions->create_question_category(['contextid' => $context->id]);
        $questions->create_question('truefalse', null, ['category' => $category->id]);
        // Newer versions create the category in a question bank activity. Before the move it belonged to the course.
        $DB->set_field('question_categories', 'contextid', $context->id, ['id' => $category->id]);
        $finding = $this->content()->get('bank_migration');
        $this->assertSame((int)$CFG->branch >= 500, $finding !== null);
    }

    /**
     * Gradebooks with waiting, lost and doubled items.
     */
    public function test_gradebook(): void {
        global $DB;
        $this->make_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id]);
        grade_regrade_final_grades($this->course->id);
        $this->assert_found('gradebook_ok', $this->content(), finding::OK);
        $DB->set_field('grade_items', 'needsupdate', 1, ['courseid' => $this->course->id]);
        $this->assert_found('gradebook_pending', $this->content(), finding::WARNING);
        set_config('gradebook_calculations_freeze_' . $this->course->id, 20150627);
        $this->assert_found('gradebook_frozen', $this->content(), finding::WARNING);
        $DB->set_field('grade_items', 'iteminstance', 99999999, ['itemmodule' => 'assign', 'iteminstance' => $assign->id]);
        $this->assert_found('gradebook_lost', $this->content(), finding::WARNING);
        $item = $DB->get_record('grade_items', ['courseid' => $this->course->id, 'itemtype' => 'course']);
        unset($item->id);
        $item->itemtype = 'category';
        $DB->insert_record('grade_items', $item);
        $DB->insert_record('grade_items', $item);
        $this->assert_found('gradebook_double', $this->content(), finding::WARNING);
    }
}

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
use mod_quiz\question\display_options;
use mod_quiz\quiz_settings;
use stdClass;
use tool_inspector\local\finding;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/helper.php');
require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\quiz::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\assignment::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\forum::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\dates::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\grade::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\completion::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\message::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\blocks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\util\task_health::class)]
/**
 * Creates faults in quizzes, assignments, forums, grades, completion, messages and blocks.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \tool_inspector\local\check\quiz
 * @covers    \tool_inspector\local\check\assignment
 * @covers    \tool_inspector\local\check\forum
 * @covers    \tool_inspector\local\check\dates
 * @covers    \tool_inspector\local\check\grade
 * @covers    \tool_inspector\local\check\completion
 * @covers    \tool_inspector\local\check\message
 * @covers    \tool_inspector\local\check\blocks
 * @covers    \tool_inspector\local\util\task_health
 */
final class activity_checks_test extends \advanced_testcase {
    use helper;

    /**
     * Creates a quiz with one question.
     *
     * @param array $settings settings of the quiz
     * @return stdClass
     */
    private function make_quiz(array $settings = []): stdClass {
        $quiz = $this->getDataGenerator()->create_module('quiz', $settings + [
            'course' => $this->course->id,
            'grade' => 10,
            'sumgrades' => 1,
        ]);
        $questions = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questions->create_question_category(['contextid' => context_module::instance($quiz->cmid)->id]);
        $question = $questions->create_question('truefalse', null, ['category' => $category->id]);
        quiz_add_quiz_question($question->id, $quiz);
        quiz_settings::create((int)$quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        return $quiz;
    }

    /**
     * Writes an attempt as Moodle stores it.
     *
     * @param stdClass $quiz the quiz
     * @param array $values other values
     */
    private function make_attempt(stdClass $quiz, array $values = []): void {
        global $DB;
        static $unique = 0;
        $number = $DB->count_records('quiz_attempts', ['quiz' => $quiz->id, 'userid' => $this->student->id]) + 1;
        $DB->insert_record('quiz_attempts', (object)($values + [
            'quiz' => $quiz->id,
            'userid' => $this->student->id,
            'attempt' => $number,
            'uniqueid' => 900000 + ++$unique,
            'layout' => '1,0',
            'currentpage' => 0,
            'preview' => 0,
            'state' => 'finished',
            'timestart' => time() - 100,
            'timefinish' => time() - 50,
            'timemodified' => time() - 50,
            'sumgrades' => 1,
        ]));
    }

    /**
     * Dates, attempts, permission and rules of a quiz.
     */
    public function test_quiz(): void {
        global $DB;
        $this->make_course();
        $quiz = $this->make_quiz();
        $result = $this->person($quiz);
        $this->assert_found('quiz_ok', $result, finding::OK);
        $this->assertSame([], $result->filter([finding::BLOCK], finding::USE));

        $early = $this->make_quiz(['timeopen' => time() + DAYSECS]);
        $this->assert_found('dates_early', $this->person($early));
        $this->assert_not_found('dates_early', $this->person($early, time() + 2 * DAYSECS));

        $late = $this->make_quiz(['timeclose' => time() - DAYSECS]);
        $this->assert_found('dates_late', $this->person($late));
        quiz_settings::create((int)$late->id)->get_override_manager()->save_override([
            'userid' => $this->student->id,
            'timeclose' => time() + DAYSECS,
        ]);
        $result = $this->person($late);
        $this->assert_not_found('dates_late', $result);
        $this->assert_found('quiz_override', $result, finding::INFO);

        $used = $this->make_quiz(['attempts' => 1]);
        $this->make_attempt($used);
        $this->assert_found('quiz_used', $this->person($used));

        $delayed = $this->make_quiz(['attempts' => 0, 'delay1' => DAYSECS]);
        $this->make_attempt($delayed);
        $this->assert_found('quiz_delay', $this->person($delayed));

        $empty = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id]);
        $this->assert_found('quiz_empty', $this->person($empty));

        $rules = $this->make_quiz(['quizpassword' => 'Secret.99', 'subnet' => '10.1.0.0/16']);
        $result = $this->person($rules);
        $this->assert_found('quiz_password', $result, finding::INFO);
        $this->assert_found('quiz_subnet', $result, finding::INFO);
        $this->assertStringNotContainsString('Secret.99', json_encode($result->findings));

        $role = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('mod/quiz:attempt', CAP_PREVENT, $role, context_module::instance($quiz->cmid)->id);
        $this->assert_found('quiz_noattempt', $this->person($quiz));
    }

    /**
     * Attempts of somebody who may preview never reach the gradebook.
     */
    public function test_quiz_previews(): void {
        global $DB;
        $this->make_course();
        $quiz = $this->make_quiz();
        $role = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('mod/quiz:preview', CAP_ALLOW, $role, context_module::instance($quiz->cmid)->id);
        $this->make_attempt($quiz, ['preview' => 1]);
        $result = $this->person($quiz);
        $this->assert_found('quiz_preview', $result, finding::INFO);
        $this->assert_found('grade_previews', $result);
    }

    /**
     * Reasons why a quiz gives no grade.
     */
    public function test_quiz_grades(): void {
        $this->make_course();
        $quiz = $this->make_quiz();
        $this->assert_found('grade_noattempt', $this->person($quiz));
        $this->make_attempt($quiz, ['state' => 'inprogress', 'timefinish' => 0, 'sumgrades' => null]);
        $result = $this->person($quiz);
        $this->assert_found('grade_unfinished', $result);
        $this->assert_found('quiz_open', $result, finding::INFO);

        $manual = $this->make_quiz();
        $this->make_attempt($manual, ['sumgrades' => null]);
        $this->assert_found('grade_manual', $this->person($manual));

        $hiding = $this->make_quiz();
        $this->set_review($hiding, 0);
        $this->assert_found('grade_quizreview', $this->person($hiding));
        $this->set_review($hiding, display_options::LATER_WHILE_OPEN | display_options::AFTER_CLOSE);
        $this->assert_not_found('grade_quizreview', $this->person($hiding));
    }

    /**
     * Sets when a quiz shows the marks, and tells the gradebook as the form does.
     *
     * @param stdClass $quiz the quiz
     * @param int $bits moments
     */
    private function set_review(stdClass $quiz, int $bits): void {
        global $DB;
        $DB->set_field('quiz', 'reviewmarks', $bits, ['id' => $quiz->id]);
        $record = $DB->get_record('quiz', ['id' => $quiz->id]);
        $record->cmidnumber = '';
        quiz_grade_item_update($record);
    }

    /**
     * Dates, lock, group and permission of an assignment.
     */
    public function test_assignment(): void {
        global $DB;
        $this->make_course();
        $generator = $this->getDataGenerator();
        $make = fn(array $settings) => $generator->create_module('assign', $settings + [
            'course' => $this->course->id,
            'assignsubmission_onlinetext_enabled' => 1,
        ]);
        $this->assert_found('assign_ok', $this->person($make([])), finding::OK);
        $this->assert_found('dates_early', $this->person($make(['allowsubmissionsfromdate' => time() + DAYSECS])));
        $late = $make(['cutoffdate' => time() - DAYSECS]);
        $this->assert_found('dates_late', $this->person($late));
        $flags = ['assignment' => $late->id, 'userid' => $this->student->id, 'locked' => 0, 'mailed' => 0,
            'extensionduedate' => time() + DAYSECS, 'workflowstate' => '', 'allocatedmarker' => 0];
        $DB->insert_record('assign_user_flags', (object)$flags);
        $result = $this->person($late);
        $this->assert_not_found('dates_late', $result);
        $this->assert_found('assign_extension', $result, finding::INFO);

        $locked = $make([]);
        $DB->insert_record('assign_user_flags', (object)(['assignment' => $locked->id, 'locked' => 1] + $flags));
        $this->assert_found('assign_locked', $this->person($locked));

        $team = $make(['teamsubmission' => 1, 'preventsubmissionnotingroup' => 1]);
        $this->assert_found('assign_nogroup', $this->person($team));

        $role = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('mod/assign:submit', CAP_PREVENT, $role, context_module::instance($locked->cmid)->id);
        $this->assert_found('assign_nosubmit', $this->person($locked));
    }

    /**
     * Groups, dates, limits and permissions of a forum.
     */
    public function test_forum(): void {
        global $DB;
        $this->make_course();
        $generator = $this->getDataGenerator();
        $make = fn(array $settings) => $generator->create_module('forum', $settings + ['course' => $this->course->id]);
        $this->assert_found('forum_ok', $this->person($make([])), finding::OK);
        $this->assert_found('forum_nogroup', $this->person($make(['groupmode' => SEPARATEGROUPS])));
        $this->assert_found('dates_late', $this->person($make(['cutoffdate' => time() - DAYSECS])));
        $this->assert_found('forum_news', $this->person($make(['type' => 'news'])), finding::INFO);
        $this->assert_found('forum_single', $this->person($make(['type' => 'single'])), finding::INFO);
        $this->assert_found('forum_qanda', $this->person($make(['type' => 'qanda'])), finding::INFO);

        $limited = $make(['blockperiod' => DAYSECS, 'blockafter' => 1, 'type' => 'eachuser']);
        $generator->get_plugin_generator('mod_forum')->create_discussion([
            'course' => $this->course->id,
            'forum' => $limited->id,
            'userid' => $this->student->id,
        ]);
        $result = $this->person($limited);
        $this->assert_found('forum_limit', $result);
        $this->assert_found('forum_eachuser', $result, finding::INFO);

        $role = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('mod/forum:replypost', CAP_PREVENT, $role, context_module::instance($limited->cmid)->id);
        $this->assert_found('forum_noreply', $this->person($limited));
    }

    /**
     * Dates of other activities.
     */
    public function test_dates(): void {
        $this->make_course();
        $fields = [
            'choice' => ['timeopen', 'timeclose'],
            'feedback' => ['timeopen', 'timeclose'],
            'data' => ['timeavailablefrom', 'timeavailableto'],
            'lesson' => ['available', 'deadline'],
        ];
        foreach ($fields as $module => [$from, $to]) {
            $settings = ['course' => $this->course->id];
            $open = $this->getDataGenerator()->create_module($module, $settings);
            $this->assert_found('dates_ok', $this->person($open), finding::OK);
            $early = $this->getDataGenerator()->create_module($module, $settings + [$from => time() + DAYSECS]);
            $this->assert_found('dates_early', $this->person($early));
            $late = $this->getDataGenerator()->create_module($module, $settings + [$to => time() - DAYSECS]);
            $this->assert_found('dates_late', $this->person($late));
        }
    }

    /**
     * Hidden, locked, overridden and unreleased grades.
     */
    public function test_grades(): void {
        global $DB;
        $this->make_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id, 'markingworkflow' => 1]);
        $this->assert_found('grade_none', $this->person($assign));

        $DB->insert_record('assign_grades', (object)['assignment' => $assign->id, 'userid' => $this->student->id,
            'grader' => 2, 'grade' => 50, 'attemptnumber' => 0, 'timecreated' => time(), 'timemodified' => time()]);
        $this->assert_found('grade_workflow', $this->person($assign));

        $item = \grade_item::fetch(['itemmodule' => 'assign', 'iteminstance' => $assign->id, 'courseid' => $this->course->id]);
        $item->update_final_grade($this->student->id, 50);
        $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $this->student->id]);
        $this->assert_found('grade_overridden', $this->person($assign), finding::INFO);
        $grade->set_hidden(1);
        $this->assert_found('grade_hidden', $this->person($assign));
        $grade->set_hidden(time() + DAYSECS);
        $this->assert_found('grade_hiddenuntil', $this->person($assign));
        $grade->set_hidden(0);
        $grade->set_locked(time());
        $this->assert_found('grade_locked', $this->person($assign), finding::INFO);
        $DB->set_field('grade_items', 'hidden', 1, ['id' => $item->id]);
        $this->assert_found('grade_itemhidden', $this->person($assign));
        $this->assert_found('grade_totalhidden', $this->person());
        $DB->set_field('grade_items', 'needsupdate', 1, ['id' => $item->id]);
        $this->assert_found('grade_pending', $this->person($assign), finding::WARNING);
        $DB->set_field('course', 'showgrades', 0, ['id' => $this->course->id]);
        $this->assert_found('grade_courseoff', $this->person($assign));
        $this->assertStringNotContainsString('50', implode(' ', array_column($this->person($assign)->findings, 'text')));
    }

    /**
     * Completion of activities and of the course.
     */
    public function test_completion(): void {
        global $CFG, $DB;
        $this->make_course();
        $this->assert_found('completion_courseoff', $this->person(), finding::INFO);
        $this->make_course(['enablecompletion' => 1]);
        $generator = $this->getDataGenerator();
        $plain = $generator->create_module('page', ['course' => $this->course->id]);
        $this->assert_found('completion_off', $this->person($plain), finding::INFO);
        $manual = $generator->create_module('page', ['course' => $this->course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $this->assert_found('completion_manual', $this->person($manual));
        $view = $generator->create_module('page', [
            'course' => $this->course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionview' => 1,
        ]);
        $finding = $this->assert_found('completion_open', $this->person($view));
        $this->assertFalse($finding->steps[0]['ok']);
        $info = new \completion_info(get_course($this->course->id));
        $info->set_module_viewed(get_fast_modinfo($this->course)->get_cm($view->cmid), $this->student->id);
        $this->assert_found('completion_done', $this->person($view), finding::OK);

        $this->assert_found('completion_nocriteria', $this->person(), finding::INFO);
        require_once($CFG->dirroot . '/completion/criteria/completion_criteria_activity.php');
        $criterion = new \completion_criteria_activity();
        $data = (object)['id' => $this->course->id, 'criteria_activity' => [$manual->cmid => 1]];
        $criterion->update_config($data);
        $this->assert_found('completion_courseopen', $this->person());

        $DB->delete_records('role_assignments', ['userid' => $this->student->id]);
        $this->assert_found('completion_untracked', $this->person($view), finding::INFO);
    }

    /**
     * Emails that do not arrive.
     */
    public function test_messages(): void {
        global $CFG, $DB;
        $this->make_course();
        set_config('lastcronstart', time(), 'tool_task');
        $this->assertSame([], $this->person()->filter([finding::BLOCK], finding::MESSAGE));
        $this->assertNotNull($this->person()->get('message_provider'));

        set_config('lastcronstart', time() - DAYSECS, 'tool_task');
        $this->assert_found('message_cron', $this->person());
        set_config('lastcronstart', time(), 'tool_task');

        $DB->set_field('user', 'emailstop', 1, ['id' => $this->student->id]);
        $this->assert_found('message_stopped', $this->person());
        $DB->set_field('user', 'emailstop', 0, ['id' => $this->student->id]);
        $DB->set_field('user', 'email', 'sam@example.invalid', ['id' => $this->student->id]);
        $this->assert_found('message_invalid', $this->person());
        $CFG->noemailever = true;
        $this->assert_found('message_never', $this->person());
        $CFG->noemailever = false;
        $DB->set_field('message_processors', 'enabled', 0, ['name' => 'email']);
        $this->assert_found('message_emailoff', $this->person());

        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $this->course->id, 'forcesubscribe' => 0]);
        $this->assert_found('message_unsubscribed', $this->person($forum));
        \mod_forum\subscriptions::subscribe_user($this->student->id, $DB->get_record('forum', ['id' => $forum->id]));
        \mod_forum\subscriptions::reset_forum_cache();
        $this->assert_not_found('message_unsubscribed', $this->person($forum));
        set_user_preference('message_provider_mod_forum_posts_enabled', 'popup', $this->student);
        $this->assert_found('message_preference', $this->person($forum));
    }

    /**
     * Blocks that do not show.
     */
    public function test_blocks(): void {
        global $DB;
        $this->make_course();
        $this->assert_found('blocks_ok', $this->person(), finding::OK);
        $context = context_course::instance($this->course->id);
        $block = $this->getDataGenerator()->create_block('online_users', ['parentcontextid' => $context->id]);
        $this->assert_found('blocks_ok', $this->person(), finding::OK);

        $role = $DB->get_field('role', 'id', ['shortname' => 'student']);
        $blockcontext = \context_block::instance($block->id);
        // Every logged in person has the role of the site as well.
        assign_capability('moodle/block:view', CAP_PROHIBIT, $role, $blockcontext->id);
        $this->assert_found('blocks_noview', $this->person());
        $DB->insert_record('block_positions', (object)['blockinstanceid' => $block->id, 'contextid' => $context->id,
            'pagetype' => 'course-view-topics', 'subpage' => '', 'visible' => 0, 'region' => 'side-pre', 'weight' => 0]);
        $this->assert_found('blocks_hidden', $this->person());
        $DB->set_field('block', 'visible', 0, ['name' => 'online_users']);
        $this->assert_found('blocks_off', $this->person());
        $DB->set_field('block_instances', 'blockname', 'nothinghere', ['id' => $block->id]);
        $this->assert_found('blocks_missing', $this->person());
    }
}

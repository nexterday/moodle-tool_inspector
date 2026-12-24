<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Tests for less frequent states.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace tool_inspector;

use context_course;
use context_module;
use stdClass;
use tool_inspector\local\check;
use tool_inspector\local\check\settings;
use tool_inspector\local\finding;
use tool_inspector\local\inspector;
use tool_inspector\local\result;
use tool_inspector\local\subject;
use tool_inspector\local\viewer;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/helper.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/completionlib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\inspector::class)]
/**
 * Creates each state in the data of Moodle and expects the sentence for it.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \tool_inspector\local\inspector
 */
final class states_test extends \advanced_testcase {
    use helper;

    /**
     * Changes the learner in the database.
     *
     * @param array $values fields and values
     */
    private function change_student(array $values): void {
        global $DB;
        $DB->update_record('user', (object)($values + ['id' => $this->student->id]));
    }

    /**
     * Gives or takes a permission of learners in the course.
     *
     * @param string $capability the permission
     * @param int $value one of the CAP_ constants
     */
    private function permit(string $capability, int $value): void {
        global $DB;
        $role = (int)$DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability($capability, $value, $role, context_course::instance($this->course->id)->id, true);
    }

    /**
     * Inspects the learner through the eyes of somebody else.
     *
     * @param stdClass $viewer who looks
     * @param stdClass|null $module the activity
     * @param bool $deep whether the log is read
     * @return result
     */
    private function person_seen_by(stdClass $viewer, ?stdClass $module = null, bool $deep = false): result {
        $this->setUser($viewer);
        $result = $this->person($module, 0, $deep);
        $this->setAdminUser();
        return $result;
    }

    /**
     * Accounts that are fine, new, deleted.
     */
    public function test_accounts(): void {
        $this->make_course();
        $this->change_student(['firstaccess' => 5, 'lastaccess' => 5]);
        $this->assert_found('account_ok', $this->person(), finding::OK);
        $this->change_student(['firstaccess' => 0, 'lastaccess' => 0]);
        $this->assert_found('account_never', $this->person(), finding::INFO);
        $this->change_student(['deleted' => 1]);
        $this->assert_found('account_deleted', $this->person());
    }

    /**
     * Ways into a course and the state of the course.
     */
    public function test_courses(): void {
        global $CFG, $DB;
        $this->make_course(['enddate' => time() - DAYSECS, 'startdate' => time() - WEEKSECS]);
        $this->assert_found('course_past', $this->person(), finding::INFO);
        set_user_preference('block_myoverview_hidden_course_' . $this->course->id, 1, $this->student);
        $this->assert_found('course_userhidden', $this->person(), finding::INFO);

        $guest = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'guest'], '*', MUST_EXIST);
        enrol_get_plugin('guest')->update_status($guest, ENROL_INSTANCE_ENABLED);
        $this->assert_found('enrol_guest', $this->person(), finding::INFO);
        $DB->set_field('enrol', 'password', 'Open.Sesame7', ['id' => $guest->id]);
        $result = $this->person();
        $this->assert_found('enrol_guestkey', $result, finding::INFO);
        $this->assertStringNotContainsString('Open.Sesame7', json_encode($result->findings));
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_DISABLED, ['id' => $guest->id]);

        $methods = $CFG->enrol_plugins_enabled;
        set_config('enrol_plugins_enabled', 'self');
        // Moodle keeps people in a course although nobody can use the method any more.
        $result = $this->person();
        $this->assert_found('enrol_plugin', $result, finding::INFO);
        $this->assertTrue($result->is_open());
        set_config('enrol_plugins_enabled', $methods);

        $DB->set_field('course', 'visible', 0, ['id' => $this->course->id]);
        $this->permit('moodle/course:viewhiddencourses', CAP_ALLOW);
        $this->assert_found('course_hidden_sees', $this->person(), finding::INFO);

        set_config('siteadmins', $CFG->siteadmins . ',' . $this->student->id);
        $this->assert_found('enrol_admin', $this->person(), finding::INFO);
    }

    /**
     * With separate groups, somebody in no group sees nobody (MDL-19869).
     */
    public function test_no_group(): void {
        $this->make_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->assert_found('enrol_nogroup', $this->person(), finding::INFO);
        $this->permit('moodle/site:accessallgroups', CAP_ALLOW);
        $this->assert_not_found('enrol_nogroup', $this->person());
        $this->permit('moodle/site:accessallgroups', CAP_PREVENT);
        groups_add_member($group->id, $this->student->id);
        $this->assert_not_found('enrol_nogroup', $this->person());
    }

    /**
     * Activities that are hidden, lost, damaged, or in a restricted section.
     */
    public function test_places(): void {
        global $DB;
        $this->make_course(['numsections' => 2]);
        $generator = $this->getDataGenerator();
        $page = $generator->create_module('page', ['course' => $this->course->id, 'section' => 1]);
        $this->assert_found('restrict_none', $this->person($page), finding::OK);
        $this->assertSame(finding::HINT, $this->person($page)->get('cm_loginas')->status);

        $section = $DB->get_record('course_sections', ['course' => $this->course->id, 'section' => 1]);
        $restrict = function (array $condition) use ($DB, $section): void {
            $json = json_encode(['op' => '&', 'c' => [$condition], 'showc' => [true]]);
            $DB->set_field('course_sections', 'availability', $json, ['id' => $section->id]);
            rebuild_course_cache((int)$this->course->id, true);
        };
        $restrict(['type' => 'date', 'd' => '>=', 't' => time() - DAYSECS]);
        $this->assert_found('restrict_section_ok', $this->person($page), finding::OK);
        $restrict(['type' => 'date', 'd' => '>=', 't' => time() + DAYSECS]);
        $this->permit('moodle/course:ignoreavailabilityrestrictions', CAP_ALLOW);
        $this->assert_found('restrict_section_ignored', $this->person($page), finding::INFO);
        $this->permit('moodle/course:ignoreavailabilityrestrictions', CAP_PREVENT);
        $restrict(['type' => 'nothing']);
        $result = $this->person($page);
        $this->assert_found('restrict_section_ok', $result, finding::OK);
        $this->assert_found('restrict_section_unknown', $result, finding::WARNING);
        $DB->set_field('course_sections', 'availability', 'damaged', ['id' => $section->id]);
        rebuild_course_cache((int)$this->course->id, true);
        $this->assert_found('restrict_section_damaged', $this->person($page));
        $this->resetDebugging();

        $lonely = $generator->create_module('page', ['course' => $this->course->id, 'section' => 2]);
        $DB->set_field('course_modules', 'availability', '{"op":"&","c":[]}', ['id' => $lonely->cmid]);
        rebuild_course_cache((int)$this->course->id, true);
        $this->assert_found('restrict_cm_damaged', $this->person($lonely));
        $this->resetDebugging();

        $hidden = $generator->create_module('page', ['course' => $this->course->id, 'visible' => 0]);
        $this->permit('moodle/course:viewhiddenactivities', CAP_ALLOW);
        $this->assert_found('cm_hidden_sees', $this->person($hidden), finding::INFO);
        $context = context_module::instance($hidden->cmid);
        $DB->set_field('context', 'path', '/1/2/3/' . $context->id, ['id' => $context->id]);
        \context_helper::reset_caches();
        $this->assertNotNull($this->person($hidden)->get('cm_context'));
        $this->resetDebugging();
        \context_helper::build_all_paths(true);

        $DB->set_field('course_sections', 'sequence', '', ['course' => $this->course->id, 'section' => 0]);
        rebuild_course_cache((int)$this->course->id, true);
        $lost = $this->person($hidden);
        $this->resetDebugging();
        // Moodle may repair the order by itself while it reads the course.
        $this->assertTrue($lost->get('cm_lost') !== null || $lost->get('cm_hidden_sees') !== null);
    }

    /**
     * States of an assignment and what stays anonymous.
     */
    public function test_assignments(): void {
        global $DB;
        $this->make_course();
        $generator = $this->getDataGenerator();
        $online = ['course' => $this->course->id, 'assignsubmission_onlinetext_enabled' => 1];
        $offline = $generator->create_module('assign', ['course' => $this->course->id]);
        $this->assert_found('assign_offline', $this->person($offline), finding::INFO);
        foreach (['assign_submitted' => 0, 'assign_final' => 1] as $key => $drafts) {
            $assign = $generator->create_module('assign', $online + ['submissiondrafts' => $drafts]);
            $DB->insert_record('assign_submission', (object)['assignment' => $assign->id, 'userid' => $this->student->id,
                'timecreated' => 5, 'timemodified' => 5, 'timestarted' => null, 'status' => ASSIGN_SUBMISSION_STATUS_SUBMITTED,
                'groupid' => 0, 'attemptnumber' => 0, 'latest' => 1]);
            $this->assert_found($key, $this->person($assign), finding::INFO);
        }
        $teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $blind = $generator->create_module('assign', $online + ['blindmarking' => 1]);
        $result = $this->person_seen_by($teacher, $blind);
        $this->assertNotNull($result->get('grade_blind'));
        $this->assertNull($result->get('grade_none'));
    }

    /**
     * Forums with groups and without the right to start a discussion.
     */
    public function test_forums(): void {
        $this->make_course();
        $generator = $this->getDataGenerator();
        $forum = $generator->create_module('forum', ['course' => $this->course->id, 'groupmode' => SEPARATEGROUPS]);
        $group = $generator->create_group(['courseid' => $this->course->id]);
        groups_add_member($group->id, $this->student->id);
        $this->assert_found('forum_separate', $this->person($forum), finding::INFO);
        $this->permit('mod/forum:startdiscussion', CAP_PREVENT);
        $this->assert_found('forum_nostart', $this->person($forum));
    }

    /**
     * States of a grade.
     */
    public function test_grades(): void {
        global $DB;
        $this->make_course();
        $generator = $this->getDataGenerator();
        $assign = $generator->create_module('assign', ['course' => $this->course->id]);
        $item = \grade_item::fetch(['courseid' => $this->course->id, 'itemtype' => 'mod', 'iteminstance' => $assign->id]);
        $item->update_final_grade($this->student->id, 40, 'test');
        $this->assert_found('grade_ok', $this->person($assign), finding::OK);

        $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $this->student->id]);
        $grade->set_excluded(1);
        $this->assert_found('grade_excluded', $this->person($assign), finding::INFO);
        $item->set_hidden(time() + DAYSECS);
        $this->assert_found('grade_itemuntil', $this->person($assign));
        $this->assert_not_found('grade_itemuntil', $this->person($assign, time() + 2 * DAYSECS));

        $none = $generator->create_module('assign', ['course' => $this->course->id, 'grade' => 0]);
        $this->assert_found('grade_noitem', $this->person($none), finding::INFO);
        $this->permit('moodle/grade:view', CAP_PREVENT);
        $this->assert_found('grade_noview', $this->person($assign));

        // A teacher without the right to see hidden grades learns nothing about them.
        $teacher = $generator->create_and_enrol($this->course, 'teacher');
        $role = (int)$DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('moodle/grade:viewhidden', CAP_PROHIBIT, $role, context_course::instance($this->course->id)->id, true);
        $result = $this->person_seen_by($teacher, $assign);
        $this->assertNotNull($result->get('grade_protected'));
        $this->assertNull($result->get('grade_itemuntil'));

        $quiz = $generator->create_module('quiz', ['course' => $this->course->id, 'grade' => 10, 'sumgrades' => 1]);
        $DB->insert_record('quiz_attempts', (object)['quiz' => $quiz->id, 'userid' => $this->student->id, 'attempt' => 1,
            'uniqueid' => 990001, 'layout' => '1,0', 'currentpage' => 0, 'preview' => 0, 'state' => 'finished',
            'timestart' => 5, 'timefinish' => 6, 'timemodified' => 6, 'sumgrades' => 1]);
        $this->assert_found('grade_notsent', $this->person($quiz));
    }

    /**
     * States of completion.
     */
    public function test_completion(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/completion/criteria/completion_criteria_self.php');
        $this->make_course(['enablecompletion' => 1]);
        $generator = $this->getDataGenerator();
        $assign = $generator->create_module('assign', ['course' => $this->course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionusegrade' => 1, 'completionpassgrade' => 1,
            'gradepass' => 50]);
        $DB->insert_record('course_modules_completion', (object)['coursemoduleid' => $assign->cmid, 'userid' => $this->student->id,
            'completionstate' => COMPLETION_COMPLETE_FAIL, 'timemodified' => 5]);
        \cache::make('core', 'completion')->purge();
        $this->assert_found('completion_failed', $this->person($assign));

        // The rule "Passing grade or all attempts used" stays open although the attempts are used (MDL-79631).
        $quiz = $generator->create_module('quiz', ['course' => $this->course->id, 'grade' => 10, 'sumgrades' => 1,
            'attempts' => 1, 'gradepass' => 5, 'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionusegrade' => 1,
            'completionpassgrade' => 1, 'completionattemptsexhausted' => 1]);
        $this->assertSame('', (string)$this->assert_found('completion_open', $this->person($quiz))->bug);
        $DB->insert_record('quiz_attempts', (object)['quiz' => $quiz->id, 'userid' => $this->student->id, 'attempt' => 1,
            'uniqueid' => 990002, 'layout' => '1,0', 'currentpage' => 0, 'preview' => 0, 'state' => 'finished',
            'timestart' => 5, 'timefinish' => 6, 'timemodified' => 6, 'sumgrades' => 0]);
        $this->assertSame('MDL-79631', $this->assert_found('completion_open', $this->person($quiz))->bug);

        $teacher = $generator->create_and_enrol($this->course, 'teacher');
        $role = (int)$DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('report/progress:view', CAP_PROHIBIT, $role, context_course::instance($this->course->id)->id, true);
        $result = $this->person_seen_by($teacher, $assign);
        $this->assertNotNull($result->get('completion_protected'));
        $this->assertNull($result->get('completion_failed'));

        $data = (object)['id' => $this->course->id, 'criteria_self' => 1];
        (new \completion_criteria_self())->update_config($data);
        $criterion = $DB->get_record('course_completion_criteria', ['course' => $this->course->id], '*', MUST_EXIST);
        $DB->insert_record('course_completion_crit_compl', (object)['userid' => $this->student->id,
            'course' => $this->course->id, 'criteriaid' => $criterion->id, 'timecompleted' => 5]);
        $this->assert_found('completion_coursewaiting', $this->person());
        $DB->delete_records('course_completions', ['course' => $this->course->id]);
        $DB->insert_record('course_completions', (object)['userid' => $this->student->id, 'course' => $this->course->id,
            'timeenrolled' => 1, 'timestarted' => 2, 'timecompleted' => 5, 'reaggregate' => 0]);
        \cache::make('core', 'coursecompletion')->purge();
        $this->assert_found('completion_coursedone', $this->person(), finding::OK);

        $CFG->enablecompletion = 0;
        $this->assert_found('completion_siteoff', $this->person(), finding::INFO);
    }

    /**
     * Log: switched off, empty, not allowed.
     */
    public function test_history(): void {
        $this->make_course();
        set_config('enabled_stores', '', 'tool_log');
        get_log_manager(true);
        $this->assert_found('history_nolog', $this->person(null, 0, true), finding::INFO);
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        get_log_manager(true);
        $this->assert_found('history_none', $this->person(null, 0, true), finding::INFO);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $roles = array_keys(get_archetype_roles('editingteacher'));
        $context = context_course::instance($this->course->id);
        assign_capability('report/log:view', CAP_PROHIBIT, reset($roles), $context->id, true);
        $this->assertNotNull($this->person_seen_by($teacher, null, true)->get('history_protected'));
        set_config('enabled_stores', '', 'tool_log');
        get_log_manager(true);
    }

    /**
     * Emails.
     */
    public function test_messages(): void {
        global $CFG, $DB;
        $this->make_course();
        $this->change_student(['maildigest' => 1]);
        $this->assert_found('message_digest', $this->person(), finding::INFO);
        $this->change_student(['email' => 'nowhere']);
        $this->assert_found('message_noaddress', $this->person());
        $this->change_student(['email' => 'sam@example.com', 'auth' => 'nologin']);
        $this->assert_found('message_account', $this->person());
        $this->change_student(['auth' => 'manual']);
        $CFG->divertallemailsto = 'test@example.com';
        $this->assert_found('message_diverted', $this->person());
        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $this->course->id]);
        $DB->set_field('task_scheduled', 'disabled', 1, ['classname' => '\mod_forum\task\cron_task']);
        $this->assert_found('message_forumtask', $this->person($forum));
    }

    /**
     * Images and places of questions in quizzes.
     */
    public function test_questions(): void {
        global $CFG, $DB;
        $this->make_course();
        $generator = $this->getDataGenerator();
        $bank = $generator->get_plugin_generator('core_question');
        $make = fn() => $generator->create_module('quiz', ['course' => $this->course->id, 'grade' => 10]);
        $quiz = $make();
        $category = $bank->create_question_category(['contextid' => context_module::instance($quiz->cmid)->id]);
        $question = $bank->create_question('truefalse', null, ['category' => $category->id]);
        quiz_add_quiz_question($question->id, $quiz);
        $look = function (string $html) use ($DB, $question, $quiz): result {
            $DB->set_field('question', 'questiontext', $html, ['id' => $question->id]);
            \question_bank::notify_question_edited($question->id);
            return $this->content($quiz);
        };
        $result = $look('<img src="' . $CFG->wwwroot . '/draftfile.php/5/user/draft/123/a.png" alt="">');
        $this->assert_found('quizcheck_image_draft', $result, finding::WARNING);
        $result = $look('<img src="' . $CFG->wwwroot . '/brokenfile.php#/5/user/draft/123/a.png" alt="">');
        $this->assert_found('quizcheck_image_broken', $result, finding::WARNING);
        $file = get_file_storage()->create_file_from_string(['contextid' => $category->contextid, 'component' => 'question',
            'filearea' => 'questiontext', 'itemid' => $question->id, 'filepath' => '/', 'filename' => 'b.png'], 'picture b');
        $hash = $file->get_contenthash();
        unlink($CFG->dataroot . '/filedir/' . substr($hash, 0, 2) . '/' . substr($hash, 2, 2) . '/' . $hash);
        $result = $look('<img src="@@PLUGINFILE@@/b.png" alt="">');
        $this->assert_found('quizcheck_image_lost', $result, finding::WARNING);
        $url = $CFG->wwwroot;
        $CFG->wwwroot = str_replace('http:', 'https:', $url);
        $result = $look('<img src="http://example.com/a.png" alt="">');
        $this->assert_found('quizcheck_image_insecure', $result, finding::WARNING);
        $CFG->wwwroot = $url;
        $look('Text');

        $second = $make();
        quiz_add_quiz_question($question->id, $second);
        $this->assert_found('quizcheck_shared', $this->content($quiz), finding::INFO);
        $DB->set_field('question_references', 'version', 1, ['questionarea' => 'slot']);
        $bank->update_question($question, null, ['name' => 'Changed']);
        $this->assert_found('quizcheck_oldversion', $this->content($quiz), finding::INFO);
        $DB->set_field('question_categories', 'contextid', 999999999, ['id' => $category->id]);
        $this->assert_found('quizcheck_context', $this->content($quiz), finding::WARNING);

        $DB->insert_record('quizaccess_seb_quizsettings', (object)['quizid' => $second->id, 'cmid' => $second->cmid,
            'templateid' => 0, 'requiresafeexambrowser' => 1, 'expressionsallowed' => '', 'regexallowed' => '',
            'expressionsblocked' => '', 'regexblocked' => '', 'usermodified' => 2, 'timecreated' => 5, 'timemodified' => 5]);
        $this->assert_found('quiz_seb', $this->person($second), finding::INFO);
        $resource = $generator->create_module('resource', ['course' => $this->course->id]);
        get_file_storage()->delete_area_files(context_module::instance($resource->cmid)->id);
        $this->assert_found('files_nofile', $this->content($resource), finding::WARNING);
    }

    /**
     * A course that needs a plugin that is gone.
     */
    public function test_missing_module(): void {
        global $DB;
        $this->make_course();
        $id = $DB->insert_record('modules', (object)['name' => 'nothinghere', 'visible' => 1]);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $DB->set_field('course_modules', 'module', $id, ['id' => $page->cmid]);
        $subject = new subject(new viewer(), null, get_course($this->course->id));
        $result = (new inspector())->run(check::CONTENT, $subject);
        $this->resetDebugging();
        $this->assertSame(finding::WARNING, $result->get('content_noplugin')->status);
    }

    /**
     * Looks at the site.
     *
     * @return result
     */
    private function site(): result {
        $result = (new inspector())->run(check::SITE, new subject(new viewer()));
        $this->assertNull($result->get('checkfailed'));
        return $result;
    }

    /**
     * Every setting of the list is reported when it blocks or hides something, and only then.
     */
    public function test_settings(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->config_php_settings = [];
        foreach (settings::RULES as $name => $effect) {
            $CFG->$name = $effect === 'off' ? 1 : ($effect === 'on' ? 0 : '');
        }
        $this->assert_found('setting_none', $this->site(), finding::OK);
        foreach (settings::RULES as $name => $effect) {
            $harmless = $CFG->$name;
            $CFG->$name = ['off' => 0, 'on' => 1, 'set' => '7'][$effect];
            $result = $this->site();
            $this->assert_found('setting_' . $name, $result, finding::INFO);
            $this->assertCount(1, array_filter($result->findings, fn(finding $f) => str_starts_with($f->key, 'setting_')));
            $CFG->$name = $harmless;
        }
        set_config('forcelogin', 0);
        $CFG->config_php_settings = ['forcelogin' => 0, 'dbname' => 'secret'];
        $finding = $this->assert_found('setting_forced', $this->site(), finding::INFO);
        $this->assertSame(['forcelogin'], array_column($finding->steps, 'text'));
    }

    /**
     * Caches, waiting tasks, plugins and upgrades.
     */
    public function test_operation(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assert_found('data_deep', $this->site(), finding::INFO);
        $good = ['themedesignermode' => 0, 'cachejs' => 1, 'cachetemplates' => 1, 'langstringcache' => 1];
        foreach ($good as $name => $value) {
            $CFG->$name = $value;
        }
        $this->assert_found('cache_ok', $this->site(), finding::OK);
        $keys = ['cache_designer', 'cache_js', 'cache_templates', 'cache_strings'];
        foreach (array_combine($keys, array_keys($good)) as $key => $name) {
            $CFG->$name = 1 - $good[$name];
            $this->assert_found($key, $this->site(), finding::WARNING);
            $CFG->$name = $good[$name];
        }

        $task = ['component' => 'moodle', 'classname' => '\core\task\something', 'customdata' => '', 'blocking' => 0,
            'timecreated' => 5, 'nextruntime' => 5, 'faildelay' => 0];
        $DB->insert_record('task_adhoc', (object)$task);
        $this->assert_found('cron_adhocwaiting', $this->site(), finding::WARNING);
        $DB->insert_record('task_adhoc', (object)(['faildelay' => 60] + $task));
        $this->assert_found('cron_adhocfailing', $this->site(), finding::WARNING);
        $this->assert_not_found('data_migration', $this->site());
        $DB->insert_record('task_adhoc', (object)(['classname' => '\mod_qbank\task\transfer_questions'] + $task));
        $this->assertSame((int)$CFG->branch >= 500, $this->site()->get('data_migration') !== null);

        // The synchronisation with another system counts as soon as its method is in use.
        $where = ['classname' => '\enrol_cohort\task\enrol_cohort_sync'];
        $DB->set_field('task_scheduled', 'lastruntime', time());
        $DB->set_field('task_scheduled', 'faildelay', 0);
        $this->assert_not_found('cron_task', $this->site());
        $DB->set_field('task_scheduled', 'faildelay', 60, $where);
        $this->assert_found('cron_task', $this->site(), finding::WARNING);

        set_config('version', 2020010100, 'local_nothinghere');
        \core_plugin_manager::reset_caches();
        $this->assert_found('data_plugins', $this->site(), finding::WARNING);
        set_config('allversionshash', 'different');
        $this->assert_found('data_upgrade', $this->site(), finding::WARNING);
        \core_plugin_manager::reset_caches();
    }
}

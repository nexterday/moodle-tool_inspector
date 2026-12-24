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
use stdClass;
use tool_inspector\local\check;
use tool_inspector\local\check_base;
use tool_inspector\local\finding;
use tool_inspector\local\subject;
use tool_inspector\local\util\context_health;
use tool_inspector\local\util\permission_explainer;

/**
 * Lists every path into a course, open or closed, and explains why somebody is in or out.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class enrolment extends check_base {
    /** @var bool Part of the quick check for classes. */
    protected const COREACCESS = true;

    #[\Override]
    public function applies(string $scope, subject $subject): bool {
        return $scope === check::PERSON && $subject->course !== null;
    }

    #[\Override]
    public function run(subject $subject): array {
        $context = context_course::instance((int)$subject->course->id);
        $findings = [];
        if (context_health::is_damaged($context)) {
            $findings[] = $this->warning('enrol_context')->bug('MDL-72574')->evidence('context.path', $context->path)
                ->sensitive();
        }
        $enrolments = $this->enrolments($subject);
        $open = array_filter($enrolments, fn(stdClass $e) => $e->problem === null);
        $viewing = $this->viewing($subject, $context);
        $guest = self::open_to_guests($subject);
        foreach ($open as $enrolment) {
            $findings[] = $this->path($enrolment);
            if ($enrolment->pluginoff) {
                // Moodle asks for the state of the enrolment, not for the state of the plugin.
                $findings[] = $this->info('enrol_plugin', $enrolment->label)->evidence('enrol.enrol', $enrolment->enrol)
                    ->fix('/admin/settings.php?section=manageenrols', get_string('fix_enrolplugins', 'tool_inspector'));
            }
        }
        $findings = array_merge($findings, $viewing);
        foreach ($enrolments as $enrolment) {
            if ($enrolment->problem !== null) {
                $findings[] = $this->closed($subject, $enrolment, !$open && !$viewing && !$guest);
            }
        }
        if (!$enrolments && !$viewing) {
            $finding = $guest ? $this->info('enrol_asguest') : $this->block('enrol_none');
            $findings[] = $this->fix_course($finding, $subject, '/user/index.php', 'fix_participants', 'enrol/manual:enrol');
        }
        if ($open) {
            $findings = array_merge($findings, $this->roles($subject, $context), $this->groups($subject, $context));
        }
        return array_merge($findings, $this->course_state($subject, $context), $this->guests($subject));
    }

    /**
     * All enrolments of the person in the course, with the reason why one does not count.
     *
     * @param subject $subject person, course and activity
     * @return stdClass[]
     */
    private function enrolments(subject $subject): array {
        global $DB;
        $sql = "SELECT ue.id, ue.status, ue.timestart, ue.timeend, ue.timecreated, e.enrol, e.status AS estatus,
                       e.name, e.id AS enrolid
                  FROM {user_enrolments} ue
                  JOIN {enrol} e ON e.id = ue.enrolid
                 WHERE e.courseid = ? AND ue.userid = ?
              ORDER BY e.sortorder, ue.id";
        $records = $DB->get_records_sql($sql, [$subject->course->id, $subject->user->id]);
        $enabled = enrol_get_plugins(true);
        foreach ($records as $record) {
            $plugin = enrol_get_plugin($record->enrol);
            $instance = (object)['id' => $record->enrolid, 'enrol' => $record->enrol, 'name' => $record->name,
                'courseid' => $subject->course->id];
            $record->label = $record->name ? $this->name($record->name) : ($plugin
                ? get_string('pluginname', 'enrol_' . $record->enrol) : $instance->enrol);
            $record->pluginoff = !isset($enabled[$record->enrol]);
            $record->problem = $this->problem($record, $subject->time);
        }
        return $records;
    }

    /**
     * Why an enrolment does not count.
     *
     * @param stdClass $record the enrolment
     * @param int $time moment to check
     * @return string|null
     */
    private function problem(stdClass $record, int $time): ?string {
        $problems = [
            'enrol_instance' => (int)$record->estatus !== ENROL_INSTANCE_ENABLED,
            'enrol_suspended' => (int)$record->status !== ENROL_USER_ACTIVE,
            'enrol_future' => $record->timestart > $time,
            'enrol_ended' => $record->timeend > 0 && $record->timeend <= $time,
        ];
        foreach ($problems as $problem => $applies) {
            if ($applies) {
                return $problem;
            }
        }
        return null;
    }

    /**
     * An enrolment that gives access.
     *
     * @param stdClass $enrolment the enrolment
     * @return finding
     */
    private function path(stdClass $enrolment): finding {
        $a = ['method' => $enrolment->label, 'until' => $this->date($enrolment->timeend)];
        $finding = $this->info($enrolment->timeend ? 'enrol_path_until' : 'enrol_path', $a);
        return $finding->evidence('user_enrolments.id', $enrolment->id)->evidence('enrol.enrol', $enrolment->enrol);
    }

    /**
     * An enrolment that does not give access.
     *
     * @param subject $subject person, course and activity
     * @param stdClass $enrolment the enrolment
     * @param bool $decisive whether there is no other path
     * @return finding
     */
    private function closed(subject $subject, stdClass $enrolment, bool $decisive): finding {
        $time = $enrolment->problem === 'enrol_future' ? $enrolment->timestart : $enrolment->timeend;
        $a = ['method' => $enrolment->label, 'date' => $this->date($time)];
        $finding = $this->make($decisive ? finding::BLOCK : finding::OK, $enrolment->problem, $a);
        $finding->evidence('user_enrolments.id', $enrolment->id)->evidence('user_enrolments.status', $enrolment->status)
            ->evidence('enrol.status', $enrolment->estatus);
        if ($enrolment->problem === 'enrol_instance') {
            return $this->fix_course(
                $finding,
                $subject,
                '/enrol/instances.php',
                'fix_enrolmethods',
                'moodle/course:enrolconfig'
            );
        }
        return $this->fix_course($finding, $subject, '/user/index.php', 'fix_participants', 'moodle/course:enrolreview');
    }

    /**
     * Access without enrolment through a role in the course, a category or the site.
     *
     * @param subject $subject person, course and activity
     * @param context_course $context the course
     * @return finding[]
     */
    private function viewing(subject $subject, context_course $context): array {
        if (!is_viewing($context, $subject->user->id)) {
            return [];
        }
        if (is_siteadmin($subject->user->id)) {
            return [$this->info('enrol_admin')->sensitive()];
        }
        $finding = $this->info('enrol_role');
        $permission = permission_explainer::explain('moodle/course:view', $context, (int)$subject->user->id);
        if (has_capability('moodle/role:review', $context)) {
            $finding->steps = $permission->steps;
        }
        $finding->evidence('capability', 'moodle/course:view');
        return [$this->fix_course($finding, $subject, '/admin/roles/assign.php', 'fix_roles', 'moodle/role:assign', 'courseid')];
    }

    /**
     * An enrolment without a role: the person is in, but may do nothing.
     *
     * @param subject $subject person, course and activity
     * @param context_course $context the course
     * @return finding[]
     */
    private function roles(subject $subject, context_course $context): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($context->get_parent_context_ids(true));
        $params[] = $subject->user->id;
        if ($DB->record_exists_select('role_assignments', "contextid $insql AND userid = ?", $params)) {
            return [];
        }
        $finding = $this->warning('enrol_norole');
        return [$this->fix_course($finding, $subject, '/user/index.php', 'fix_participants', 'moodle/role:assign')];
    }

    /**
     * With separate groups, somebody in no group sees nobody else. Lists and reports then look empty.
     *
     * @param subject $subject person and course
     * @param context_course $context the course
     * @return finding[]
     */
    private function groups(subject $subject, context_course $context): array {
        $mode = $subject->cm ? groups_get_activity_groupmode($subject->cm, $subject->course)
            : groups_get_course_groupmode($subject->course);
        $userid = (int)$subject->user->id;
        if (
            (int)$mode !== SEPARATEGROUPS || has_capability('moodle/site:accessallgroups', $context, $userid)
            || groups_get_all_groups((int)$subject->course->id, $userid)
        ) {
            return [];
        }
        $finding = $this->info('enrol_nogroup')->evidence('groupmode', $mode);
        return [$this->fix_course($finding, $subject, '/group/index.php', 'fix_groups', 'moodle/course:managegroups')];
    }

    /**
     * The course itself: hidden, over, or hidden by the person.
     *
     * @param subject $subject person, course and activity
     * @param context_course $context the course
     * @return finding[]
     */
    private function course_state(subject $subject, context_course $context): array {
        $course = $subject->course;
        $user = $subject->user;
        $findings = [];
        if (!$course->visible) {
            $sees = has_capability('moodle/course:viewhiddencourses', $context, $user);
            $category = \core_course_category::get((int)$course->category, IGNORE_MISSING, true);
            $key = $category && !$category->visible ? 'course_hiddencategory' : 'course_hidden';
            $finding = $sees ? $this->info('course_hidden_sees') : $this->block($key);
            $finding->evidence('course.visible', $course->visible)->evidence('course.visibleold', $course->visibleold);
            $findings[] = $this->fix_course($finding, $subject, '/course/edit.php', 'fix_course', 'moodle/course:update');
        }
        if ($course->enddate && $course->enddate < $subject->time) {
            $findings[] = $this->info('course_past', $this->date($course->enddate))->evidence('course.enddate', $course->enddate);
        }
        if (get_user_preferences('block_myoverview_hidden_course_' . $course->id, 0, $user)) {
            $findings[] = $this->info('course_userhidden');
        }
        return $findings;
    }

    /**
     * Whether everybody can look into the course without an enrolment and without a password.
     *
     * @param subject $subject person and course
     * @return bool
     */
    public static function open_to_guests(subject $subject): bool {
        $context = context_course::instance((int)$subject->course->id);
        if (!$subject->course->visible && !has_capability('moodle/course:viewhiddencourses', $context, $subject->user)) {
            return false;
        }
        foreach (enrol_get_instances((int)$subject->course->id, true) as $instance) {
            if ($instance->enrol === 'guest' && (string)$instance->password === '') {
                return true;
            }
        }
        return false;
    }

    /**
     * Guest access, which lets everybody in without an enrolment.
     *
     * @param subject $subject person, course and activity
     * @return finding[]
     */
    private function guests(subject $subject): array {
        $findings = [];
        foreach (enrol_get_instances((int)$subject->course->id, true) as $instance) {
            if ($instance->enrol === 'guest') {
                $findings[] = $this->info($instance->password ? 'enrol_guestkey' : 'enrol_guest');
            }
        }
        return $findings;
    }
}

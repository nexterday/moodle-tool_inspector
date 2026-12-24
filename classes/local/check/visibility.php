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
use moodle_url;
use tool_inspector\local\check;
use tool_inspector\local\check_base;
use tool_inspector\local\finding;
use tool_inspector\local\subject;
use tool_inspector\local\util\context_health;
use tool_inspector\local\util\permission_explainer;

/**
 * Checks whether an activity exists, is shown, and may be seen with the roles of the person.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class visibility extends check_base {
    /** @var bool Part of the quick check for classes. */
    protected const COREACCESS = true;

    #[\Override]
    public function applies(string $scope, subject $subject): bool {
        return $scope === check::PERSON && $subject->cmid > 0;
    }

    #[\Override]
    public function run(subject $subject): array {
        if (!$subject->cm) {
            return [$this->missing($subject)];
        }
        $cm = $subject->cm;
        $context = context_module::instance((int)$cm->id);
        $findings = [];
        if ($cm->deletioninprogress) {
            $findings[] = $this->block('cm_deleting')->evidence('course_modules.deletioninprogress', 1);
        }
        if (context_health::is_damaged($context)) {
            $findings[] = $this->warning('cm_context')->bug('MDL-72574')->evidence('context.path', $context->path);
        }
        $findings = array_merge($findings, $this->hidden($subject, $context), $this->view_permission($subject, $context));
        if (!$cm->visibleoncoursepage) {
            $findings[] = $this->fix_activity($this->info('cm_stealth')->evidence('visibleoncoursepage', 0), $subject);
        }
        $findings = $findings ?: [$this->ok('cm_visible')];
        if ($subject->viewer->can('moodle/user:loginas', $context)) {
            $findings[] = $this->hint('cm_loginas')->bug('MDL-66486');
        }
        return $findings;
    }

    /**
     * The activity is not in the course as Moodle builds it.
     *
     * @param subject $subject person, course and activity
     * @return finding
     */
    private function missing(subject $subject): finding {
        global $DB;
        $sql = "SELECT cm.id, cm.course, m.name, m.visible
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module
                 WHERE cm.id = ?";
        $record = $DB->get_record_sql($sql, [$subject->cmid]);
        if (!$record || (int)$record->course !== (int)$subject->course->id) {
            return $this->block('cm_none')->evidence('course_modules.id', $subject->cmid);
        }
        if (!$record->visible) {
            return $this->block('cm_moduleoff', $record->name)->evidence('modules.visible', 0)
                ->fix('/admin/modules.php', get_string('fix_modules', 'tool_inspector'));
        }
        return $this->block('cm_lost')->evidence('course_modules.id', $subject->cmid);
    }

    /**
     * Hidden activity or section.
     *
     * @param subject $subject person, course and activity
     * @param context_module $context the activity
     * @return finding[]
     */
    private function hidden(subject $subject, context_module $context): array {
        $cm = $subject->cm;
        $section = $cm->get_section_info();
        $findings = [];
        if (!$cm->visible) {
            $sees = has_capability('moodle/course:viewhiddenactivities', $context, $subject->user);
            $bysection = !$section->visible;
            $finding = $sees ? $this->info('cm_hidden_sees') : $this->block($bysection ? 'section_hidden' : 'cm_hidden');
            $finding->evidence('course_modules.visible', $cm->visible)->evidence('course_sections.visible', $section->visible);
            if ($bysection) {
                $finding->fix(
                    new moodle_url('/course/view.php', ['id' => $subject->course->id], 'section-' . $section->section),
                    get_string('fix_section', 'tool_inspector'),
                    'moodle/course:sectionvisibility',
                    context_course::instance((int)$subject->course->id)
                );
            } else {
                $this->fix_activity($finding, $subject);
            }
            $findings[] = $finding;
        } else if (!$section->uservisible && $cm->uservisible) {
            // The activity opens through its address, but its place on the course page is not shown.
            $findings[] = $this->warning($section->is_orphan() ? 'section_orphan' : 'section_notshown')
                ->evidence('course_sections.id', $section->id);
        }
        return $findings;
    }

    /**
     * Permission to view this kind of activity. Without it Moodle hides the activity and says nothing.
     *
     * @param subject $subject person, course and activity
     * @param context_module $context the activity
     * @return finding[]
     */
    private function view_permission(subject $subject, context_module $context): array {
        if (!$subject->cm->is_user_access_restricted_by_capability()) {
            return [];
        }
        $capability = 'mod/' . $subject->cm->modname . ':view';
        $finding = $this->block('cm_noview', $capability)->evidence('capability', $capability);
        if (has_capability('moodle/role:review', $context)) {
            $finding->steps = permission_explainer::explain($capability, $context, (int)$subject->user->id)->steps;
        }
        return [$finding->fix(
            new moodle_url('/admin/roles/permissions.php', ['contextid' => $context->id, 'capability' => $capability]),
            get_string('fix_permissions', 'tool_inspector'),
            'moodle/role:override',
            $context
        )];
    }
}

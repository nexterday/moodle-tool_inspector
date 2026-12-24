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

use cm_info;
use context_course;
use context_module;
use core_availability\info_module;
use core_availability\info_section;
use moodle_url;
use section_info;
use tool_inspector\local\check;
use tool_inspector\local\check_base;
use tool_inspector\local\finding;
use tool_inspector\local\subject;
use tool_inspector\local\util\restriction_explainer;

/**
 * Explains restrictions of the activity and of its section, condition by condition.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class restriction extends check_base {
    /** @var bool Part of the quick check for classes. */
    protected const COREACCESS = true;

    #[\Override]
    public function applies(string $scope, subject $subject): bool {
        global $CFG;
        return $scope === check::PERSON && $subject->cm !== null && !empty($CFG->enableavailability);
    }

    #[\Override]
    public function run(subject $subject): array {
        $findings = $this->activity($subject, $subject->cm, 'restrict_cm');
        $section = $subject->cm->get_section_info();
        $findings = array_merge($findings, $this->section($subject, $section));
        $delegate = $section->is_delegated() ? $section->get_component_instance() : null;
        if ($delegate instanceof \core_courseformat\sectiondelegatemodule && $delegate->get_cm()) {
            // A subsection is an activity itself and lies in another section.
            $parent = $subject->cm->get_modinfo()->cms[$delegate->get_cm()->id] ?? null;
            if ($parent) {
                $findings = array_merge(
                    $findings,
                    $this->activity($subject, $parent, 'restrict_section'),
                    $this->section($subject, $parent->get_section_info())
                );
            }
        }
        return $findings ?: [$this->ok('restrict_none')];
    }

    /**
     * Restrictions of an activity.
     *
     * @param subject $subject person, course and activity
     * @param cm_info $cm the activity
     * @param string $key name of the finding
     * @return finding[]
     */
    private function activity(subject $subject, cm_info $cm, string $key): array {
        if ((string)$cm->availability === '') {
            return [];
        }
        $context = context_module::instance((int)$cm->id);
        $explainer = new restriction_explainer(new info_module($cm), $subject);
        $finding = $this->explain($subject, $explainer, (string)$cm->availability, $key, $context);
        $finding->fix(
            new moodle_url('/course/modedit.php', ['update' => $cm->id], 'id_availabilityconditionsheader'),
            get_string('fix_restrictions', 'tool_inspector'),
            'moodle/course:manageactivities',
            $context
        );
        return $this->with_unknown($finding, $explainer, $key);
    }

    /**
     * Restrictions of a section.
     *
     * @param subject $subject person, course and activity
     * @param section_info $section the section
     * @return finding[]
     */
    private function section(subject $subject, section_info $section): array {
        if ((string)$section->availability === '') {
            return [];
        }
        $context = context_course::instance((int)$subject->course->id);
        $key = 'restrict_section';
        $explainer = new restriction_explainer(new info_section($section), $subject);
        $finding = $this->explain($subject, $explainer, (string)$section->availability, $key, $context);
        $finding->fix(
            new moodle_url('/course/editsection.php', ['id' => $section->id]),
            get_string('fix_restrictions', 'tool_inspector'),
            'moodle/course:update',
            $context
        );
        return $this->with_unknown($finding, $explainer, $key);
    }

    /**
     * Adds a warning when Moodle ignores a condition, because more people get in than somebody planned.
     *
     * @param finding $finding the finding about the restrictions
     * @param restriction_explainer $explainer the explainer
     * @param string $key name of the finding
     * @return finding[]
     */
    private function with_unknown(finding $finding, restriction_explainer $explainer, string $key): array {
        if (!$explainer->unknown) {
            return [$finding];
        }
        $warning = $this->warning($key . '_unknown');
        $warning->evidence = $finding->evidence;
        $warning->fixurl = $finding->fixurl;
        $warning->fixlabel = $finding->fixlabel;
        $warning->canfix = $finding->canfix;
        return [$finding, $warning];
    }

    /**
     * Turns the evaluated restrictions into a finding.
     *
     * @param subject $subject person, course and activity
     * @param restriction_explainer $explainer the explainer
     * @param string $json stored restrictions
     * @param string $key name of the finding
     * @param \context $context where the restrictions belong
     * @return finding
     */
    private function explain(
        subject $subject,
        restriction_explainer $explainer,
        string $json,
        string $key,
        \context $context
    ): finding {
        $passes = $explainer->evaluate($json);
        $ignores = has_capability('moodle/course:ignoreavailabilityrestrictions', $context, $subject->user);
        if ($passes) {
            $finding = $this->ok($key . '_ok');
        } else if ($ignores) {
            $finding = $this->info($key . '_ignored');
        } else {
            $reasons = $this->reasons($subject, $explainer);
            // A restriction that is hidden on purpose stays hidden in the reply as well.
            $told = $explainer->silent ? get_string('t_acondition', 'tool_inspector') : $reasons;
            $finding = $this->block($explainer->damaged ? $key . '_damaged' : $key, $told);
            $finding->detail = $reasons;
            if ($explainer->silent) {
                $finding->step(null, get_string('t_silent', 'tool_inspector'));
            }
            $this->completion_bug($subject, $explainer, $finding);
        }
        $finding->evidence('availability', $json);
        $protected = array_filter($explainer->steps, fn(array $step) => $this->is_protected($subject, $step));
        foreach ($explainer->steps as $i => $step) {
            if (isset($protected[$i])) {
                $finding->step(null, get_string('t_protected', 'tool_inspector'), $step['level']);
            } else {
                // The result of a group would give away the result of the condition inside.
                $finding->step($protected && $step['type'] === '' ? null : $step['ok'], $step['text'], $step['level']);
            }
        }
        return $finding;
    }

    /**
     * Whether a condition is about data the person looking may not see.
     *
     * @param subject $subject person, course and activity
     * @param array $step the condition
     * @return bool
     */
    private function is_protected(subject $subject, array $step): bool {
        global $DB;
        $needed = [
            'grade' => 'moodle/grade:viewall',
            'profile' => 'moodle/course:viewhiddenuserfields',
            'completion' => 'report/progress:view',
            'group' => 'moodle/course:viewhiddengroups',
            'grouping' => 'moodle/course:viewhiddengroups',
        ][$step['type']] ?? null;
        if (!$needed || $subject->viewer->can($needed, context_course::instance((int)$subject->course->id))) {
            return false;
        }
        $id = (int)($step['structure']->id ?? 0);
        return match ($step['type']) {
            // Only groups that hide their members need protection.
            'group' => $DB->record_exists_select('groups', 'id = ? AND visibility <> 0', [$id]),
            'grouping' => $DB->record_exists_sql(
                'SELECT 1
                   FROM {groupings_groups} gg
                   JOIN {groups} g ON g.id = gg.groupid
                  WHERE gg.groupingid = ? AND g.visibility <> 0',
                [$id]
            ),
            default => true,
        };
    }

    /**
     * Short list of the conditions that failed, for the person concerned.
     *
     * @param subject $subject person, course and activity
     * @param restriction_explainer $explainer the explainer
     * @return string
     */
    private function reasons(subject $subject, restriction_explainer $explainer): string {
        $texts = [];
        foreach ($explainer->steps as $step) {
            $told = $step['ok'] === false && !in_array($step['type'], ['', 'grade', 'profile'], true);
            if ($told && !$this->is_protected($subject, $step)) {
                $texts[] = rtrim($step['text'], '. ');
            }
        }
        return implode('; ', array_slice($texts, 0, 3)) ?: get_string('t_acondition', 'tool_inspector');
    }

    /**
     * Recognises that a failing grade keeps the next activity locked although the first one looks finished.
     *
     * @param subject $subject person, course and activity
     * @param restriction_explainer $explainer the explainer
     * @param finding $finding the finding
     */
    private function completion_bug(subject $subject, restriction_explainer $explainer, finding $finding): void {
        global $DB;
        $context = context_course::instance((int)$subject->course->id);
        if (!$subject->viewer->can('moodle/grade:viewall', $context) || !$subject->viewer->can('report/progress:view', $context)) {
            return;
        }
        foreach ($explainer->steps as $step) {
            if ($step['type'] !== 'completion' || $step['ok'] !== false || (int)$step['structure']->e !== COMPLETION_COMPLETE) {
                continue;
            }
            $state = $DB->get_field('course_modules_completion', 'completionstate', [
                'coursemoduleid' => (int)$step['structure']->cm,
                'userid' => $subject->user->id,
            ]);
            if ($state !== false && (int)$state === COMPLETION_COMPLETE_FAIL) {
                $finding->step(null, get_string('t_failedgrade', 'tool_inspector'));
                $finding->bug('MDL-75582')->evidence('completionstate', $state);
            }
        }
    }
}

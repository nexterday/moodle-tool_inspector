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
use stdClass;
use tool_inspector\local\check_base;
use tool_inspector\local\check;
use tool_inspector\local\finding;
use tool_inspector\local\subject;
use tool_inspector\local\util\context_health;

/**
 * Finds activities and sections that no longer fit together.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class structure extends check_base {
    /** @var string Scope of the check. */
    protected const SCOPE = check::CONTENT;
    /** @var string Topic of the findings. */
    protected const TOPIC = finding::CONTENT;

    #[\Override]
    public function applies(string $scope, subject $subject): bool {
        return $scope === check::CONTENT && $subject->course !== null;
    }

    #[\Override]
    public function run(subject $subject): array {
        global $DB;
        $courseid = (int)$subject->course->id;
        $sql = "SELECT cm.id, cm.section, cm.instance, cm.availability, cm.deletioninprogress, m.name, m.visible
                  FROM {course_modules} cm
             LEFT JOIN {modules} m ON m.id = cm.module
                 WHERE cm.course = ?
              ORDER BY cm.id";
        $modules = $DB->get_records_sql($sql, [$courseid]);
        $sections = $DB->get_records('course_sections', ['course' => $courseid], 'section', 'id, section, sequence, availability');
        $findings = [];
        if (context_health::is_damaged(context_course::instance($courseid))) {
            $findings[] = $this->warning('content_context')->bug('MDL-72574');
        }
        $findings = array_merge(
            $findings,
            $this->sequences($modules, $sections),
            $this->instances($modules),
            $this->contexts($modules),
            $this->conditions($subject, $modules, $sections)
        );
        return $findings ?: [$this->ok('content_structure_ok', count($modules))];
    }

    /**
     * Compares the order stored in the sections with the activities.
     *
     * @param stdClass[] $modules activities
     * @param stdClass[] $sections sections
     * @return finding[]
     */
    private function sequences(array $modules, array $sections): array {
        $listed = [];
        $problems = ['content_ghost' => [], 'content_twice' => [], 'content_wrongsection' => [], 'content_unlisted' => []];
        foreach ($sections as $section) {
            foreach (array_filter(explode(',', (string)$section->sequence)) as $id) {
                $id = (int)$id;
                if (!isset($modules[$id])) {
                    $problems['content_ghost'][] = $id;
                } else if (isset($listed[$id])) {
                    $problems['content_twice'][] = $id;
                } else if ((int)$modules[$id]->section !== (int)$section->id) {
                    $problems['content_wrongsection'][] = $id;
                }
                $listed[$id] = true;
            }
        }
        $problems['content_unlisted'] = array_keys(array_diff_key($modules, $listed));
        $findings = [];
        foreach (array_filter($problems) as $key => $ids) {
            $findings[] = $this->warning($key, count($ids))->evidence('course_modules.id', implode(', ', array_slice($ids, 0, 20)))
                ->step(null, get_string('script_sequence', 'tool_inspector'));
        }
        return $findings;
    }

    /**
     * Activities whose own data or plugin is gone.
     *
     * @param stdClass[] $modules activities
     * @return finding[]
     */
    private function instances(array $modules): array {
        global $DB;
        $byname = [];
        foreach ($modules as $module) {
            if (!$module->deletioninprogress) {
                $byname[(string)$module->name][(int)$module->instance] = (int)$module->id;
            }
        }
        $findings = [];
        foreach ($byname as $name => $instances) {
            if ($name === '' || !\core_component::get_plugin_directory('mod', $name)) {
                $findings[] = $this->warning('content_noplugin', ['name' => $name ?: '?', 'count' => count($instances)]);
                continue;
            }
            foreach (array_chunk($instances, 500, true) as $chunk) {
                [$insql, $params] = $DB->get_in_or_equal(array_keys($chunk));
                $found = $DB->get_records_select_menu($name, "id $insql", $params, '', 'id, id AS same');
                $lost = array_diff_key($chunk, $found);
                if ($lost) {
                    $findings[] = $this->warning('content_noinstance', ['name' => $name, 'count' => count($lost)])
                        ->evidence('course_modules.id', implode(', ', array_slice($lost, 0, 20)));
                }
            }
        }
        $stuck = array_filter($modules, fn(stdClass $m) => (bool)$m->deletioninprogress);
        if ($stuck) {
            $findings[] = $this->warning('content_deleting', count($stuck))
                ->evidence('course_modules.id', implode(', ', array_slice(array_keys($stuck), 0, 20)))
                ->fix('/admin/tool/task/adhoctasks.php', get_string('fix_tasks', 'tool_inspector'));
        }
        return $findings;
    }

    /**
     * Activities without a context or with a damaged one.
     *
     * @param stdClass[] $modules activities
     * @return finding[]
     */
    private function contexts(array $modules): array {
        global $DB;
        if (!$modules) {
            return [];
        }
        $damaged = [];
        foreach (array_chunk(array_keys($modules), 500) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            $sql = "SELECT cm.id, ctx.id AS ctxid, ctx.path, ctx.depth, parent.path AS parentpath
                      FROM {course_modules} cm
                 LEFT JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = " . CONTEXT_MODULE . "
                 LEFT JOIN {context} parent ON parent.contextlevel = " . CONTEXT_COURSE . " AND parent.instanceid = cm.course
                     WHERE cm.id $insql";
            foreach ($DB->get_records_sql($sql, $params) as $record) {
                $expected = $record->parentpath . '/' . $record->ctxid;
                // An activity without a context is normal until somebody opens it for the first time.
                if ($record->ctxid && $record->path !== null && $record->path !== $expected) {
                    $damaged[] = $record->id;
                }
            }
        }
        if (!$damaged) {
            return [];
        }
        return [$this->warning('content_cmcontext', count($damaged))->bug('MDL-72574')
            ->evidence('course_modules.id', implode(', ', array_slice($damaged, 0, 20)))];
    }

    /**
     * Restrictions that can never be fulfilled, because they point to something that is gone.
     *
     * @param subject $subject person, course and activity
     * @param stdClass[] $modules activities
     * @param stdClass[] $sections sections
     * @return finding[]
     */
    private function conditions(subject $subject, array $modules, array $sections): array {
        global $DB;
        $exists = [
            'completion' => array_map(fn(stdClass $m) => (bool)$m->id, $modules),
            'group' => $DB->get_records_menu('groups', ['courseid' => $subject->course->id], '', 'id, id AS same'),
            'grouping' => $DB->get_records_menu('groupings', ['courseid' => $subject->course->id], '', 'id, id AS same'),
            'grade' => $DB->get_records_menu('grade_items', ['courseid' => $subject->course->id], '', 'id, id AS same'),
        ];
        $enabled = \core_plugin_manager::instance()->get_enabled_plugins('availability');
        $findings = [];
        foreach ([$modules, $sections] as $index => $records) {
            foreach ($records as $record) {
                $structure = json_decode((string)$record->availability);
                if (!$structure) {
                    continue;
                }
                $broken = $this->broken($structure, $exists, $enabled);
                if ($broken) {
                    $finding = $this->warning($broken, $this->label($subject, $record, $index === 0));
                    $findings[] = $finding->evidence('availability', (string)$record->availability);
                }
            }
        }
        return $findings;
    }

    /**
     * Name of an activity or section.
     *
     * @param subject $subject person, course and activity
     * @param stdClass $record the activity or section
     * @param bool $ismodule whether it is an activity
     * @return string
     */
    private function label(subject $subject, stdClass $record, bool $ismodule): string {
        $modinfo = get_fast_modinfo($subject->course);
        if ($ismodule) {
            $cm = $modinfo->cms[$record->id] ?? null;
            return $cm ? $this->name($cm->name, context_module::instance((int)$cm->id)) : (string)$record->id;
        }
        $section = $modinfo->get_section_info((int)$record->section);
        return $section ? $this->name(get_section_name($subject->course, $section)) : (string)$record->section;
    }

    /**
     * Searches a tree of conditions for one that points to nothing.
     *
     * @param stdClass $structure stored conditions
     * @param array[] $exists existing ids by type of condition
     * @param string[] $enabled plugins that are switched on
     * @return string|null name of the finding
     */
    private function broken(stdClass $structure, array $exists, array $enabled): ?string {
        foreach ($structure->c ?? [] as $child) {
            if (!isset($child->type)) {
                $broken = $this->broken($child, $exists, $enabled);
                if ($broken) {
                    return $broken;
                }
                continue;
            }
            if (!isset($enabled[$child->type])) {
                return 'content_conditiontype';
            }
            $id = (int)($child->id ?? $child->cm ?? 0);
            // Values below one mean "any group" or "the previous activity".
            if ($id > 0 && isset($exists[$child->type]) && !isset($exists[$child->type][$id])) {
                return 'content_condition';
            }
        }
        return null;
    }
}

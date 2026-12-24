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

use tool_inspector\local\check;
use tool_inspector\local\check_base;
use tool_inspector\local\finding;
use tool_inspector\local\subject;

/**
 * Looks for damaged data on the whole site. The slow part runs only on request.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class site_data extends check_base {
    /** @var string Scope of the check. */
    protected const SCOPE = check::SITE;
    /** @var string Topic of the findings. */
    protected const TOPIC = finding::SITE;
    /** @var int Largest number of examples and of set references that are read. */
    private const LIMIT = 20000;

    #[\Override]
    public function run(subject $subject): array {
        $findings = array_merge($this->plugins(), $this->migration());
        if ($subject->deep) {
            $findings = array_merge($findings, $this->contexts(), $this->questions(), $this->events());
        } else {
            $findings[] = $this->info('data_deep');
        }
        if (!array_filter($findings, fn(finding $f) => $f->status === finding::WARNING)) {
            array_unshift($findings, $this->ok('data_ok'));
        }
        return $findings;
    }

    /**
     * Plugins without files, and an upgrade that was not finished.
     *
     * @return finding[]
     */
    private function plugins(): array {
        $findings = [];
        $missing = [];
        foreach (\core_plugin_manager::instance()->get_plugins() as $plugins) {
            foreach ($plugins as $plugin) {
                if ($plugin->get_status() === \core_plugin_manager::PLUGIN_STATUS_MISSING) {
                    $missing[] = $plugin->component;
                }
            }
        }
        if ($missing) {
            $findings[] = $this->warning('data_plugins', implode(', ', array_slice($missing, 0, 20)))
                ->fix('/admin/plugins.php', get_string('fix_plugins', 'tool_inspector'));
        }
        if (moodle_needs_upgrading()) {
            $findings[] = $this->warning('data_upgrade')->fix('/admin/index.php', get_string('fix_upgrade', 'tool_inspector'));
        }
        return $findings;
    }

    /**
     * Move of questions into question bank activities since Moodle 5.0.
     *
     * @return finding[]
     */
    private function migration(): array {
        global $CFG, $DB;
        if ((int)$CFG->branch < 500) {
            return [];
        }
        $where = $DB->sql_like('classname', ':name');
        $count = $DB->count_records_select('task_adhoc', $where, ['name' => '%mod_qbank%task%transfer_question%']);
        if (!$count) {
            return [];
        }
        return [$this->warning('data_migration', $count)->bug('MDL-86259')
            ->fix('/admin/tool/task/adhoctasks.php', get_string('fix_tasks', 'tool_inspector'))];
    }

    /**
     * Contexts of courses and categories whose path does not fit their parent.
     *
     * @return finding[]
     */
    private function contexts(): array {
        global $DB;
        $concat = $DB->sql_concat('parent.path', "'/'", 'ctx.id');
        $sql = "SELECT ctx.id, ctx.instanceid
                  FROM {course} c
                  JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = " . CONTEXT_COURSE . "
             LEFT JOIN {context} parent ON parent.instanceid = c.category AND parent.contextlevel = " . CONTEXT_COURSECAT . "
                 WHERE c.category <> 0 AND (ctx.path IS NULL OR parent.path IS NULL OR ctx.path <> $concat)
              ORDER BY ctx.id";
        $damaged = $DB->get_records_sql($sql, [], 0, 100);
        if (!$damaged) {
            return [];
        }
        return [$this->warning('data_contexts', count($damaged))->bug('MDL-72574')
            ->evidence('course.id', implode(', ', array_slice(array_column($damaged, 'instanceid'), 0, 20)))];
    }

    /**
     * Question categories without a context, and random questions that point to the wrong one.
     *
     * @return finding[]
     */
    private function questions(): array {
        global $DB;
        $findings = [];
        $sql = "SELECT COUNT(qc.id)
                  FROM {question_categories} qc
             LEFT JOIN {context} ctx ON ctx.id = qc.contextid
                 WHERE ctx.id IS NULL";
        $count = $DB->count_records_sql($sql);
        if ($count) {
            $findings[] = $this->warning('data_categories', $count)
                ->step(null, get_string('script_categories', 'tool_inspector'));
        }
        $wrong = 0;
        $fields = 'id, questionscontextid, filtercondition';
        $sets = $DB->get_recordset('question_set_references', null, 'id DESC', $fields, 0, self::LIMIT);
        foreach ($sets as $set) {
            $cat = explode(',', (string)(json_decode((string)$set->filtercondition, true)['cat'] ?? ''));
            $wrong += count($cat) === 2 && (int)$cat[1] !== (int)$set->questionscontextid ? 1 : 0;
        }
        $sets->close();
        if ($wrong) {
            $findings[] = $this->warning('data_setreferences', $wrong)->bug('MDL-86691')
                ->step(null, get_string('script_setreferences', 'tool_inspector'));
        }
        return $findings;
    }

    /**
     * Calendar events whose activity is gone.
     *
     * @return finding[]
     */
    private function events(): array {
        global $DB;
        $sql = "SELECT COUNT(e.id)
                  FROM {event} e
             LEFT JOIN {modules} m ON m.name = e.modulename
             LEFT JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = e.instance
                 WHERE e.modulename <> '0' AND e.modulename <> '' AND e.instance <> 0 AND cm.id IS NULL";
        $count = $DB->count_records_sql($sql);
        return $count ? [$this->warning('data_events', $count)->step(null, get_string('script_events', 'tool_inspector'))] : [];
    }
}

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

use context_block;
use context_course;
use stdClass;
use tool_inspector\local\check;
use tool_inspector\local\check_base;
use tool_inspector\local\finding;
use tool_inspector\local\subject;
use tool_inspector\local\util\permission_explainer;

/**
 * Checks why a block of the course does not show.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class blocks extends check_base {
    /** @var string Topic of the findings. */
    protected const TOPIC = finding::BLOCKS;
    /** @var int Largest number of blocks looked at. */
    private const LIMIT = 50;

    #[\Override]
    public function applies(string $scope, subject $subject): bool {
        return $scope === check::PERSON && $subject->course !== null && !$subject->cmid;
    }

    #[\Override]
    public function run(subject $subject): array {
        global $DB;
        $context = context_course::instance((int)$subject->course->id);
        $sql = "SELECT bi.id, bi.blockname, b.visible,
                       (SELECT MIN(bp.visible) FROM {block_positions} bp
                         WHERE bp.blockinstanceid = bi.id AND bp.contextid = bi.parentcontextid) AS shown
                  FROM {block_instances} bi
             LEFT JOIN {block} b ON b.name = bi.blockname
                 WHERE bi.parentcontextid = ?
              ORDER BY bi.id";
        $findings = [];
        foreach ($DB->get_records_sql($sql, [$context->id], 0, self::LIMIT) as $record) {
            $finding = $this->instance($subject, $record);
            if ($finding) {
                $findings[] = $finding->evidence('block_instances.id', $record->id)->evidence('blockname', $record->blockname);
            }
        }
        return $findings ?: [$this->ok('blocks_ok')];
    }

    /**
     * Checks one block.
     *
     * @param subject $subject person, course and activity
     * @param stdClass $record the block
     * @return finding|null null if nothing is in the way
     */
    private function instance(subject $subject, stdClass $record): ?finding {
        if ($record->visible === null || !\core_component::get_plugin_directory('block', $record->blockname)) {
            return $this->block('blocks_missing', $record->blockname);
        }
        $name = get_string('pluginname', 'block_' . $record->blockname);
        if (!$record->visible) {
            return $this->block('blocks_off', $name)->fix('/admin/blocks.php', get_string('fix_blocks', 'tool_inspector'));
        }
        if ($record->shown !== null && !$record->shown) {
            $finding = $this->block('blocks_hidden', $name)->evidence('block_positions.visible', 0);
            return $this->fix_course($finding, $subject, '/course/view.php', 'fix_coursepage', 'moodle/site:manageblocks');
        }
        $context = context_block::instance((int)$record->id, IGNORE_MISSING);
        if (!$context) {
            return $this->block('blocks_missing', $name);
        }
        if (!has_capability('moodle/block:view', $context, $subject->user)) {
            $finding = $this->block('blocks_noview', $name)->evidence('capability', 'moodle/block:view');
            if (has_capability('moodle/role:review', $context)) {
                $finding->steps = permission_explainer::explain('moodle/block:view', $context, (int)$subject->user->id)->steps;
            }
            return $finding;
        }
        return null;
    }
}

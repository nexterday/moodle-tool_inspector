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

namespace tool_inspector\local\util;

use core_availability\info;
use core_availability\tree;
use tool_inspector\local\subject;

/**
 * Turns the restrictions of an activity or section into a tree of passed and failed conditions.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class restriction_explainer {
    /** @var array[] Conditions: ok (bool or null), text, level, type, structure. */
    public array $steps = [];

    /** @var bool Whether a condition belongs to a plugin that is missing or switched off. Moodle ignores such conditions. */
    public bool $unknown = false;
    /** @var bool Whether the stored restrictions cannot be read. Moodle then lets nobody in. */
    public bool $damaged = false;

    /** @var bool Whether a failed condition hides the item without any text for the person. */
    public bool $silent = false;

    /**
     * Creates the explainer.
     *
     * @param info $info availability of the activity or section
     * @param subject $subject person, course and activity
     */
    public function __construct(
        /** @var info availability of the activity or section */
        private readonly info $info,
        /** @var subject person, course and activity */
        private readonly subject $subject
    ) {
    }

    /**
     * Evaluates the stored restrictions.
     *
     * @param string $json stored value
     * @return bool whether the person gets through
     */
    public function evaluate(string $json): bool {
        $structure = json_decode($json);
        try {
            // Moodle reads the restrictions in the same way and refuses when that fails.
            new tree($structure, true);
        } catch (\coding_exception $e) {
            $this->damaged = true;
            return false;
        }
        // Conditions may read the course only while Moodle checks them. This opens it for the time of the explanation.
        $modinfo = get_fast_modinfo($this->info->get_course(), (int)$this->subject->user->id);
        $open = function (?\course_modinfo $modinfo): void {
            $this->modinfo = $modinfo;
        };
        \Closure::bind($open, $this->info, info::class)($modinfo);
        try {
            return $this->group($structure, false, 0);
        } finally {
            \Closure::bind($open, $this->info, info::class)(null);
        }
    }

    /**
     * Evaluates a group of conditions.
     *
     * @param \stdClass $structure stored group
     * @param bool $not whether an outer group turns the result round
     * @param int $level depth in the tree
     * @return bool
     */
    private function group(\stdClass $structure, bool $not, int $level): bool {
        $negative = in_array($structure->op, [tree::OP_NOT_AND, tree::OP_NOT_OR], true);
        $and = in_array($structure->op, [tree::OP_AND, tree::OP_NOT_AND], true);
        $innernot = $negative !== $not;
        // Not (a and b) is the same as (not a) or (not b).
        $and = $innernot ? !$and : $and;
        if (!$structure->c) {
            return true;
        }
        $header = null;
        if (count($structure->c) > 1) {
            $header = count($this->steps);
            $this->steps[] = [
                'ok' => null,
                'text' => get_string($and ? 't_all' : 't_any', 'tool_inspector'),
                'level' => $level,
                'type' => '',
                'structure' => null,
            ];
            $level++;
        }
        $results = [];
        foreach ($structure->c as $index => $child) {
            $ok = isset($child->type) ? $this->leaf($child, $innernot, $level) : $this->group($child, $innernot, $level);
            if ($ok === null) {
                continue;
            }
            $results[] = $ok;
            if (!$ok && !($structure->showc[$index] ?? $structure->show ?? true)) {
                $this->silent = true;
            }
        }
        // A group without a condition that Moodle knows lets everybody in.
        $ok = !$results || ($and ? !in_array(false, $results, true) : in_array(true, $results, true));
        if ($header !== null) {
            $this->steps[$header]['ok'] = $ok;
        }
        return $ok;
    }

    /**
     * Evaluates one condition.
     *
     * @param \stdClass $child stored condition
     * @param bool $not whether the result is turned round
     * @param int $level depth in the tree
     * @return bool|null null if Moodle ignores the condition
     */
    private function leaf(\stdClass $child, bool $not, int $level): ?bool {
        $type = clean_param($child->type, PARAM_PLUGIN);
        $class = '\\availability_' . $type . '\\condition';
        $enabled = \core_plugin_manager::instance()->get_enabled_plugins('availability');
        if (!$type || !isset($enabled[$type]) || !class_exists($class)) {
            $this->unknown = true;
            $this->steps[] = [
                'ok' => null,
                'text' => get_string('t_missing', 'tool_inspector', $type),
                'level' => $level,
                'type' => $type,
                'structure' => $child,
            ];
            return null;
        }
        $condition = new $class($child);
        if ($type === 'date' && !$this->subject->is_now()) {
            $ok = ($child->d === '>=' ? $this->subject->time >= (int)$child->t : $this->subject->time < (int)$child->t);
            $ok = $not ? !$ok : $ok;
        } else {
            $ok = (bool)$condition->is_available($not, $this->info, false, (int)$this->subject->user->id);
        }
        $text = info::format_info($condition->get_standalone_description(true, $not, $this->info), $this->info->get_course());
        $text = trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $this->steps[] = [
            'ok' => $ok,
            'text' => $text !== '' ? $text : get_string('t_nodescription', 'tool_inspector', $type),
            'level' => $level,
            'type' => $type,
            'structure' => $child,
        ];
        return $ok;
    }
}

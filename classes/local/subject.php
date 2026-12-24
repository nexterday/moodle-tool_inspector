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

namespace tool_inspector\local;

use cm_info;
use context;
use context_course;
use context_module;
use context_system;
use stdClass;

/**
 * What is being inspected: a person, a course, an activity and a moment.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class subject {
    /** @var cm_info|null The activity as the person sees it. */
    public ?cm_info $cm = null;

    /** @var string Name of the person. */
    public string $name = '';

    /** @var string Name of the activity. */
    public string $cmname = '';

    /** @var bool Whether slow checks run as well: log entries and searches over the whole site. */
    public bool $deep = false;

    /**
     * Creates the subject.
     *
     * @param viewer $viewer the person looking
     * @param stdClass|null $user complete user record
     * @param stdClass|null $course complete course record
     * @param int $cmid course module, 0 for none
     * @param int $time moment to check, 0 for now
     */
    public function __construct(
        /** @var viewer the person looking */
        public readonly viewer $viewer,
        /** @var stdClass|null complete user record */
        public readonly ?stdClass $user = null,
        /** @var stdClass|null complete course record */
        public readonly ?stdClass $course = null,
        /** @var int course module, 0 for none */
        public readonly int $cmid = 0,
        /** @var int moment to check, 0 for now */
        public int $time = 0
    ) {
        $this->time = $time ?: time();
        if ($user) {
            $this->name = fullname($user);
        }
        if ($course && $cmid) {
            $modinfo = get_fast_modinfo($course, $user ? (int)$user->id : 0);
            $this->cm = $modinfo->cms[$cmid] ?? null;
            $this->cmname = $this->cm ? format_string($this->cm->name, true, [
                'context' => context_module::instance($cmid),
                'escape' => false,
            ]) : '';
        }
    }

    /**
     * Whether the present moment is checked. Only then can the result be compared with the answer of Moodle.
     *
     * @return bool
     */
    public function is_now(): bool {
        return abs($this->time - time()) < MINSECS;
    }

    /**
     * The most precise context of the subject.
     *
     * @return context
     */
    public function context(): context {
        if ($this->cm) {
            return context_module::instance((int)$this->cm->id);
        }
        return $this->course ? context_course::instance((int)$this->course->id) : context_system::instance();
    }

    /**
     * Whether the activity is of this type.
     *
     * @param string $modname name of the module
     * @return bool
     */
    public function is_module(string $modname): bool {
        return $this->cm !== null && $this->cm->modname === $modname;
    }
}

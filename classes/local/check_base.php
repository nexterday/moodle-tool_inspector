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

use context_course;
use context_module;
use moodle_url;

/**
 * Shared helpers of the checks that come with the plugin.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class check_base implements check {
    /** @var string Scope in which the check runs. */
    protected const SCOPE = self::PERSON;
    /** @var string Topic of its findings. */
    protected const TOPIC = finding::ACCESS;
    /** @var bool Whether it is part of the quick check for classes. */
    protected const COREACCESS = false;

    #[\Override]
    public function get_name(): string {
        return substr(strrchr(static::class, '\\'), 1);
    }

    #[\Override]
    public function applies(string $scope, subject $subject): bool {
        return $scope === static::SCOPE;
    }

    #[\Override]
    public function is_core_access(): bool {
        return static::COREACCESS;
    }

    /**
     * Creates a finding from a language string.
     *
     * @param string $status one of the status constants
     * @param string $key name of the string without its prefix
     * @param array|string|int|null $a values for the string
     * @param string|null $topic other topic than the one of the check
     * @return finding
     */
    protected function make(string $status, string $key, array|string|int|null $a = null, ?string $topic = null): finding {
        $values = is_array($a) ? (object)$a : $a;
        $finding = new finding($key, $status, get_string('f_' . $key, 'tool_inspector', $values), $topic ?? static::TOPIC);
        if ($status === finding::BLOCK && get_string_manager()->string_exists('r_' . $key, 'tool_inspector')) {
            $finding->reply = get_string('r_' . $key, 'tool_inspector', $values);
        }
        return $finding;
    }

    /**
     * Something is in the way.
     *
     * @param string $key name of the string without its prefix
     * @param array|string|int|null $a values for the string
     * @param string|null $topic other topic than the one of the check
     * @return finding
     */
    protected function block(string $key, array|string|int|null $a = null, ?string $topic = null): finding {
        return $this->make(finding::BLOCK, $key, $a, $topic);
    }

    /**
     * Checked and fine.
     *
     * @param string $key name of the string without its prefix
     * @param array|string|int|null $a values for the string
     * @param string|null $topic other topic than the one of the check
     * @return finding
     */
    protected function ok(string $key, array|string|int|null $a = null, ?string $topic = null): finding {
        return $this->make(finding::OK, $key, $a, $topic);
    }

    /**
     * A neutral fact or a path that gives access.
     *
     * @param string $key name of the string without its prefix
     * @param array|string|int|null $a values for the string
     * @param string|null $topic other topic than the one of the check
     * @return finding
     */
    protected function info(string $key, array|string|int|null $a = null, ?string $topic = null): finding {
        return $this->make(finding::INFO, $key, $a, $topic);
    }

    /**
     * Damaged or unusual data.
     *
     * @param string $key name of the string without its prefix
     * @param array|string|int|null $a values for the string
     * @param string|null $topic other topic than the one of the check
     * @return finding
     */
    protected function warning(string $key, array|string|int|null $a = null, ?string $topic = null): finding {
        return $this->make(finding::WARNING, $key, $a, $topic);
    }

    /**
     * Worth checking, nothing was proven.
     *
     * @param string $key name of the string without its prefix
     * @param array|string|int|null $a values for the string
     * @param string|null $topic other topic than the one of the check
     * @return finding
     */
    protected function hint(string $key, array|string|int|null $a = null, ?string $topic = null): finding {
        return $this->make(finding::HINT, $key, $a, $topic)->certainty(finding::LIKELY);
    }

    /**
     * Adds a link to the settings of the activity.
     *
     * @param finding $finding the finding
     * @param subject $subject person, course and activity
     * @return finding
     */
    protected function fix_activity(finding $finding, subject $subject): finding {
        return $finding->fix(
            new moodle_url('/course/modedit.php', ['update' => $subject->cm->id]),
            get_string('fix_activity', 'tool_inspector'),
            'moodle/course:manageactivities',
            context_module::instance((int)$subject->cm->id)
        );
    }

    /**
     * Adds a link to a page of the course.
     *
     * @param finding $finding the finding
     * @param subject $subject person, course and activity
     * @param string $path address of the page
     * @param string $label name of the string for the label
     * @param string $capability permission needed there
     * @param string $param name of the parameter for the course
     * @return finding
     */
    protected function fix_course(
        finding $finding,
        subject $subject,
        string $path,
        string $label,
        string $capability,
        string $param = 'id'
    ): finding {
        return $finding->fix(
            new moodle_url($path, [$param => $subject->course->id]),
            get_string($label, 'tool_inspector'),
            $capability,
            context_course::instance((int)$subject->course->id)
        );
    }

    /**
     * Date and time in the time zone of the person looking.
     *
     * @param int|string $time time stamp
     * @return string
     */
    protected function date(int|string $time): string {
        return userdate((int)$time, get_string('strftimedatetimeshort', 'langconfig'));
    }

    /**
     * Name of an object without HTML entities. The templates escape it.
     *
     * @param string|null $name stored name
     * @param \context|null $context context for filters
     * @return string
     */
    protected function name(?string $name, ?\context $context = null): string {
        return format_string((string)$name, true, ['context' => $context ?? \context_system::instance(), 'escape' => false]);
    }

    /**
     * Whether the work of the person is marked without names.
     *
     * @param subject $subject person, course and activity
     * @return bool
     */
    protected function is_anonymous(subject $subject): bool {
        global $DB;
        if (!$subject->is_module('assign')) {
            return false;
        }
        $assign = $DB->get_record('assign', ['id' => $subject->cm->instance], 'blindmarking, revealidentities', MUST_EXIST);
        $context = \context_module::instance((int)$subject->cm->id);
        return $assign->blindmarking && !$assign->revealidentities
            && !$subject->viewer->can('mod/assign:viewblinddetails', $context);
    }
}

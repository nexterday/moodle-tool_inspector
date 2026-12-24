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

/**
 * Contract for a check. Other plugins implement it and register through the hook collect_checks.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface check {
    /** @var string The check looks at one person in a course or activity. */
    public const PERSON = 'person';
    /** @var string The check looks for damage in a course or activity. */
    public const CONTENT = 'content';
    /** @var string The check looks at the whole site. */
    public const SITE = 'site';

    /**
     * Stable name of the check, such as "enrolment".
     *
     * @return string
     */
    public function get_name(): string;

    /**
     * Whether the check has something to say for this subject.
     *
     * @param string $scope one of the scope constants
     * @param subject $subject person, course and activity
     * @return bool
     */
    public function applies(string $scope, subject $subject): bool;

    /**
     * Whether the check is needed to tell if an activity can be opened and used. Those also run for whole classes.
     *
     * @return bool
     */
    public function is_core_access(): bool;

    /**
     * Runs the check. It must not change any data.
     *
     * @param subject $subject person, course and activity
     * @return finding[]
     */
    public function run(subject $subject): array;
}

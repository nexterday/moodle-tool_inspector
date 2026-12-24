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

namespace tool_inspector\hook;

use tool_inspector\local\check;

#[\core\attribute\label('Lets plugins add their own checks to Inspector')]
#[\core\attribute\tags('inspector')]
/**
 * Lets other plugins explain why they block or hide something.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class collect_checks {
    /** @var check[] Checks that were added. */
    private array $checks = [];

    /**
     * Adds a check.
     *
     * @param check $check the check
     */
    public function add_check(check $check): void {
        $this->checks[] = $check;
    }

    /**
     * Returns the checks that were added.
     *
     * @return check[]
     */
    public function get_checks(): array {
        return $this->checks;
    }
}

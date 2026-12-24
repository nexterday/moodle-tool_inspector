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

use moodle_url;

/**
 * Known Moodle bugs that Inspector can recognise in the data. Read from the Moodle tracker on 24 December 2026.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class known_bugs {
    /** @var string Day on which the list was compared with the tracker. */
    public const ASOF = '2026-12-24';

    /** @var array[] Ticket => first affected branch and the version with the fix per branch. No fix means still open. */
    public const BUGS = [
        'MDL-72574' => ['from' => '3.9', 'fixed' => []],
        'MDL-75582' => ['from' => '4.0', 'fixed' => []],
        'MDL-79631' => ['from' => '4.3', 'fixed' => []],
        'MDL-77851' => ['from' => '4.1', 'fixed' => []],
        'MDL-66486' => ['from' => '3.5', 'fixed' => []],
        'MDL-86278' => ['from' => '4.0', 'fixed' => []],
        'MDL-86259' => ['from' => '5.0', 'fixed' => ['5.0' => '5.0.3']],
        'MDL-86691' => ['from' => '5.0', 'fixed' => ['5.0' => '5.0.7', '5.1' => '5.1.4']],
    ];

    /**
     * Whether a version of Moodle has the bug.
     *
     * @param string $id ticket
     * @param string|null $release version such as "5.0.2+ (Build: 20250901)", null for this site
     * @return bool
     */
    public static function affects(string $id, ?string $release = null): bool {
        global $CFG;
        $bug = self::BUGS[$id] ?? null;
        if (!$bug || !preg_match('/^(\d+)\.(\d+)(?:\.(\d+))?/', $release ?? $CFG->release, $m)) {
            return false;
        }
        $branch = "{$m[1]}.{$m[2]}";
        if (version_compare($branch, $bug['from'], '<')) {
            return false;
        }
        if (!$bug['fixed']) {
            return true;
        }
        // Branches after the last one with a fix were published with it.
        return isset($bug['fixed'][$branch]) && version_compare($branch . '.' . ($m[3] ?? 0), $bug['fixed'][$branch], '<');
    }

    /**
     * Sentence about the bug.
     *
     * @param string $id ticket
     * @return string
     */
    public static function describe(string $id): string {
        $fixed = implode(', ', self::BUGS[$id]['fixed'] ?? []);
        $a = ['id' => $id, 'fixed' => $fixed, 'date' => self::ASOF];
        return get_string($fixed ? 'bug_fixed' : 'bug_open', 'tool_inspector', (object)$a);
    }

    /**
     * Address of the ticket.
     *
     * @param string $id ticket
     * @return moodle_url
     */
    public static function url(string $id): moodle_url {
        return new moodle_url('https://moodle.atlassian.net/browse/' . $id);
    }
}

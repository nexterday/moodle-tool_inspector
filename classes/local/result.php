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
 * All findings of one inspection, with the answer of Moodle itself.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class result {
    /** @var finding[] The findings. */
    public array $findings = [];

    /** @var bool|null Answer of Moodle: can the person open it? Null if it cannot be asked. */
    public ?bool $allowed = null;

    /** @var string[] Names of the checks that ran. */
    public array $ran = [];

    /**
     * Findings with one of these states.
     *
     * @param string[] $statuses states
     * @param string|null $topic only this topic
     * @return finding[]
     */
    public function filter(array $statuses, ?string $topic = null): array {
        return array_values(array_filter(
            $this->findings,
            fn(finding $f) => in_array($f->status, $statuses, true) && ($topic === null || $f->topic === $topic)
        ));
    }

    /**
     * Finds a finding by its name.
     *
     * @param string $key name
     * @return finding|null
     */
    public function get(string $key): ?finding {
        foreach ($this->findings as $finding) {
            if ($finding->key === $key) {
                return $finding;
            }
        }
        return null;
    }

    /**
     * Whether the course or activity can be opened, as far as the findings tell.
     *
     * @return bool
     */
    public function is_open(): bool {
        return $this->allowed ?? !$this->filter([finding::BLOCK], finding::ACCESS);
    }
}

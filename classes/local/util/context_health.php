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

use context;

/**
 * Recognises contexts whose stored path is damaged. Moodle then finds no roles there.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class context_health {
    /**
     * Whether the stored path or depth of a context cannot be right.
     *
     * @param context $context the context
     * @return bool
     */
    public static function is_damaged(context $context): bool {
        global $DB;
        // Read past the cache of contexts, which may still hold a better copy.
        $record = $DB->get_record('context', ['id' => $context->id], 'id, path, depth');
        if (!$record || !preg_match('~^/' . SYSCONTEXTID . '(/\d+)*$~', (string)$record->path)) {
            return true;
        }
        $ids = explode('/', trim($record->path, '/'));
        if ((int)end($ids) !== (int)$context->id || count($ids) !== (int)$record->depth) {
            return true;
        }
        if (count($ids) === 1) {
            return false;
        }
        $parent = $DB->get_field('context', 'path', ['id' => $ids[count($ids) - 2]]);
        return $parent === false || $parent . '/' . $context->id !== $record->path;
    }
}

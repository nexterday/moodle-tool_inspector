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
 * Checks files and images used in a text.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class html_files {
    /**
     * Problems with the files of a text.
     *
     * @param string $html stored text
     * @param int $contextid context of the files
     * @param string $component component of the files
     * @param string $filearea file area
     * @param int $itemid item, 0 for most areas
     * @return string[] problem => name of the file or address
     */
    public static function problems(string $html, int $contextid, string $component, string $filearea, int $itemid): array {
        global $CFG;
        if (!str_contains($html, '=')) {
            return [];
        }
        $problems = [];
        if (preg_match('~["\'(][^"\'()\s]*/draftfile\.php/[^"\'()\s]+~', $html, $m)) {
            $problems['draft'] = self::filename($m[0]);
        }
        if (preg_match('~/brokenfile\.php#?[^"\'\s]*~', $html, $m)) {
            $problems['broken'] = self::filename($m[0]);
        }
        if (str_starts_with($CFG->wwwroot, 'https:') && preg_match('~<img\b[^>]*\bsrc\s*=\s*["\'](http://[^"\']+)~i', $html, $m)) {
            $problems['insecure'] = \core_text::substr($m[1], 0, 200);
        }
        preg_match_all('~@@PLUGINFILE@@/([^"\'\s<>]+)~', $html, $matches);
        $fs = get_file_storage();
        foreach (array_unique($matches[1]) as $link) {
            $path = rawurldecode(html_entity_decode(preg_replace('~[?#].*$~', '', $link), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $folder = dirname('/' . $path);
            $folder = $folder === '/' ? '/' : $folder . '/';
            $file = $fs->get_file($contextid, $component, $filearea, $itemid, $folder, basename($path));
            if (!$file || $file->is_directory()) {
                $problems['missing'] = basename($path);
            } else if (!self::is_stored($file)) {
                $problems['lost'] = basename($path);
            }
        }
        return $problems;
    }

    /**
     * Whether the content of a file is where Moodle keeps files.
     *
     * @param \stored_file $file the file
     * @return bool
     */
    public static function is_stored(\stored_file $file): bool {
        if ((int)$file->get_filesize() === 0) {
            return true;
        }
        $system = get_file_storage()->get_file_system();
        return $system->is_file_readable_locally_by_storedfile($file)
            || $system->is_file_readable_remotely_by_storedfile($file);
    }

    /**
     * Name at the end of an address.
     *
     * @param string $address the address
     * @return string
     */
    private static function filename(string $address): string {
        return \core_text::substr(rawurldecode(basename($address)), 0, 200);
    }
}

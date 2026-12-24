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
 * Finds the origin of a message shown by Moodle: the component and the name of its text.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class message_finder {
    /** @var int Largest number of results. */
    private const LIMIT = 20;
    /** @var int Shortest text that can be searched. */
    public const MINLENGTH = 6;

    /** @var string[] Messages with an explanation in this plugin. */
    private const EXPLAINED = [
        'nopermissions', 'notenrolled', 'coursehidden', 'activityiscurrentlyhidden', 'invalidcoursemodule', 'invalidtoken',
        'accessexception', 'sesskey', 'invalidsesskey', 'requireloginerror', 'invalidrecord', 'dmlreadexception',
        'dmlwriteexception', 'filenotfound', 'cannotviewreport', 'invalidcategory', 'noattemptstoreview', 'noguestpost',
        'usernotfullysetup', 'sitemaintenance', 'errorinvalidrequest', 'cannotcreatediscussion', 'nomorereplies',
    ];

    /**
     * Searches the texts of all plugins.
     *
     * @param string $message the message as it was shown
     * @return array[] component, key, text, explanation
     */
    public static function find(string $message): array {
        $message = self::normalise($message);
        if (\core_text::strlen($message) < self::MINLENGTH) {
            return [];
        }
        $results = [];
        foreach (self::components() as $component) {
            foreach (get_string_manager()->load_component_strings($component, current_language()) as $key => $text) {
                $score = self::score($message, (string)$text);
                if ($score > 0) {
                    $results[] = [
                        'component' => $component === 'moodle' ? 'core' : $component,
                        'key' => (string)$key,
                        'text' => \core_text::substr((string)$text, 0, 400),
                        'explanation' => in_array($key, self::EXPLAINED, true)
                            ? get_string('m_' . $key, 'tool_inspector') : '',
                        'score' => $score,
                    ];
                }
            }
        }
        usort($results, fn(array $a, array $b) => [$b['score'], $a['component'], $a['key']]
            <=> [$a['score'], $b['component'], $b['key']]);
        return array_slice($results, 0, self::LIMIT);
    }

    /**
     * All components with texts.
     *
     * @return string[]
     */
    private static function components(): array {
        $components = ['moodle'];
        foreach (\core_component::get_core_subsystems() as $name => $folder) {
            $components[] = 'core_' . $name;
        }
        foreach (\core_component::get_plugin_types() as $type => $root) {
            foreach (\core_component::get_plugin_list($type) as $name => $folder) {
                $components[] = $type . '_' . $name;
            }
        }
        return $components;
    }

    /**
     * How well a stored text fits the message.
     *
     * @param string $message the message, prepared
     * @param string $text the stored text
     * @return int 0 for no match
     */
    private static function score(string $message, string $text): int {
        if ($text === '') {
            return 0;
        }
        $plain = self::normalise($text);
        if ($plain === $message) {
            return 1000;
        }
        if (str_contains($text, '{$a')) {
            // Every placeholder stands for some text. The fixed parts must appear in the same order.
            $parts = array_filter(array_map(
                fn(string $p) => trim(self::normalise($p)),
                preg_split('/\{\$a(?:->\w+)?\}/', $text)
            ), fn(string $p) => $p !== '');
            $length = array_sum(array_map('strlen', $parts));
            if ($length < 10) {
                return 0;
            }
            $position = 0;
            foreach ($parts as $part) {
                $found = strpos($message, $part, $position);
                if ($found === false) {
                    return 0;
                }
                $position = $found + strlen($part);
            }
            return min(900, $length);
        }
        return strlen($message) >= 12 && str_contains($plain, $message) ? 500 - min(400, strlen($plain) - strlen($message)) : 0;
    }

    /**
     * Prepares a text for comparison.
     *
     * @param string $text the text
     * @return string
     */
    private static function normalise(string $text): string {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', \core_text::strtolower($text)));
    }
}

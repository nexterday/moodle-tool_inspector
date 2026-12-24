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

namespace tool_inspector\output;

use tool_inspector\local\finding;
use tool_inspector\local\result;
use tool_inspector\local\subject;
use tool_inspector\local\util\known_bugs;

/**
 * Prepares a result for the page: headline first, details below.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report {
    /** @var string[] Icons by state. */
    private const ICONS = [
        finding::BLOCK => 'fa-circle-xmark',
        finding::OK => 'fa-circle-check',
        finding::INFO => 'fa-circle-info',
        finding::WARNING => 'fa-triangle-exclamation',
        finding::HINT => 'fa-lightbulb',
        finding::UNKNOWN => 'fa-circle-question',
    ];

    /** @var string[] Colours by state. */
    private const COLOURS = [
        finding::BLOCK => 'danger',
        finding::OK => 'success',
        finding::INFO => 'info',
        finding::WARNING => 'warning',
        finding::HINT => 'info',
        finding::UNKNOWN => 'warning',
    ];

    /**
     * Data for the result about a person.
     *
     * @param subject $subject person, course and activity
     * @param result $result the result
     * @return array
     */
    public static function person(subject $subject, result $result): array {
        $main = array_merge(
            $result->filter([finding::UNKNOWN]),
            $result->filter([finding::BLOCK], finding::ACCESS),
            $result->filter([finding::BLOCK], finding::USE),
            $result->filter([finding::WARNING], finding::ACCESS)
        );
        $topics = [];
        $order = [finding::ACCESS, finding::USE, finding::GRADE, finding::COMPLETION, finding::MESSAGE, finding::BLOCKS];
        foreach ($order as $topic) {
            $mine = array_values(array_filter(
                $result->findings,
                fn(finding $f) => $f->topic === $topic && !in_array($f, $main, true)
            ));
            if ($mine) {
                $topics[] = self::topic($topic, $mine);
            }
        }
        return [
            'verdict' => self::verdict($subject, $result),
            'causes' => array_map([self::class, 'finding'], $main),
            'hascauses' => (bool)$main,
            'topics' => $topics,
            'reply' => self::reply($subject, $main, $result),
            'technical' => $subject->viewer->evidence ? self::technical($subject, $result) : '',
            'checked' => implode(', ', array_map([self::class, 'check_name'], $result->ran)),
        ];
    }

    /**
     * Data for a list of findings about content or the site.
     *
     * @param result $result the result
     * @return array
     */
    public static function health(result $result): array {
        $problems = $result->filter([finding::WARNING, finding::BLOCK, finding::UNKNOWN]);
        $state = $problems ? 'warning' : 'success';
        return [
            'verdict' => [
                'colour' => $state,
                'icon' => $problems ? 'fa-triangle-exclamation' : 'fa-circle-check',
                'title' => $problems ? get_string('health_problems', 'tool_inspector', count($problems))
                    : get_string('health_fine', 'tool_inspector'),
                'text' => get_string('health_scope', 'tool_inspector'),
            ],
            'causes' => array_map([self::class, 'finding'], $problems),
            'hascauses' => (bool)$problems,
            'infos' => array_map([self::class, 'finding'], $result->filter([finding::INFO, finding::HINT])),
            'hasinfos' => (bool)$result->filter([finding::INFO, finding::HINT]),
            'fine' => array_map([self::class, 'finding'], $result->filter([finding::OK])),
            'hasfine' => (bool)$result->filter([finding::OK]),
            'checked' => implode(', ', array_map([self::class, 'check_name'], $result->ran)),
        ];
    }

    /**
     * Data for one finding.
     *
     * @param finding $finding the finding
     * @return array
     */
    public static function finding(finding $finding): array {
        $ismain = in_array($finding->status, [finding::BLOCK, finding::WARNING], true);
        return [
            'key' => $finding->key,
            'text' => $finding->text,
            'icon' => self::ICONS[$finding->status],
            'colour' => self::COLOURS[$finding->status],
            'state' => get_string('state_' . $finding->status, 'tool_inspector'),
            'certainty' => $ismain ? get_string('certainty_' . $finding->certainty, 'tool_inspector') : '',
            'steps' => self::steps($finding->steps),
            'hassteps' => (bool)$finding->steps,
            'evidence' => $finding->evidence,
            'hasevidence' => (bool)$finding->evidence,
            'fixurl' => $finding->fixurl && $finding->canfix ? $finding->fixurl->out(false) : '',
            'fixlabel' => $finding->fixlabel,
            'askadmin' => $finding->fixurl && !$finding->canfix,
            'bug' => $finding->bug ? known_bugs::describe($finding->bug) : '',
            'bugurl' => $finding->bug ? known_bugs::url($finding->bug)->out(false) : '',
        ];
    }

    /**
     * Data for steps and conditions.
     *
     * @param array[] $steps the steps
     * @return array[]
     */
    public static function steps(array $steps): array {
        return array_map(fn(array $step) => [
            'text' => $step['text'],
            'level' => min(4, $step['level']),
            'icon' => $step['ok'] === null ? 'fa-circle-info' : ($step['ok'] ? 'fa-check' : 'fa-xmark'),
            'colour' => $step['ok'] === null ? 'secondary' : ($step['ok'] ? 'success' : 'danger'),
            'state' => $step['ok'] === null ? '' : get_string($step['ok'] ? 'step_ok' : 'step_no', 'tool_inspector'),
        ], $steps);
    }

    /**
     * Headline.
     *
     * @param subject $subject person, course and activity
     * @param result $result the result
     * @return array
     */
    private static function verdict(subject $subject, result $result): array {
        $use = $result->filter([finding::BLOCK], finding::USE);
        $unknown = $result->filter([finding::UNKNOWN]);
        $key = match (true) {
            $result->get('unexplained') !== null => 'unknown',
            !$result->is_open() => 'closed',
            (bool)$use => 'limited',
            (bool)$unknown => 'partly',
            default => 'open',
        };
        [$colour, $icon] = match ($key) {
            'closed' => ['danger', 'fa-circle-xmark'],
            'limited' => ['warning', 'fa-triangle-exclamation'],
            'open' => ['success', 'fa-circle-check'],
            default => ['warning', 'fa-circle-question'],
        };
        $a = (object)[
            'person' => $subject->name,
            'place' => $subject->cmname ?: ($subject->course
                ? format_string($subject->course->fullname, true, ['escape' => false]) : get_string('thesite', 'tool_inspector')),
        ];
        $when = $subject->is_now() ? get_string('now', 'tool_inspector')
            : userdate($subject->time, get_string('strftimedatetimeshort', 'langconfig'));
        $proof = $result->allowed === null ? 'proof_none' : ($result->allowed ? 'proof_yes' : 'proof_no');
        return [
            'colour' => $colour,
            'icon' => $icon,
            'title' => get_string('verdict_' . $key, 'tool_inspector', $a),
            'text' => get_string($proof, 'tool_inspector', $when),
        ];
    }

    /**
     * Data for one topic.
     *
     * @param string $topic the topic
     * @param finding[] $findings its findings
     * @return array
     */
    private static function topic(string $topic, array $findings): array {
        $worst = finding::OK;
        foreach ([finding::BLOCK, finding::WARNING, finding::UNKNOWN] as $status) {
            if (array_filter($findings, fn(finding $f) => $f->status === $status)) {
                $worst = $status;
                break;
            }
        }
        return [
            'id' => 'tool_inspector-topic-' . $topic,
            'name' => get_string('topic_' . $topic, 'tool_inspector'),
            'summary' => $findings[0]->text,
            'open' => $worst !== finding::OK,
            'icon' => self::ICONS[$worst],
            'colour' => self::COLOURS[$worst],
            'state' => get_string('state_' . $worst, 'tool_inspector'),
            'findings' => array_map([self::class, 'finding'], $findings),
        ];
    }

    /**
     * Text to send to the person.
     *
     * @param subject $subject person, course and activity
     * @param finding[] $main the main findings
     * @param result $result the result
     * @return string
     */
    private static function reply(subject $subject, array $main, result $result): string {
        $blocks = array_filter($main, fn(finding $f) => $f->status === finding::BLOCK && $f->certainty === finding::CONFIRMED);
        $lines = [];
        foreach (array_slice($blocks, 0, 3) as $block) {
            $lines[] = $block->reply ?: $block->text;
        }
        if (!$lines) {
            $lines[] = get_string($result->is_open() ? 'reply_open' : 'reply_unknown', 'tool_inspector');
        }
        $place = $subject->cmname ?: ($subject->course ? format_string($subject->course->fullname, true, ['escape' => false]) : '');
        return implode("\n\n", array_filter([
            get_string('reply_hello', 'tool_inspector', $subject->user->firstname),
            $place !== '' ? get_string('reply_about', 'tool_inspector', $place) : '',
            implode("\n", array_unique($lines)),
            get_string('reply_end', 'tool_inspector'),
        ]));
    }

    /**
     * Text for a ticket. It names ids instead of people.
     *
     * @param subject $subject person, course and activity
     * @param result $result the result
     * @return string
     */
    private static function technical(subject $subject, result $result): string {
        global $CFG;
        $plugin = \core_plugin_manager::instance()->get_plugin_info('tool_inspector');
        $answer = $result->allowed === null ? 'not asked' : ($result->allowed ? 'access' : 'no access');
        $lines = [
            'Inspector ' . ($plugin->release ?? '') . ', Moodle ' . $CFG->release,
            'Time: ' . gmdate('Y-m-d H:i:s', $subject->time) . ' UTC',
            "user={$subject->user->id} course=" . ($subject->course->id ?? '-') . ' cm=' . ($subject->cmid ?: '-'),
            'Moodle says: ' . $answer,
            '',
        ];
        foreach ($result->findings as $finding) {
            if ($finding->status === finding::OK) {
                continue;
            }
            $lines[] = "[{$finding->status}/{$finding->certainty}] {$finding->key}: {$finding->text}";
            foreach ($finding->evidence as $evidence) {
                $lines[] = "    {$evidence['label']} = {$evidence['value']}";
            }
            if ($finding->bug) {
                $lines[] = '    ' . $finding->bug;
            }
        }
        return implode("\n", $lines);
    }

    /**
     * Name of a check. Checks of other plugins have no text here.
     *
     * @param string $name name of the check
     * @return string
     */
    private static function check_name(string $name): string {
        return get_string_manager()->string_exists('check_' . $name, 'tool_inspector')
            ? get_string('check_' . $name, 'tool_inspector') : $name;
    }
}

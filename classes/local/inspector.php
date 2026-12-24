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

use tool_inspector\local\check\enrolment;

/**
 * Runs the checks and compares their result with the answer of Moodle itself.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class inspector {
    /** @var check[] The checks. */
    private array $checks;

    /**
     * Creates the engine.
     *
     * @param check[]|null $checks other checks than the registered ones
     */
    public function __construct(?array $checks = null) {
        $this->checks = $checks ?? registry::get_checks();
    }

    /**
     * Runs all checks of a scope.
     *
     * @param string $scope one of the scope constants of check
     * @param subject $subject person, course and activity
     * @param bool $quick only the checks needed to tell whether an activity can be opened and used
     * @return result
     */
    public function run(string $scope, subject $subject, bool $quick = false): result {
        $result = new result();
        if ($scope === check::PERSON) {
            // Ask first: Moodle keeps the state of activities, and checks that read sections could change the answer.
            $result->allowed = self::ask_moodle($subject);
        }
        foreach ($this->checks as $check) {
            if ($quick && !$check->is_core_access()) {
                continue;
            }
            $name = $check->get_name();
            $own = str_starts_with(get_class($check), __NAMESPACE__ . '\\check\\');
            try {
                if (!$check->applies($scope, $subject)) {
                    continue;
                }
                $result->ran[] = $name;
                foreach ($check->run($subject) as $finding) {
                    if (!$own && $finding->certainty === finding::CONFIRMED) {
                        // Another plugin cannot vouch for Moodle. Its reasons are shown as reported.
                        $finding->certainty = finding::REPORTED;
                    }
                    $result->findings[] = $finding;
                }
            } catch (\Throwable $e) {
                // A broken check must never look like "everything is fine".
                debugging("Inspector check {$name} failed: " . $e->getMessage(), DEBUG_DEVELOPER);
                $failed = new finding(
                    'checkfailed',
                    finding::UNKNOWN,
                    get_string('f_checkfailed', 'tool_inspector', $name),
                    finding::SITE
                );
                $result->findings[] = $failed->evidence(get_class($e), $e->getMessage());
            }
        }
        if ($scope === check::PERSON) {
            $this->compare($result);
        }
        $this->protect($subject, $result);
        return $result;
    }

    /**
     * Asks Moodle whether the person can open the course or activity.
     *
     * @param subject $subject person, course and activity
     * @return bool|null null if Moodle cannot be asked
     */
    public static function ask_moodle(subject $subject): ?bool {
        if (!$subject->user || !$subject->course || !$subject->is_now()) {
            return null;
        }
        $user = $subject->user;
        if ($user->deleted || $user->suspended || !$user->confirmed || $user->auth === 'nologin') {
            return false;
        }
        if ($subject->cmid && !$subject->cm) {
            return false;
        }
        if (!can_access_course($subject->course, $user, '', true)) {
            // For other people Moodle does not look at guest access, so its "no" proves nothing then.
            return enrolment::open_to_guests($subject) ? null : false;
        }
        return $subject->cm ? (bool)$subject->cm->uservisible : true;
    }

    /**
     * Raises the alarm when the findings and Moodle disagree.
     *
     * @param result $result the result
     */
    private function compare(result $result): void {
        if ($result->allowed === null) {
            return;
        }
        $blocks = array_filter(
            $result->filter([finding::BLOCK], finding::ACCESS),
            fn(finding $f) => $f->certainty === finding::CONFIRMED
        );
        if (!$result->allowed && !$blocks) {
            $result->findings[] = new finding('unexplained', finding::UNKNOWN, get_string('f_unexplained', 'tool_inspector'));
        } else if ($result->allowed && $blocks) {
            foreach ($blocks as $block) {
                $block->certainty = finding::LIKELY;
            }
            $result->findings[] = new finding('contradiction', finding::UNKNOWN, get_string('f_contradiction', 'tool_inspector'));
        }
    }

    /**
     * Takes away what the person looking may not see.
     *
     * @param subject $subject person, course and activity
     * @param result $result the result
     */
    private function protect(subject $subject, result $result): void {
        $visible = [];
        $topics = [];
        foreach ($result->findings as $finding) {
            if (!$subject->viewer->evidence) {
                $finding->evidence = [];
            }
            if (!$finding->sensitive || $subject->viewer->site) {
                $visible[] = $finding;
            } else if ($finding->status === finding::BLOCK) {
                $topics[$finding->topic] = true;
            }
        }
        foreach (array_keys($topics) as $topic) {
            // One general sentence for each topic, without the name or the number of the causes.
            $key = $topic === finding::MESSAGE ? 'message_detail' : 'account_detail';
            $general = new finding($key, finding::BLOCK, get_string('f_' . $key, 'tool_inspector'), $topic);
            $general->reply = get_string('r_' . $key, 'tool_inspector');
            array_unshift($visible, $general);
        }
        $result->findings = $visible;
    }
}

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

use context;
use context_course;
use context_system;
use stdClass;

/**
 * Rights of the person who looks at the result. Nobody learns more here than Moodle shows them elsewhere.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class viewer {
    /** @var string Permission for people and content of a course. */
    public const INSPECT = 'tool/inspector:inspect';
    /** @var string Permission for stored values. */
    public const EVIDENCE = 'tool/inspector:viewevidence';
    /** @var string Permission for the whole site. */
    public const SITE = 'tool/inspector:inspectsite';

    /** @var bool Whether anybody on the site may be inspected. */
    public readonly bool $site;

    /** @var bool Whether stored values are shown. */
    public readonly bool $evidence;

    /**
     * Reads the rights of the current user.
     */
    public function __construct() {
        $system = context_system::instance();
        $this->site = has_capability(self::SITE, $system);
        $this->evidence = has_capability(self::EVIDENCE, $system);
    }

    /**
     * Whether the person looking may know about an activity.
     *
     * @param \cm_info $cm the activity, loaded for any person
     * @return bool
     */
    public function may_open(\cm_info $cm): bool {
        if ($this->site) {
            return true;
        }
        $mine = get_fast_modinfo($cm->course)->cms[$cm->id] ?? null;
        return $mine !== null && $mine->uservisible;
    }

    /**
     * Whether the current user has a permission.
     *
     * @param string $capability the permission
     * @param context $context where
     * @return bool
     */
    public function can(string $capability, context $context): bool {
        return has_capability($capability, $context);
    }

    /**
     * Whether the current user may inspect this person in this course.
     *
     * @param stdClass $course the course
     * @param int $userid the person
     * @param \cm_info|null $cm the activity, which can have separate groups of its own
     * @return bool
     */
    public function may_inspect(stdClass $course, int $userid, ?\cm_info $cm = null): bool {
        global $DB;
        if ($this->site) {
            return true;
        }
        $context = context_course::instance((int)$course->id);
        if (!has_capability(self::INSPECT, $context) || !has_capability('moodle/course:viewparticipants', $context)) {
            return false;
        }
        [$active, $params] = $this->enrolment_limit($course);
        $enrolled = $DB->record_exists_sql(
            "SELECT 1
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
              WHERE e.courseid = :courseid AND ue.userid = :userid $active",
            $params + ['courseid' => $course->id, 'userid' => $userid]
        );
        if (!$enrolled) {
            return false;
        }
        $groups = $this->group_limit($course, $cm);
        return $groups === null || ($groups && $DB->record_exists_select(
            'groups_members',
            'userid = ? AND groupid IN (' . implode(',', $groups) . ')',
            [$userid]
        ));
    }

    /**
     * Groups whose members the current user may see. An empty list means nobody, null means everybody.
     *
     * @param stdClass $course the course
     * @param \cm_info|null $cm the activity, which can have separate groups of its own
     * @return int[]|null
     */
    public function group_limit(stdClass $course, ?\cm_info $cm = null): ?array {
        global $USER;
        if (
            $cm && !$this->site && groups_get_activity_groupmode($cm, $course) == SEPARATEGROUPS
            && !has_capability('moodle/site:accessallgroups', \context_module::instance((int)$cm->id))
        ) {
            $groups = groups_get_all_groups($course->id, (int)$USER->id, (int)$cm->groupingid, 'g.*', false, true);
            return array_map('intval', array_keys($groups));
        }
        $context = context_course::instance((int)$course->id);
        if (
            $this->site || groups_get_course_groupmode($course) != SEPARATEGROUPS
            || has_capability('moodle/site:accessallgroups', $context)
        ) {
            return null;
        }
        return array_map('intval', array_keys(groups_get_all_groups($course->id, (int)$USER->id)));
    }

    /**
     * Condition for enrolments the current user may know about. Suspended and ended ones need two more permissions in Moodle.
     *
     * @param stdClass $course the course
     * @return array SQL for the tables "ue" and "e", starting with AND, and its parameters
     */
    public function enrolment_limit(stdClass $course): array {
        $context = context_course::instance((int)$course->id);
        if ($this->site || has_all_capabilities(['moodle/course:enrolreview', 'moodle/course:viewsuspendedusers'], $context)) {
            return ['', []];
        }
        $now = time();
        return [
            'AND ue.status = :ueactive AND e.status = :eactive AND ue.timestart <= :now1
                AND (ue.timeend = 0 OR ue.timeend > :now2)',
            ['ueactive' => ENROL_USER_ACTIVE, 'eactive' => ENROL_INSTANCE_ENABLED, 'now1' => $now, 'now2' => $now],
        ];
    }
}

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

use stdClass;

/**
 * Checks a whole class for one activity, in pieces, so that large courses never time out.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class class_inspector {
    /** @var int People for each request. */
    public const CHUNK = 50;

    /**
     * Creates the check.
     *
     * @param viewer $viewer the person looking
     * @param stdClass $course the course
     * @param int $cmid the activity
     */
    public function __construct(
        /** @var viewer the person looking */
        private readonly viewer $viewer,
        /** @var stdClass the course */
        private readonly stdClass $course,
        /** @var int the activity */
        private readonly int $cmid
    ) {
    }

    /**
     * Number of people to check.
     *
     * @return int
     */
    public function count(): int {
        global $DB;
        [$sql, $params] = $this->sql();
        return $DB->count_records_sql("SELECT COUNT(DISTINCT ue.userid) $sql", $params);
    }

    /**
     * Checks the next piece.
     *
     * @param int $after last user id of the piece before, 0 for the first
     * @return array[] userid, name, open, usable, key, cause
     */
    public function run(int $after): array {
        global $DB;
        [$sql, $params] = $this->sql();
        $params['after'] = $after;
        $sql = "SELECT DISTINCT ue.userid $sql AND ue.userid > :after ORDER BY ue.userid";
        $ids = array_keys($DB->get_records_sql($sql, $params, 0, self::CHUNK));
        if (!$ids) {
            return [];
        }
        $users = $DB->get_records_list('user', 'id', $ids, 'id');
        $inspector = new inspector();
        $rows = [];
        foreach ($users as $user) {
            $rows[] = $this->row($inspector, $user);
        }
        // Do not keep the course once for every person in memory.
        \course_modinfo::clear_instance_cache();
        return $rows;
    }

    /**
     * Checks one person.
     *
     * @param inspector $inspector the engine
     * @param stdClass $user the person
     * @return array
     */
    private function row(inspector $inspector, stdClass $user): array {
        $subject = new subject($this->viewer, $user, $this->course, $this->cmid);
        $result = $inspector->run(check::PERSON, $subject, true);
        $open = $result->is_open();
        $blocks = $open ? $result->filter([finding::BLOCK], finding::USE) : $result->filter([finding::BLOCK], finding::ACCESS);
        $cause = $blocks[0] ?? null;
        if (!$cause && !$open) {
            $cause = $result->get('unexplained');
        }
        return [
            'userid' => (int)$user->id,
            'name' => fullname($user),
            'open' => $open,
            'usable' => $open && !$blocks,
            'key' => $cause ? $cause->key : '',
            'cause' => $cause ? $this->cause($cause) : '',
        ];
    }

    /**
     * Cause with the conditions that failed, so that people with different conditions end up in different groups.
     *
     * @param finding $finding the main cause
     * @return string
     */
    private function cause(finding $finding): string {
        return trim($finding->text . ' ' . $finding->detail);
    }

    /**
     * People in the course the person looking may see.
     *
     * @return array SQL after SELECT, and parameters
     */
    private function sql(): array {
        global $DB;
        $sql = "FROM {user_enrolments} ue
                JOIN {enrol} e ON e.id = ue.enrolid
                JOIN {user} u ON u.id = ue.userid
               WHERE e.courseid = :courseid AND u.deleted = 0";
        $params = ['courseid' => $this->course->id];
        [$active, $activeparams] = $this->viewer->enrolment_limit($this->course);
        $sql .= " $active";
        $params += $activeparams;
        $groups = $this->viewer->group_limit($this->course, get_fast_modinfo($this->course)->cms[$this->cmid] ?? null);
        if ($groups !== null) {
            [$insql, $inparams] = $DB->get_in_or_equal($groups ?: [0], SQL_PARAMS_NAMED, 'grp');
            $sql .= " AND EXISTS (SELECT 1 FROM {groups_members} gm WHERE gm.userid = ue.userid AND gm.groupid $insql)";
            $params += $inparams;
        }
        return [$sql, $params];
    }
}

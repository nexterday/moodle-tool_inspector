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

use context_course;
use context_module;
use context_system;
use core_user\fields;
use stdClass;

/**
 * Searches people, courses, activities and permissions. Every search returns few entries, also on very large sites.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class finder {
    /** @var int Largest number of results. */
    public const LIMIT = 20;

    /**
     * Creates the search.
     *
     * @param viewer $viewer the person looking
     */
    public function __construct(
        /** @var viewer the person looking */
        private readonly viewer $viewer
    ) {
    }

    /**
     * Reads ids out of a pasted address of this site.
     *
     * @param string $text what was typed
     * @return int[] any of: course, cm, user
     */
    public static function parse_link(string $text): array {
        global $CFG, $DB;
        $text = trim($text);
        if (!str_starts_with($text, $CFG->wwwroot . '/')) {
            return [];
        }
        $path = (string)parse_url(substr($text, strlen($CFG->wwwroot)), PHP_URL_PATH);
        parse_str((string)parse_url($text, PHP_URL_QUERY), $query);
        $number = fn(string $name): int => is_scalar($query[$name] ?? null) ? (int)$query[$name] : 0;
        $found = match (true) {
            (bool)preg_match('~^/mod/\w+/index\.php$~', $path) => ['course' => $number('id')],
            $path === '/mod/forum/discuss.php' => ['cm' => self::find_activity('forum', 'forum_discussions', $number('d'))],
            str_starts_with($path, '/mod/quiz/') && !$number('cmid') && $number('attempt') =>
                ['cm' => self::find_activity('quiz', 'quiz_attempts', $number('attempt'))],
            $path === '/course/section.php' => [
                'course' => (int)$DB->get_field('course_sections', 'course', ['id' => $number('id')]),
            ],
            str_starts_with($path, '/mod/') => ['cm' => $number('cmid') ?: $number('id')],
            str_starts_with($path, '/user/') => ['user' => $number('id'), 'course' => $number('course')],
            $path === '/course/modedit.php' => ['cm' => $number('update')],
            str_starts_with($path, '/course/') || str_starts_with($path, '/grade/') => ['course' => $number('id')],
            default => ['course' => $number('course') ?: $number('courseid')],
        };
        return array_filter($found);
    }

    /**
     * Finds the activity behind an address that names only a discussion or an attempt.
     *
     * @param string $module name of the activity type
     * @param string $table table of the discussions or attempts
     * @param int $id id in that table
     * @return int id of the course module, 0 when there is none
     */
    private static function find_activity(string $module, string $table, int $id): int {
        global $DB;
        $sql = "SELECT cm.id
                  FROM {{$table}} t
                  JOIN {modules} m ON m.name = :module
                  JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = t.$module
                 WHERE t.id = :id";
        return (int)$DB->get_field_sql($sql, ['module' => $module, 'id' => $id]);
    }

    /**
     * Searches people.
     *
     * @param string $query name, email, username, ID number or address of a profile
     * @param stdClass|null $course only people the person looking may see there
     * @return array[] id, name, detail
     */
    public function people(string $query, ?stdClass $course): array {
        global $DB;
        $query = trim($query);
        if (!$this->viewer->site && !$course) {
            return [];
        }
        $context = $course ? context_course::instance((int)$course->id) : context_system::instance();
        if (!$this->viewer->site && !has_capability('moodle/course:viewparticipants', $context)) {
            return [];
        }
        $identity = fields::for_identity($context, false)->including('id', 'idnumber', 'username', 'email')->with_name();
        $identity = $identity->get_sql('u', true, '', '', false);
        [$join, $joinparams] = $this->limit_people($course);
        $users = [];
        // Exact matches use the indexes of the database. Names are searched only when there is none.
        foreach ($this->match_people($query, fields::get_identity_fields($context, false), $course !== null) as [$where, $params]) {
            $sql = "SELECT {$identity->selects}
                      FROM {user} u
                           {$identity->joins}
                           {$join}
                     WHERE u.deleted = 0 AND u.id <> :guest AND ($where)
                  ORDER BY u.lastname, u.firstname, u.id";
            $params += $joinparams + $identity->params + ['guest' => (int)guest_user()->id];
            $users = $DB->get_records_sql($sql, $params, 0, self::LIMIT);
            if ($users) {
                break;
            }
        }
        $results = [];
        foreach ($users as $user) {
            $details = [];
            foreach (fields::get_identity_fields($context, false) as $field) {
                $details[] = (string)($user->$field ?? '');
            }
            $results[] = [
                'id' => (int)$user->id,
                'name' => fullname($user),
                'detail' => implode(', ', array_filter($details)),
            ];
        }
        return $results;
    }

    /**
     * Limits a search to the people the person looking may see.
     *
     * @param stdClass|null $course the course
     * @return array SQL and parameters
     */
    private function limit_people(?stdClass $course): array {
        if ($this->viewer->site || !$course) {
            return ['', []];
        }
        [$active, $params] = $this->viewer->enrolment_limit($course);
        $join = "JOIN (SELECT DISTINCT ue.userid
                         FROM {user_enrolments} ue
                         JOIN {enrol} e ON e.id = ue.enrolid
                        WHERE e.courseid = :limitcourse $active) enrolled ON enrolled.userid = u.id";
        $params['limitcourse'] = $course->id;
        $groups = $this->viewer->group_limit($course);
        if ($groups !== null) {
            global $DB;
            // An empty list means that nobody may be seen.
            [$insql, $inparams] = $DB->get_in_or_equal($groups ?: [0], SQL_PARAMS_NAMED, 'grp');
            $join .= " JOIN (SELECT DISTINCT gm.userid
                               FROM {groups_members} gm
                              WHERE gm.groupid $insql) members ON members.userid = u.id";
            $params += $inparams;
        }
        return [$join, $params];
    }

    /**
     * Conditions for the search, in the order in which they are tried.
     *
     * @param string $query what was typed
     * @param string[] $identity identity fields the person looking may see
     * @param bool $incourse whether the search stays inside of a course
     * @return array[] pairs of SQL and parameters
     */
    private function match_people(string $query, array $identity, bool $incourse): array {
        global $DB;
        $link = self::parse_link($query);
        if (isset($link['user'])) {
            return [['u.id = :uid', ['uid' => $link['user']]]];
        }
        if ($query === '') {
            // A list of all people of a large site helps nobody and is slow.
            return $incourse ? [['1 = 1', []]] : [];
        }
        $conditions = [];
        $params = [];
        $fields = ['username', 'email', 'idnumber'];
        $fields = $this->viewer->site ? $fields : array_intersect($fields, $identity);
        foreach ($fields as $field) {
            $conditions[] = "u.$field = :typed$field OR u.$field = :lower$field";
            $params += ["typed$field" => $query, "lower$field" => \core_text::strtolower($query)];
        }
        if (preg_match('/^\d{1,18}$/', $query) && $this->viewer->site) {
            $conditions[] = 'u.id = :uid';
            $params['uid'] = (int)$query;
        }
        $phases = $conditions ? [[implode(' OR ', $conditions), $params]] : [];
        $names = [];
        $params = [];
        foreach (array_slice(preg_split('/[\s,]+/u', $query, -1, PREG_SPLIT_NO_EMPTY), 0, 3) as $i => $word) {
            $like = $DB->sql_like_escape($word) . '%';
            $names[] = '(' . $DB->sql_like('u.firstname', ":first$i", false) . ' OR '
                . $DB->sql_like('u.lastname', ":last$i", false) . ')';
            $params += ["first$i" => $like, "last$i" => $like];
        }
        if ($names) {
            $phases[] = [implode(' AND ', $names), $params];
        }
        return $phases;
    }

    /**
     * Whether the current user may inspect the whole site or at least one of the own courses.
     *
     * @return bool
     */
    public function has_course(): bool {
        return $this->viewer->site || $this->courses('') !== [];
    }

    /**
     * Searches courses.
     *
     * @param string $query name, short name, ID number or address
     * @return array[] id, name, detail
     */
    public function courses(string $query): array {
        global $DB;
        $query = trim($query);
        $link = self::parse_link($query);
        if (isset($link['cm'])) {
            $link['course'] = (int)$DB->get_field('course_modules', 'course', ['id' => $link['cm']]);
        }
        $params = ['site' => SITEID];
        if (!empty($link['course'])) {
            $where = 'c.id = :cid';
            $params['cid'] = $link['course'];
        } else {
            $like = '%' . $DB->sql_like_escape($query) . '%';
            $where = $DB->sql_like('c.fullname', ':full', false, false) . ' OR '
                . $DB->sql_like('c.shortname', ':short', false, false) . ' OR c.idnumber = :idnumber';
            $params += ['full' => $like, 'short' => $like, 'idnumber' => $query];
            if (preg_match('/^\d{1,18}$/', $query)) {
                $where .= ' OR c.id = :cid';
                $params['cid'] = (int)$query;
            }
        }
        $sql = "SELECT c.id, c.fullname, c.shortname FROM {course} c WHERE c.id <> :site AND ($where)";
        if (!$this->viewer->site) {
            // Start with the own courses, so that no permission is checked for the whole site.
            $own = array_keys(enrol_get_my_courses(['id']));
            [$insql, $inparams] = $DB->get_in_or_equal($own ?: [0], SQL_PARAMS_NAMED, 'own');
            $sql .= " AND c.id $insql";
            $params += $inparams;
        }
        $results = [];
        // The own courses are few. Their permission is checked first, so that the limit counts only usable courses.
        $limit = $this->viewer->site ? self::LIMIT : 0;
        foreach ($DB->get_records_sql($sql . ' ORDER BY c.shortname, c.id', $params, 0, $limit) as $course) {
            if (count($results) >= self::LIMIT) {
                break;
            }
            $context = context_course::instance((int)$course->id);
            if ($this->viewer->site || has_capability(viewer::INSPECT, $context)) {
                $options = ['context' => $context, 'escape' => false];
                $results[] = [
                    'id' => (int)$course->id,
                    'name' => format_string($course->fullname, true, $options),
                    'detail' => format_string($course->shortname, true, $options),
                ];
            }
        }
        return $results;
    }

    /**
     * Searches activities of a course.
     *
     * @param string $query part of the name, or address of the activity
     * @param stdClass|null $course the course; null if the address tells it
     * @return array[] id, name, detail
     */
    public function activities(string $query, ?stdClass $course): array {
        $link = self::parse_link($query);
        if (!$course) {
            return [];
        }
        $query = \core_text::strtolower(trim($query));
        $results = [];
        foreach (get_fast_modinfo($course)->cms as $cm) {
            $name = format_string($cm->name, true, ['context' => context_module::instance((int)$cm->id), 'escape' => false]);
            $matches = isset($link['cm']) ? (int)$cm->id === $link['cm']
                : ($query === '' || str_contains(\core_text::strtolower($name), $query));
            if (!$matches || !$this->viewer->may_open($cm)) {
                continue;
            }
            $results[] = ['id' => (int)$cm->id, 'name' => $name, 'detail' => $cm->get_module_type_name()->out()];
            if (count($results) >= self::LIMIT) {
                break;
            }
        }
        return $results;
    }

    /**
     * Searches permissions by their name or description.
     *
     * @param string $query part of the name
     * @return array[] name, detail
     */
    public function capabilities(string $query): array {
        $query = \core_text::strtolower(trim($query));
        $results = [];
        foreach (get_all_capabilities() as $capability) {
            $title = get_capability_string($capability['name']);
            $both = $capability['name'] . ' ' . \core_text::strtolower($title);
            if ($query === '' || str_contains($both, $query)) {
                $results[] = ['id' => $capability['name'], 'name' => $title, 'detail' => $capability['name']];
            }
            if (count($results) >= self::LIMIT) {
                break;
            }
        }
        return $results;
    }
}

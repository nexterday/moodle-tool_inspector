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
use moodle_url;
use stdClass;
use tool_inspector\event\inspection_made;

/**
 * Reads the address of a page, checks the rights and prepares the page.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class request {
    /** @var viewer The person looking. */
    public readonly viewer $viewer;
    /** @var stdClass|null The course. */
    public ?stdClass $course = null;
    /** @var stdClass|null The person. */
    public ?stdClass $user = null;
    /** @var int The activity, 0 for none. */
    public int $cmid = 0;
    /** @var string Message about an entry that was not found. */
    public string $notice = '';
    /** @var context Context of the page. */
    public context $context;

    /**
     * Reads the address and stops people without the right.
     *
     * @param string $page name of the page, such as "index"
     * @param bool $siteonly whether the page is for the whole site
     */
    public function __construct(
        /** @var string name of the page */
        public readonly string $page,
        bool $siteonly = false
    ) {
        global $PAGE;
        $this->viewer = new viewer();
        $this->read();
        $this->authorise($siteonly);
        $this->hide_activity();
        $this->resolve_person();
        if ($this->user && !$this->may_see_user()) {
            $this->user = null;
            $this->notice = get_string('notfound', 'tool_inspector');
        }
        $PAGE->set_url($this->url($page));
        $PAGE->set_title(get_string('pluginname', 'tool_inspector'));
        $PAGE->set_heading($this->course
            ? format_string($this->course->fullname, true, ['context' => context_course::instance((int)$this->course->id)])
            : get_string('pluginname', 'tool_inspector'));
        $PAGE->add_body_class('limitedwidth');
    }

    /**
     * Address of a page with the present selection.
     *
     * @param string $page name of the page
     * @param array $extra further parameters
     * @return moodle_url
     */
    public function url(string $page, array $extra = []): moodle_url {
        $params = array_filter([
            'course' => $this->course && !$this->cmid ? (int)$this->course->id : 0,
            'cm' => $this->cmid,
            'user' => $this->user ? (int)$this->user->id : 0,
        ]);
        return new moodle_url("/admin/tool/inspector/{$page}.php", $extra + $params);
    }

    /**
     * Writes the visit to the log.
     */
    public function log(): void {
        inspection_made::create([
            'context' => $this->context,
            'relateduserid' => $this->user ? (int)$this->user->id : null,
            'other' => ['page' => $this->page],
        ])->trigger();
    }

    /**
     * Reads person, course and activity.
     */
    private function read(): void {
        global $DB;
        $start = finder::parse_link(optional_param('start', '', PARAM_RAW_TRIMMED));
        $this->cmid = $start['cm'] ?? optional_param('cm', 0, PARAM_INT);
        $courseid = $start['course'] ?? optional_param('course', 0, PARAM_INT);
        $userid = $start['user'] ?? optional_param('user', 0, PARAM_INT);
        if (isset($start['course']) && !isset($start['cm'])) {
            $this->cmid = 0;
        }
        if ($this->cmid) {
            // The activity decides about the course, whatever else the address says.
            $courseid = (int)$DB->get_field('course_modules', 'course', ['id' => $this->cmid]);
            $this->cmid = $courseid ? $this->cmid : 0;
        }
        if ($courseid && $courseid !== (int)SITEID) {
            $this->course = $DB->get_record('course', ['id' => $courseid]) ?: null;
        }
        if ($userid) {
            $this->user = $DB->get_record('user', ['id' => $userid]) ?: null;
        }
        if (($courseid && !$this->course) || ($userid && !$this->user)) {
            $this->notice = get_string('notfound', 'tool_inspector');
        }
    }

    /**
     * Checks the rights and sets the context of the page.
     *
     * @param bool $siteonly whether the page is for the whole site
     */
    private function authorise(bool $siteonly): void {
        global $PAGE;
        $system = context_system::instance();
        if ($siteonly) {
            $PAGE->set_context($system);
            require_capability(viewer::SITE, $system);
            $this->context = $system;
            return;
        }
        $this->context = $this->course ? context_course::instance((int)$this->course->id) : $system;
        if ($this->course && (!$this->viewer->site || can_access_course($this->course, null, '', true))) {
            require_login($this->course, false);
        } else {
            // Support staff need no access to the course itself.
            $PAGE->set_context($system);
        }
        if ($this->viewer->site) {
            return;
        }
        if ($this->course) {
            require_capability(viewer::INSPECT, $this->context);
        } else if (!(new finder($this->viewer))->has_course()) {
            require_capability(viewer::SITE, $system);
        }
    }

    /**
     * Forgets an activity the person looking may not see. It can also be missing, which is something to explain.
     */
    private function hide_activity(): void {
        $cm = $this->cmid ? get_fast_modinfo($this->course)->cms[$this->cmid] ?? null : null;
        if ($cm && !$this->viewer->may_open($cm)) {
            $this->cmid = 0;
            $this->notice = get_string('notfound', 'tool_inspector');
        }
    }

    /**
     * Whether the person looking may inspect the chosen person.
     *
     * @return bool
     */
    private function may_see_user(): bool {
        if (isguestuser($this->user)) {
            return false;
        }
        if ($this->viewer->site) {
            return true;
        }
        $cm = $this->cmid ? get_fast_modinfo($this->course)->cms[$this->cmid] ?? null : null;
        return $this->course && $this->viewer->may_inspect($this->course, (int)$this->user->id, $cm);
    }

    /**
     * Search for a person when an email address or username was typed instead of an address.
     */
    private function resolve_person(): void {
        global $DB;
        $text = optional_param('start', '', PARAM_RAW_TRIMMED);
        if ($text === '' || finder::parse_link($text) || $this->user) {
            return;
        }
        $found = (new finder($this->viewer))->people(\core_text::substr($text, 0, 200), $this->course);
        if (count($found) === 1) {
            $this->user = $DB->get_record('user', ['id' => $found[0]['id']], '*', MUST_EXIST);
            $this->notice = '';
        } else {
            $this->notice = get_string($found ? 'severalfound' : 'notfound', 'tool_inspector');
        }
    }
}

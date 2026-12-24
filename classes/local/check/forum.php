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

namespace tool_inspector\local\check;

use context_module;
use moodle_url;
use stdClass;
use tool_inspector\local\check;
use tool_inspector\local\check_base;
use tool_inspector\local\finding;
use tool_inspector\local\subject;
use tool_inspector\local\util\permission_explainer;

/**
 * Checks why somebody cannot write in a forum or does not see posts.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class forum extends check_base {
    /** @var string Topic of the findings. */
    protected const TOPIC = finding::USE;
    /** @var bool Part of the quick check for classes. */
    protected const COREACCESS = true;

    #[\Override]
    public function applies(string $scope, subject $subject): bool {
        return $scope === check::PERSON && $subject->is_module('forum');
    }

    #[\Override]
    public function run(subject $subject): array {
        global $DB;
        $forum = $DB->get_record('forum', ['id' => $subject->cm->instance], '*', MUST_EXIST);
        $context = context_module::instance((int)$subject->cm->id);
        $findings = array_merge(
            $this->permissions($subject, $forum, $context),
            $this->dates($subject, $forum, $context),
            $this->groups($subject, $context),
            $this->limits($subject, $forum, $context)
        );
        return $findings ?: [$this->ok('forum_ok')];
    }

    /**
     * Permission to start discussions and to reply.
     *
     * @param subject $subject person, course and activity
     * @param stdClass $forum the forum
     * @param context_module $context the forum
     * @return finding[]
     */
    private function permissions(subject $subject, stdClass $forum, context_module $context): array {
        $start = ['news' => 'mod/forum:addnews', 'qanda' => 'mod/forum:addquestion'][$forum->type] ?? 'mod/forum:startdiscussion';
        $findings = [];
        $reply = $forum->type === 'news' ? 'mod/forum:replynews' : 'mod/forum:replypost';
        foreach (['forum_nostart' => $start, 'forum_noreply' => $reply] as $key => $capability) {
            if (has_capability($capability, $context, $subject->user)) {
                continue;
            }
            if ($findings && $forum->type === 'news') {
                // The information about announcements covers the replies as well.
                break;
            }
            // Announcements are read only for participants on purpose.
            $planned = $key === 'forum_nostart' && $forum->type === 'news';
            $finding = $planned ? $this->info('forum_news') : $this->block($key);
            $finding->evidence('capability', $capability);
            if (has_capability('moodle/role:review', $context)) {
                $finding->steps = permission_explainer::explain($capability, $context, (int)$subject->user->id)->steps;
            }
            $findings[] = $finding->fix(
                new moodle_url('/admin/roles/permissions.php', ['contextid' => $context->id, 'capability' => $capability]),
                get_string('fix_permissions', 'tool_inspector'),
                'moodle/role:override',
                $context
            );
        }
        if ($forum->type === 'single') {
            $findings[] = $this->info('forum_single');
        }
        return $findings;
    }

    /**
     * Cut-off date.
     *
     * @param subject $subject person, course and activity
     * @param stdClass $forum the forum
     * @param context_module $context the forum
     * @return finding[]
     */
    private function dates(subject $subject, stdClass $forum, context_module $context): array {
        if (
            !$forum->cutoffdate || $forum->cutoffdate > $subject->time
            || has_capability('mod/forum:canoverridecutoff', $context, $subject->user)
        ) {
            return [];
        }
        $finding = $this->block('dates_late', $this->date($forum->cutoffdate));
        return [$this->fix_activity($finding->evidence('forum.cutoffdate', $forum->cutoffdate), $subject)];
    }

    /**
     * Separate groups without membership.
     *
     * @param subject $subject person, course and activity
     * @param context_module $context the forum
     * @return finding[]
     */
    private function groups(subject $subject, context_module $context): array {
        $mode = (int)groups_get_activity_groupmode($subject->cm, $subject->course);
        if ($mode === NOGROUPS || has_capability('moodle/site:accessallgroups', $context, $subject->user)) {
            return [];
        }
        $userid = (int)$subject->user->id;
        $groups = groups_get_all_groups((int)$subject->course->id, $userid, (int)$subject->cm->groupingid);
        if ($groups) {
            return $mode === SEPARATEGROUPS ? [$this->info('forum_separate')] : [];
        }
        $finding = $this->block('forum_nogroup');
        return [$this->fix_course($finding, $subject, '/group/index.php', 'fix_groups', 'moodle/course:managegroups')];
    }

    /**
     * Limits: number of posts, one discussion each, question and answer.
     *
     * @param subject $subject person, course and activity
     * @param stdClass $forum the forum
     * @param context_module $context the forum
     * @return finding[]
     */
    private function limits(subject $subject, stdClass $forum, context_module $context): array {
        global $DB;
        $findings = [];
        $userid = $subject->user->id;
        $free = has_capability('mod/forum:postwithoutthrottling', $context, $subject->user);
        if ($forum->blockafter && $forum->blockperiod && !$free) {
            $sql = "SELECT COUNT(p.id)
                      FROM {forum_posts} p
                      JOIN {forum_discussions} d ON d.id = p.discussion
                     WHERE d.forum = ? AND p.userid = ? AND p.created > ?";
            $posts = $DB->count_records_sql($sql, [$forum->id, $userid, $subject->time - $forum->blockperiod]);
            if ($posts >= $forum->blockafter) {
                $findings[] = $this->fix_activity($this->block('forum_limit', (int)$forum->blockafter), $subject);
            }
        }
        if ($forum->type === 'eachuser' && $DB->record_exists('forum_discussions', ['forum' => $forum->id, 'userid' => $userid])) {
            $findings[] = $this->info('forum_eachuser');
        }
        if ($forum->type === 'qanda' && !has_capability('mod/forum:viewqandawithoutposting', $context, $subject->user)) {
            $findings[] = $this->info('forum_qanda');
        }
        return $findings;
    }
}

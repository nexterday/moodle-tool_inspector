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
use tool_inspector\local\check_base;
use tool_inspector\local\finding;
use tool_inspector\local\subject;
use tool_inspector\local\util\task_health;

/**
 * Checks why emails and notifications do not arrive.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class message extends check_base {
    /** @var string Topic of the findings. */
    protected const TOPIC = finding::MESSAGE;

    #[\Override]
    public function run(subject $subject): array {
        $findings = array_merge($this->site($subject->user), $this->account($subject->user), $this->forum($subject));
        if (!array_filter($findings, fn(finding $f) => $f->status === finding::BLOCK)) {
            $findings[] = $this->hint('message_provider');
        }
        return $findings;
    }

    /**
     * Settings of the site that stop all emails.
     *
     * @param stdClass $user the person
     * @return finding[]
     */
    private function site(stdClass $user): array {
        global $CFG, $DB;
        $findings = [];
        if (!empty($CFG->noemailever)) {
            $findings[] = $this->block('message_never')->sensitive()->evidence('noemailever', 1);
        }
        if (email_should_be_diverted((string)$user->email)) {
            $findings[] = $this->block('message_diverted')->sensitive()->evidence('divertallemailsto', $CFG->divertallemailsto);
        }
        if (!$DB->get_field('message_processors', 'enabled', ['name' => 'email'])) {
            $findings[] = $this->block('message_emailoff')
                ->fix('/admin/message.php', get_string('fix_messages', 'tool_inspector'));
        }
        if (task_health::last_cron() < time() - HOURSECS) {
            $findings[] = $this->block('message_cron')
                ->fix('/admin/tool/task/scheduledtasks.php', get_string('fix_tasks', 'tool_inspector'));
        }
        return $findings;
    }

    /**
     * Settings of the account.
     *
     * @param stdClass $user the person
     * @return finding[]
     */
    private function account(stdClass $user): array {
        $states = [
            'message_stopped' => (bool)$user->emailstop,
            'message_noaddress' => (string)$user->email === '' || !validate_email($user->email),
            'message_invalid' => str_ends_with((string)$user->email, '.invalid'),
            'message_bounced' => over_bounce_threshold($user),
            'message_account' => $user->suspended || $user->deleted || $user->auth === 'nologin',
        ];
        $findings = [];
        foreach (array_keys(array_filter($states)) as $key) {
            $findings[] = $this->block($key)->sensitive()->evidence('user.emailstop', $user->emailstop)->fix(
                new moodle_url('/user/editadvanced.php', ['id' => $user->id]),
                get_string('fix_account', 'tool_inspector'),
                'moodle/user:update'
            );
        }
        if ((int)$user->maildigest > 0) {
            $findings[] = $this->info('message_digest')->sensitive()->evidence('user.maildigest', $user->maildigest);
        }
        return $findings;
    }

    /**
     * Subscription and preferences for forum posts.
     *
     * @param subject $subject person, course and activity
     * @return finding[]
     */
    private function forum(subject $subject): array {
        global $DB;
        if (!$subject->is_module('forum')) {
            return [];
        }
        $findings = [];
        $context = context_module::instance((int)$subject->cm->id);
        $forum = $DB->get_record('forum', ['id' => $subject->cm->instance], '*', MUST_EXIST);
        if (
            $subject->viewer->can('mod/forum:viewsubscribers', $context)
            && !\mod_forum\subscriptions::is_subscribed((int)$subject->user->id, $forum, null, $subject->cm)
        ) {
            $findings[] = $this->block('message_unsubscribed')->evidence('forum.forcesubscribe', $forum->forcesubscribe)->fix(
                new moodle_url('/mod/forum/subscribers.php', ['id' => $forum->id]),
                get_string('fix_subscribers', 'tool_inspector'),
                'mod/forum:managesubscriptions',
                $context
            );
        }
        $preference = get_user_preferences('message_provider_mod_forum_posts_enabled', null, $subject->user);
        if ($preference !== null && !in_array('email', explode(',', (string)$preference), true)) {
            $findings[] = $this->block('message_preference')->sensitive()
                ->evidence('message_provider_mod_forum_posts_enabled', $preference);
        }
        $task = task_health::describe('\mod_forum\task\cron_task');
        if ($task && !$task->ok) {
            $findings[] = $this->block('message_forumtask')->step(false, $task->text)
                ->fix('/admin/tool/task/scheduledtasks.php', get_string('fix_tasks', 'tool_inspector'));
        }
        return $findings;
    }
}

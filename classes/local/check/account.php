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

use context_system;
use moodle_url;
use stdClass;
use tool_inspector\local\check_base;
use tool_inspector\local\finding;
use tool_inspector\local\subject;

/**
 * Checks the account: can this person log in and get past the first page at all?
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class account extends check_base {
    /** @var bool Part of the quick check for classes. */
    protected const COREACCESS = true;

    #[\Override]
    public function run(subject $subject): array {
        $user = $subject->user;
        $states = [
            'account_deleted' => (bool)$user->deleted,
            'account_suspended' => (bool)$user->suspended,
            'account_unconfirmed' => !$user->confirmed,
            'account_nologin' => $user->auth === 'nologin',
        ];
        $findings = [];
        foreach (array_keys(array_filter($states)) as $key) {
            $finding = $this->block($key)->sensitive()->evidence('user.auth', $user->auth);
            $findings[] = $this->fix_user($finding, $user);
        }
        if ($findings) {
            return $findings;
        }
        $findings = array_merge($this->login($user), $this->interruptions($user));
        return $findings ?: [$this->ok('account_ok')];
    }

    /**
     * Reasons why the login fails.
     *
     * @param stdClass $user the person
     * @return finding[]
     */
    private function login(stdClass $user): array {
        global $CFG;
        require_once($CFG->libdir . '/authlib.php');
        $findings = [];
        if (!is_enabled_auth($user->auth)) {
            $findings[] = $this->block('account_auth', $user->auth, finding::USE)->sensitive()
                ->evidence('user.auth', $user->auth)
                ->fix('/admin/settings.php?section=manageauths', get_string('fix_auth', 'tool_inspector'));
        }
        if (login_is_lockedout($user)) {
            $findings[] = $this->fix_user($this->block('account_locked', null, finding::USE)->sensitive()
                ->evidence('login_lockout', get_user_preferences('login_lockout', 0, $user)), $user);
        }
        if (!empty($CFG->maintenance_enabled) && !$this->may_in_maintenance($user)) {
            $findings[] = $this->block('account_maintenance', null, finding::USE)
                ->fix('/admin/settings.php?section=maintenancemode', get_string('fix_maintenance', 'tool_inspector'));
        }
        if (!$user->firstaccess && !$user->lastaccess) {
            $findings[] = $this->info('account_never')->sensitive();
        }
        return $findings;
    }

    /**
     * Whether the person may use the site during maintenance.
     *
     * @param stdClass $user the person
     * @return bool
     */
    private function may_in_maintenance(stdClass $user): bool {
        return has_capability('moodle/site:maintenanceaccess', context_system::instance(), $user);
    }

    /**
     * Pages Moodle puts in front of every other page.
     *
     * @param stdClass $user the person
     * @return finding[]
     */
    private function interruptions(stdClass $user): array {
        global $CFG;
        $findings = [];
        if (get_user_preferences('auth_forcepasswordchange', 0, $user)) {
            $findings[] = $this->fix_user($this->block('account_password', null, finding::USE)->sensitive(), $user);
        }
        if (over_bounce_threshold($user)) {
            $findings[] = $this->fix_user($this->block('account_bounce', null, finding::USE)->sensitive()
                ->evidence('email_bounce_count', get_user_preferences('email_bounce_count', 0, $user))
                ->evidence('email_send_count', get_user_preferences('email_send_count', 0, $user)), $user);
        } else if (user_not_fully_set_up($user, true)) {
            $findings[] = $this->fix_user($this->block('account_profile', null, finding::USE)->sensitive(), $user);
        }
        $needed = !$user->policyagreed && !is_siteadmin($user) && $user->auth !== 'webservice';
        if ($needed && (new \core_privacy\local\sitepolicy\manager())->is_defined()) {
            $findings[] = $this->block('account_policy', null, finding::USE)->sensitive()
                ->evidence('sitepolicyhandler', (string)($CFG->sitepolicyhandler ?? ''));
        }
        return $findings;
    }

    /**
     * Adds a link to the account.
     *
     * @param finding $finding the finding
     * @param stdClass $user the person
     * @return finding
     */
    private function fix_user(finding $finding, stdClass $user): finding {
        return $finding->fix(
            new moodle_url('/user/editadvanced.php', ['id' => $user->id]),
            get_string('fix_account', 'tool_inspector'),
            'moodle/user:update'
        );
    }
}

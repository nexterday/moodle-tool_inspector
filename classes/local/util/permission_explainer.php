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

namespace tool_inspector\local\util;

use context;
use stdClass;

/**
 * Explains why somebody has a permission or not, from the same data Moodle uses for its decision.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class permission_explainer {
    /** @var bool Final answer. */
    public bool $allowed = false;

    /** @var string Reason: allowed, notset, prohibited, admin, locked, missing, guest, deleted. */
    public string $reason = 'notset';

    /** @var array[] Path: ok (bool or null), text, level. */
    public array $steps = [];

    /** @var stdClass[] Decisive settings: roleid, contextid, permission. */
    public array $decisive = [];

    /**
     * Explains one permission.
     *
     * @param string $capability the permission
     * @param context $context where
     * @param int $userid the person
     * @return self
     */
    public static function explain(string $capability, context $context, int $userid): self {
        global $CFG;
        $me = new self();
        $info = get_capability_info($capability);
        if (!$info) {
            return $me->stop('missing', false);
        }
        if (!\core_user::get_user($userid, 'id, deleted', IGNORE_MISSING) || \core_user::get_user($userid)->deleted) {
            return $me->stop('deleted', false);
        }
        $exempt = $capability === 'moodle/site:managecontextlocks'
            || (is_siteadmin($userid) && empty($CFG->contextlockappliestoadmin));
        if (!empty($CFG->contextlocking) && $info->captype === 'write' && !$exempt && $context->is_locked()) {
            return $me->stop('locked', false);
        }
        $risky = ((int)$info->riskbitmask & (RISK_XSS | RISK_CONFIG | RISK_DATALOSS)) !== 0;
        if (isguestuser($userid) && ($info->captype === 'write' || $risky)) {
            return $me->stop('guest', false);
        }
        if (is_siteadmin($userid)) {
            return $me->stop('admin', true);
        }
        return $me->walk($capability, $context, $userid);
    }

    /**
     * Ends with a reason that needs no path.
     *
     * @param string $reason the reason
     * @param bool $allowed final answer
     * @return self
     */
    private function stop(string $reason, bool $allowed): self {
        $this->reason = $reason;
        $this->allowed = $allowed;
        $this->steps[] = ['ok' => $allowed, 'text' => get_string('p_' . $reason, 'tool_inspector'), 'level' => 0];
        return $this;
    }

    /**
     * Follows the roles from the closest context up to the site.
     *
     * @param string $capability the permission
     * @param context $context where
     * @param int $userid the person
     * @return self
     */
    private function walk(string $capability, context $context, int $userid): self {
        $paths = [];
        foreach ($context->get_parent_contexts(true) as $parent) {
            $paths[$parent->path] = $parent;
        }
        $assigned = [];
        foreach (get_user_accessdata($userid)['ra'] as $path => $roleids) {
            if (isset($paths[$path])) {
                foreach ($roleids as $roleid) {
                    $assigned[(int)$roleid][] = $paths[$path];
                }
            }
        }
        if (!$assigned) {
            $this->steps[] = ['ok' => false, 'text' => get_string('p_norole', 'tool_inspector'), 'level' => 0];
            return $this;
        }
        $definitions = get_role_definitions(array_keys($assigned));
        $names = role_get_names($context, ROLENAME_BOTH);
        $prohibited = false;
        foreach ($assigned as $roleid => $contexts) {
            $verdict = $this->role($capability, $roleid, $contexts, $paths, $definitions[$roleid] ?? [], $names);
            $prohibited = $prohibited || $verdict === CAP_PROHIBIT;
            $this->allowed = $this->allowed || $verdict === CAP_ALLOW;
        }
        if ($prohibited) {
            $this->allowed = false;
            $this->decisive = array_values(array_filter($this->decisive, fn($d) => $d->permission === CAP_PROHIBIT));
        }
        $this->reason = $prohibited ? 'prohibited' : ($this->allowed ? 'allowed' : 'notset');
        return $this;
    }

    /**
     * Explains one role.
     *
     * @param string $capability the permission
     * @param int $roleid the role
     * @param context[] $contexts where the person has the role
     * @param context[] $paths contexts from the closest one up to the site
     * @param array $definition permissions of the role by path
     * @param stdClass[] $names roles with their names
     * @return int|null permission that decides for this role
     */
    private function role(
        string $capability,
        int $roleid,
        array $contexts,
        array $paths,
        array $definition,
        array $names
    ): ?int {
        $where = implode(', ', array_map(fn(context $c) => $c->get_context_name(false, false, false), $contexts));
        $name = isset($names[$roleid]) ? $names[$roleid]->localname : (string)$roleid;
        $first = count($this->steps);
        $this->steps[] = ['ok' => null, 'text' => '', 'level' => 0];
        $verdict = null;
        foreach ($paths as $path => $parent) {
            $permission = isset($definition[$path][$capability]) ? (int)$definition[$path][$capability] : CAP_INHERIT;
            if ($permission === CAP_INHERIT) {
                continue;
            }
            $counts = $verdict === null || $permission === CAP_PROHIBIT;
            if ($counts) {
                $verdict = $permission;
                $this->decisive[] = (object)['roleid' => $roleid, 'contextid' => (int)$parent->id, 'permission' => $permission];
            }
            $words = [CAP_ALLOW => 'allow', CAP_PREVENT => 'prevent', CAP_PROHIBIT => 'prohibit'];
            $key = 'p_' . ($words[$permission] ?? 'prevent') . ($counts ? '' : '_ignored');
            $this->steps[] = [
                'ok' => $counts ? $permission === CAP_ALLOW : null,
                'text' => get_string($key, 'tool_inspector', $parent->get_context_name(false, false, false)),
                'level' => 1,
            ];
        }
        if ($verdict === null) {
            $this->steps[] = ['ok' => false, 'text' => get_string('p_nowhere', 'tool_inspector'), 'level' => 1];
        }
        $this->steps[$first] = [
            'ok' => $verdict === CAP_ALLOW,
            'text' => get_string('p_role', 'tool_inspector', (object)['role' => strip_tags($name), 'context' => $where]),
            'level' => 0,
        ];
        return $verdict;
    }
}

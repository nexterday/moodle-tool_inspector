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

use context_system;
use stdClass;

/**
 * Explains why a call to a web service fails: every gate in the order in which Moodle checks it.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class webservice_inspector {
    /** @var array[] Steps: ok, text, level. */
    public array $steps = [];

    /**
     * Checks all gates.
     *
     * @param stdClass $service the service
     * @param stdClass $user the person or technical account
     * @param string $function name of the function, empty for none
     * @return self
     */
    public static function inspect(stdClass $service, stdClass $user, string $function): self {
        $me = new self();
        $me->site();
        $me->tokens($service, $user);
        $me->account($user);
        $me->service($service);
        if ($function !== '') {
            $me->function_access($service, $user, $function);
        }
        $me->users($service, $user);
        return $me;
    }

    /**
     * Whether nothing is in the way.
     *
     * @return bool
     */
    public function passes(): bool {
        return !array_filter($this->steps, fn(array $s) => $s['ok'] === false);
    }

    /**
     * Adds a gate.
     *
     * @param bool|null $ok passed, failed or neutral
     * @param string $key name of the string without its prefix
     * @param string|int|null $a value for the string
     */
    private function add(?bool $ok, string $key, string|int|null $a = null): void {
        $this->steps[] = ['ok' => $ok, 'text' => get_string('w_' . $key, 'tool_inspector', $a), 'level' => 0];
    }

    /**
     * Settings of the site.
     */
    private function site(): void {
        global $CFG;
        $on = !empty($CFG->enablewebservices);
        $this->add($on, $on ? 'site' : 'site_off');
        $protocols = array_filter(explode(',', (string)($CFG->webserviceprotocols ?? '')));
        $this->add((bool)$protocols, $protocols ? 'protocols' : 'protocols_off', implode(', ', $protocols));
    }

    /**
     * State of the account.
     *
     * @param stdClass $user the person or technical account
     */
    private function account(stdClass $user): void {
        global $CFG;
        $system = context_system::instance();
        $bad = $user->deleted || $user->suspended || !$user->confirmed || $user->auth === 'nologin';
        $this->add(!$bad, $bad ? 'account_off' : 'account');
        if (!empty($CFG->maintenance_enabled) && !has_capability('moodle/site:maintenanceaccess', $system, $user)) {
            $this->add(false, 'maintenance');
        }
        $allowed = [];
        foreach (array_filter(explode(',', (string)($CFG->webserviceprotocols ?? ''))) as $protocol) {
            $capability = 'webservice/' . $protocol . ':use';
            if (get_capability_info($capability)) {
                $allowed[$capability] = has_capability($capability, $system, $user);
            }
        }
        foreach ($allowed as $capability => $ok) {
            // One protocol is enough, so a missing one is a fault only if there is no other.
            $this->add($ok ?: (in_array(true, $allowed, true) ? null : false), $ok ? 'protocol' : 'protocol_no', $capability);
        }
    }

    /**
     * State of the service.
     *
     * @param stdClass $service the service
     */
    private function service(stdClass $service): void {
        $this->add((bool)$service->enabled, $service->enabled ? 'service' : 'service_off');
    }

    /**
     * Who may use the service.
     *
     * @param stdClass $service the service
     * @param stdClass $user the person or technical account
     */
    private function users(stdClass $service, stdClass $user): void {
        global $DB;
        if ($service->requiredcapability) {
            $ok = has_capability($service->requiredcapability, context_system::instance(), $user);
            $this->add($ok, $ok ? 'required' : 'required_no', $service->requiredcapability);
        }
        if (!$service->restrictedusers) {
            $this->add(true, 'users_all');
            return;
        }
        $allowed = $DB->get_record('external_services_users', ['externalserviceid' => $service->id, 'userid' => $user->id]);
        if (!$allowed) {
            $this->add(false, 'users_no');
            return;
        }
        $this->add(true, 'users_listed');
        if ($allowed->validuntil) {
            // Moodle 4.5 to 5.3 compares this date the wrong way round when a function is called. So no verdict here.
            $this->add(null, 'users_until', userdate($allowed->validuntil, get_string('strftimedatetimeshort', 'langconfig')));
        }
        if ($allowed->iprestriction) {
            $this->add(null, 'users_ip', $allowed->iprestriction);
        }
    }

    /**
     * Tokens of the person. The tokens themselves are never read.
     *
     * @param stdClass $service the service
     * @param stdClass $user the person or technical account
     */
    private function tokens(stdClass $service, stdClass $user): void {
        global $DB;
        $where = ['externalserviceid' => $service->id, 'userid' => $user->id];
        $tokens = $DB->get_records('external_tokens', $where, 'id', 'id, validuntil, iprestriction');
        if (!$tokens) {
            $this->add(false, 'token_none');
            return;
        }
        $valid = array_filter($tokens, fn(stdClass $t) => !$t->validuntil || $t->validuntil > time());
        $this->add((bool)$valid, $valid ? 'token' : 'token_over', count($valid ?: $tokens));
        foreach ($valid as $token) {
            if ($token->iprestriction) {
                $this->add(null, 'token_ip', $token->iprestriction);
            }
        }
    }

    /**
     * Whether the function belongs to the service, and which permissions it asks for.
     *
     * @param stdClass $service the service
     * @param stdClass $user the person or technical account
     * @param string $function name of the function
     */
    private function function_access(stdClass $service, stdClass $user, string $function): void {
        global $DB;
        $record = $DB->get_record('external_functions', ['name' => $function], 'id, name, capabilities');
        if (!$record) {
            $this->add(false, 'function_unknown', $function);
            return;
        }
        $listed = $DB->record_exists('external_services_functions', [
            'externalserviceid' => $service->id,
            'functionname' => $function,
        ]);
        $this->add($listed, $listed ? 'function' : 'function_no', $function);
        foreach (array_filter(array_map('trim', explode(',', (string)$record->capabilities))) as $capability) {
            // The permission may also be given in a course only, so its absence here proves nothing.
            $ok = get_capability_info($capability) && has_capability($capability, context_system::instance(), $user);
            $this->add($ok ? true : null, $ok ? 'capability' : 'capability_no', $capability);
        }
    }
}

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

use moodle_url;
use tool_inspector\local\check;
use tool_inspector\local\check_base;
use tool_inspector\local\finding;
use tool_inspector\local\subject;

/**
 * Lists settings of the site that block or hide something for people, and values fixed in config.php.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class settings extends check_base {
    /** @var string Scope of the check. */
    protected const SCOPE = check::SITE;
    /** @var string Topic of the findings. */
    protected const TOPIC = finding::SITE;

    /** @var string[] Setting => value that has an effect: on, off or set. */
    public const RULES = [
        'forcelogin' => 'on',
        'opentowebcrawlers' => 'off',
        'autologinguests' => 'off',
        'enableavailability' => 'off',
        'enablecompletion' => 'off',
        'enablebadges' => 'off',
        'enablewebservices' => 'off',
        'usecomments' => 'off',
        'messaging' => 'off',
        'enableblogs' => 'off',
        'noemailever' => 'on',
        'divertallemailsto' => 'set',
        'handlebounces' => 'on',
        'lockoutthreshold' => 'set',
        'allowedip' => 'set',
        'blockedip' => 'set',
        'forceloginforprofiles' => 'on',
        'profilesforenrolledusersonly' => 'on',
        'disablegradehistory' => 'on',
        'allowframembedding' => 'off',
        'forceclean' => 'on',
        'sitepolicyhandler' => 'set',
        'maintenance_enabled' => 'on',
    ];

    /** @var string[] Words in names of settings whose value is never shown. */
    private const SECRET = '/pass|secret|key|token|salt|auth|user|host|email|ip$/i';

    #[\Override]
    public function run(subject $subject): array {
        global $CFG;
        $findings = [];
        foreach (self::RULES as $name => $effect) {
            $key = 'setting_' . $name;
            if (!$this->has_effect($name, $effect)) {
                continue;
            }
            $finding = $this->info($key)->evidence($name, $this->safe_value($name));
            if ($this->is_forced($name)) {
                $finding->step(null, get_string('t_forced', 'tool_inspector'));
            } else {
                $finding->fix(
                    new moodle_url('/admin/search.php', ['query' => $name]),
                    get_string('fix_settings', 'tool_inspector')
                );
            }
            $findings[] = $finding;
        }
        $forced = array_keys(array_filter($CFG->config_php_settings ?? [], 'is_scalar'));
        $stored = array_values(array_filter($forced, fn($name) => $this->is_setting((string)$name)));
        if ($stored) {
            $finding = $this->info('setting_forced', count($stored));
            foreach (array_slice($stored, 0, 50) as $name) {
                $finding->step(null, $name);
            }
            $findings[] = $finding;
        }
        return $findings ?: [$this->ok('setting_none')];
    }

    /**
     * Whether a setting has the value that blocks or hides something.
     *
     * @param string $name name of the setting
     * @param string $effect on, off or set
     * @return bool
     */
    private function has_effect(string $name, string $effect): bool {
        global $CFG;
        if (!property_exists($CFG, $name)) {
            return false;
        }
        $filled = !empty($CFG->$name) && (string)$CFG->$name !== '-1';
        return $effect === 'off' ? !$filled : $filled;
    }

    /**
     * Whether a name in config.php also exists in the database, so that the page of the setting shows a fixed value.
     *
     * @param string $name name of the setting
     * @return bool
     */
    private function is_setting(string $name): bool {
        global $DB;
        return $DB->record_exists('config', ['name' => $name]);
    }

    /**
     * Whether config.php fixes the value.
     *
     * @param string $name name of the setting
     * @return bool
     */
    private function is_forced(string $name): bool {
        global $CFG;
        return array_key_exists($name, $CFG->config_php_settings ?? []);
    }

    /**
     * Value of a setting, or a placeholder when it could be a secret.
     *
     * @param string $name name of the setting
     * @return string
     */
    private function safe_value(string $name): string {
        global $CFG;
        return preg_match(self::SECRET, $name) ? '***' : (string)$CFG->$name;
    }
}

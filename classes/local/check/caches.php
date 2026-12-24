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
 * Checks settings of caches, themes and languages that show old content or slow the site down.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class caches extends check_base {
    /** @var string Scope of the check. */
    protected const SCOPE = check::SITE;
    /** @var string Topic of the findings. */
    protected const TOPIC = finding::SITE;

    #[\Override]
    public function run(subject $subject): array {
        global $CFG;
        $findings = [];
        $modes = [
            'cache_designer' => ['themedesignermode', true],
            'cache_js' => ['cachejs', false],
            'cache_templates' => ['cachetemplates', false],
            'cache_strings' => ['langstringcache', false],
        ];
        foreach ($modes as $key => [$setting, $bad]) {
            if (isset($CFG->$setting) && (bool)$CFG->$setting === $bad) {
                $findings[] = $this->warning($key)->evidence($setting, (bool)$CFG->$setting)
                    ->fix(
                        new moodle_url('/admin/search.php', ['query' => $setting]),
                        get_string('fix_settings', 'tool_inspector')
                    );
            }
        }
        $findings = array_merge($findings, $this->stores());
        if (!is_writable($CFG->localcachedir) || !is_writable($CFG->cachedir)) {
            $findings[] = $this->warning('cache_folder')->evidence('localcachedir', $CFG->localcachedir);
        }
        return $findings ?: [$this->ok('cache_ok')];
    }

    /**
     * Cache stores that are configured but do not answer.
     *
     * @return finding[]
     */
    private function stores(): array {
        $findings = [];
        foreach (\core_cache\administration_helper::get_store_instance_summaries() as $name => $store) {
            if (!$store['isready'] && $store['mappings'] > 0) {
                $findings[] = $this->warning('cache_store', $name)->evidence('plugin', $store['plugin'])
                    ->fix('/cache/admin.php', get_string('fix_caches', 'tool_inspector'));
            }
        }
        return $findings;
    }
}

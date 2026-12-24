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

namespace tool_inspector;

use tool_inspector\hook\collect_checks;
use tool_inspector\local\check;
use tool_inspector\local\check\settings;
use tool_inspector\local\check_base;
use tool_inspector\local\finding;
use tool_inspector\local\inspector;
use tool_inspector\local\message_finder;
use tool_inspector\local\registry;
use tool_inspector\local\result;
use tool_inspector\local\subject;
use tool_inspector\local\util\known_bugs;
use tool_inspector\local\viewer;
use tool_inspector\local\webservice_inspector;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\cron::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\settings::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\caches::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\check\site_data::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\webservice_inspector::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\message_finder::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\registry::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\hook\collect_checks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_inspector\local\util\known_bugs::class)]
/**
 * Checks of the whole site, web services, messages and texts.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \tool_inspector\local\check\cron
 * @covers    \tool_inspector\local\check\settings
 * @covers    \tool_inspector\local\check\caches
 * @covers    \tool_inspector\local\check\site_data
 * @covers    \tool_inspector\local\webservice_inspector
 * @covers    \tool_inspector\local\message_finder
 * @covers    \tool_inspector\local\registry
 * @covers    \tool_inspector\hook\collect_checks
 * @covers    \tool_inspector\local\util\known_bugs
 */
final class site_checks_test extends \advanced_testcase {
    /**
     * Inspects the site.
     *
     * @param bool $deep with the slow search
     * @return result
     */
    private function site(bool $deep = false): result {
        $subject = new subject(new viewer());
        $subject->deep = $deep;
        $result = (new inspector())->run(check::SITE, $subject);
        $this->assertNull($result->get('checkfailed'), json_encode($result->get('checkfailed')));
        return $result;
    }

    /**
     * Background tasks, settings and caches.
     */
    public function test_site(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('lastcronstart', 0, 'tool_task');
        $this->assertNotNull($this->site()->get('cron_never'));
        set_config('lastcronstart', time() - DAYSECS, 'tool_task');
        $this->assertNotNull($this->site()->get('cron_late'));
        set_config('lastcronstart', time(), 'tool_task');
        $DB->set_field('task_scheduled', 'lastruntime', time());
        $DB->delete_records('task_adhoc');
        $this->assertNotNull($this->site()->get('cron_ok'));
        $DB->set_field('task_scheduled', 'faildelay', 60, ['classname' => '\core\task\completion_regular_task']);
        $this->assertNotNull($this->site()->get('cron_task'));

        $CFG->enableavailability = 0;
        $CFG->allowedip = '10.0.0.1';
        $CFG->themedesignermode = 1;
        $CFG->config_php_settings['enableavailability'] = 0;
        $result = $this->site();
        $this->assertSame([], array_diff(['setting_enableavailability', 'cache_designer'], array_column($result->findings, 'key')));
        $this->assertNull($result->get('setting_enableavailability')->fixurl);
        $this->assertStringNotContainsString('10.0.0.1', json_encode($result->findings));
        unset($CFG->config_php_settings['enableavailability']);
        $CFG->enableavailability = 1;
        $this->assertNull($this->site()->get('setting_enableavailability'));
    }

    /**
     * The slow search for damaged data.
     */
    public function test_damaged_data(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $result = $this->site(true);
        $this->assertNotNull($result->get('data_ok'), json_encode(array_column($result->findings, 'text')));
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $DB->set_field('context', 'path', null, ['id' => $context->id]);
        $this->assertNotNull($this->site(true)->get('data_contexts'));
        $this->assertNull($this->site()->get('data_contexts'));
        $DB->insert_record('question_categories', (object)['name' => 'Lost', 'contextid' => 99999999, 'info' => '',
            'infoformat' => FORMAT_HTML, 'stamp' => 'x', 'parent' => 0, 'sortorder' => 1]);
        $this->assertNotNull($this->site(true)->get('data_categories'));
        $DB->insert_record('event', (object)['name' => 'Lost', 'description' => '', 'format' => FORMAT_HTML, 'modulename' => 'quiz',
            'instance' => 99999999, 'eventtype' => 'open', 'timestart' => time(), 'timemodified' => time()]);
        $this->assertNotNull($this->site(true)->get('data_events'));
        $DB->insert_record('question_set_references', (object)['usingcontextid' => $context->id, 'component' => 'mod_quiz',
            'questionarea' => 'slot', 'itemid' => 1, 'questionscontextid' => 5, 'filtercondition' => '{"cat":"1,6"}']);
        $this->assertNotNull($this->site(true)->get('data_setreferences'));
    }

    /**
     * Every gate of a web service.
     */
    public function test_webservice(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user();
        $id = $DB->insert_record('external_services', (object)['name' => 'Test', 'enabled' => 1, 'restrictedusers' => 1,
            'timecreated' => time()]);
        $service = $DB->get_record('external_services', ['id' => $id]);
        $texts = fn(string $function = '') => implode("\n", array_column(
            array_filter(webservice_inspector::inspect($service, $user, $function)->steps, fn($step) => $step['ok'] === false),
            'text'
        ));
        $CFG->enablewebservices = 0;
        $CFG->webserviceprotocols = '';
        $closed = $texts('core_course_get_contents');
        foreach (['site_off', 'protocols_off', 'users_no', 'token_none'] as $key) {
            $this->assertStringContainsString(get_string('w_' . $key, 'tool_inspector'), $closed);
        }
        $this->assertStringContainsString('does not belong', $closed);

        $CFG->enablewebservices = 1;
        $CFG->webserviceprotocols = 'rest';
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('webservice/rest:use', CAP_PROHIBIT, $roleid, \context_system::instance());
        role_assign($roleid, $user->id, \context_system::instance());
        $this->assertStringContainsString('webservice/rest:use', $texts());
        assign_capability('webservice/rest:use', CAP_ALLOW, $roleid, \context_system::instance(), true);
        $DB->insert_record('external_services_users', (object)['externalserviceid' => $id, 'userid' => $user->id,
            'timecreated' => time()]);
        $DB->insert_record('external_services_functions', (object)['externalserviceid' => $id,
            'functionname' => 'core_course_get_contents']);
        $token = (object)['token' => 'abcdef0123456789', 'tokentype' => 0, 'userid' => $user->id, 'externalserviceid' => $id,
            'contextid' => SYSCONTEXTID, 'creatorid' => 2, 'timecreated' => time(), 'validuntil' => time() - 10];
        $token->id = $DB->insert_record('external_tokens', $token);
        $this->assertSame(get_string('w_token_over', 'tool_inspector', 1), $texts());
        $DB->set_field('external_tokens', 'validuntil', 0, ['id' => $token->id]);
        $open = webservice_inspector::inspect($service, $user, 'core_course_get_contents');
        $this->assertTrue($open->passes(), json_encode($open->steps));
        $this->assertStringNotContainsString('abcdef', json_encode($open->steps));
        $this->assertStringContainsString('does not exist', $texts('nothing_here'));
    }

    /**
     * The origin of a message, with and without names in it.
     */
    public function test_messages(): void {
        $find = fn(string $text) => message_finder::find($text)[0] ?? null;
        $found = $find('Sorry, but you do not currently have permissions to do that (Manage activities).');
        $this->assertSame('nopermissions', $found['key']);
        $this->assertNotSame('', $found['explanation']);
        $this->assertSame([], message_finder::find('Qwertz uiopü asdfgh yxcvbn'));
        $this->assertSame([], message_finder::find('No'));
    }

    /**
     * The gate for other plugins.
     */
    public function test_gate(): void {
        $hook = new collect_checks();
        $before = count(registry::get_checks());
        $this->assertGreaterThan(20, $before);
        $names = array_map(fn(check $c) => $c->get_name(), registry::get_checks());
        $this->assertSame($names, array_unique($names));
        $extra = $this->createMock(check::class);
        $hook->add_check($extra);
        $this->redirectHook(collect_checks::class, fn(collect_checks $h) => $h->add_check($extra));
        $this->assertCount($before + 1, registry::get_checks());
    }

    /**
     * Known bugs name a version, and the answer follows the version of the site.
     */
    public function test_known_bugs(): void {
        $this->assertTrue(known_bugs::affects('MDL-86691', '5.0.6+ (Build: 20260101)'));
        $this->assertFalse(known_bugs::affects('MDL-86691', '5.0.7'));
        $this->assertFalse(known_bugs::affects('MDL-86691', '4.5.8'));
        $this->assertFalse(known_bugs::affects('MDL-86691', '5.3.1'));
        $this->assertTrue(known_bugs::affects('MDL-72574', '5.3.1'));
        foreach (array_keys(known_bugs::BUGS) as $id) {
            $this->assertMatchesRegularExpression('/^MDL-\d+$/', $id);
            $this->assertStringContainsString($id, known_bugs::describe($id));
        }
    }

    /**
     * Every text that the code asks for exists, and every text is in use.
     */
    public function test_texts(): void {
        $string = [];
        require(__DIR__ . '/../lang/en/tool_inspector.php');
        $used = [];
        $root = realpath(__DIR__ . '/..');
        $source = '';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root)) as $file) {
            $path = $file->getPathname();
            if (preg_match('~\.(php|js|mustache)$~', $path) && !preg_match('~/(lang|tests|build|\.git)/~', $path)) {
                $source .= file_get_contents($path);
            }
        }
        preg_match_all("~get_string\('([\w:]+)',\s*'tool_inspector'~i", $source, $first);
        preg_match_all('~{{#str}}\s*([\w:]+)\s*,\s*tool_inspector~', $source, $second);
        preg_match_all("~->(?:block|ok|info|warning|hint)\('(\w*[a-z0-9])'~", $source, $third);
        preg_match_all("~'(fix_\w+)'~", $source, $fourth);
        $used = array_merge($first[1], $second[1], array_map(fn($k) => 'f_' . $k, $third[1]), $fourth[1]);
        foreach (array_keys(settings::RULES) as $name) {
            $used[] = 'f_setting_' . $name;
        }
        foreach (registry::get_checks() as $check) {
            $used[] = 'check_' . $check->get_name();
        }
        $this->assertSame([], array_values(array_diff(array_unique($used), array_keys($string))));
        // Names of findings and gates also appear as plain values in the code.
        $unused = array_filter(array_keys($string), function (string $key) use ($used, $source): bool {
            $short = preg_replace('/^(f|r|w|p|t|m|p_reason|check|page|intro|topic|state|certainty|step|verdict|proof)_/', '', $key);
            return !in_array($key, $used, true) && !str_contains($source, "'{$short}'") && !str_contains($source, "'{$key}'")
                && !preg_match('/^(inspector:|privacy:|pluginname|f_restrict_|f_files_|f_quizcheck_image_|p_|r_restrict_)/', $key);
        });
        $this->assertSame([], array_values($unused));
    }
}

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

use context_course;
use context_module;
use tool_inspector\local\check;
use tool_inspector\local\check_base;
use tool_inspector\local\finding;
use tool_inspector\local\subject;
use tool_inspector\local\util\html_files;

/**
 * Checks files and images in texts of the course and its activities.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class files extends check_base {
    /** @var string Scope of the check. */
    protected const SCOPE = check::CONTENT;
    /** @var string Topic of the findings. */
    protected const TOPIC = finding::CONTENT;
    /** @var int Largest number of files checked for each course. */
    private const LIMIT = 2000;

    #[\Override]
    public function applies(string $scope, subject $subject): bool {
        return $scope === check::CONTENT && $subject->course !== null;
    }

    #[\Override]
    public function run(subject $subject): array {
        $findings = [];
        $modinfo = get_fast_modinfo($subject->course);
        if (!$subject->cmid) {
            $context = context_course::instance((int)$subject->course->id);
            foreach ($modinfo->get_section_info_all() as $section) {
                $problems = html_files::problems(
                    (string)$section->summary,
                    (int)$context->id,
                    'course',
                    'section',
                    (int)$section->id
                );
                $name = $this->name(get_section_name($subject->course, $section));
                $findings = array_merge($findings, $this->report($problems, $name));
            }
        }
        foreach ($modinfo->cms as $cm) {
            if ($subject->cmid && (int)$cm->id !== $subject->cmid) {
                continue;
            }
            $findings = array_merge($findings, $this->activity($cm));
        }
        return $findings ?: [$this->ok('files_ok')];
    }

    /**
     * Checks the texts and files of one activity.
     *
     * @param \cm_info $cm the activity
     * @return finding[]
     */
    private function activity(\cm_info $cm): array {
        global $DB;
        $context = context_module::instance((int)$cm->id);
        $name = $this->name($cm->name, $context);
        $component = 'mod_' . $cm->modname;
        $problems = [];
        if (plugin_supports('mod', $cm->modname, FEATURE_MOD_INTRO, true)) {
            $intro = $DB->get_field($cm->modname, 'intro', ['id' => $cm->instance]);
            $problems = html_files::problems((string)$intro, (int)$context->id, $component, 'intro', 0);
        }
        if ($cm->modname === 'page') {
            $content = $DB->get_field('page', 'content', ['id' => $cm->instance]);
            $problems += html_files::problems((string)$content, (int)$context->id, $component, 'content', 0);
        }
        if ($cm->modname === 'book') {
            foreach ($DB->get_records('book_chapters', ['bookid' => $cm->instance], 'pagenum', 'id, content') as $chapter) {
                $problems += html_files::problems(
                    (string)$chapter->content,
                    (int)$context->id,
                    $component,
                    'chapter',
                    (int)$chapter->id
                );
            }
        }
        if (in_array($cm->modname, ['resource', 'folder'], true)) {
            $files = get_file_storage()->get_area_files(
                $context->id,
                $component,
                'content',
                false,
                'id',
                false,
                0,
                0,
                self::LIMIT
            );
            if (!$files) {
                $problems['nofile'] = $name;
            }
            foreach ($files as $file) {
                if (!html_files::is_stored($file)) {
                    $problems['lost'] = $file->get_filename();
                }
            }
        }
        $findings = $this->report($problems, $name);
        foreach ($findings as $finding) {
            $finding->evidence('course_modules.id', $cm->id);
            $finding->fix(
                new \moodle_url('/course/modedit.php', ['update' => $cm->id]),
                get_string('fix_activity', 'tool_inspector'),
                'moodle/course:manageactivities',
                $context
            );
        }
        return $findings;
    }

    /**
     * Turns problems into findings.
     *
     * @param string[] $problems problem => file
     * @param string $place name of the activity or section
     * @return finding[]
     */
    private function report(array $problems, string $place): array {
        $findings = [];
        foreach ($problems as $problem => $file) {
            $findings[] = $this->warning('files_' . $problem, ['file' => $file, 'place' => $place]);
        }
        return $findings;
    }
}

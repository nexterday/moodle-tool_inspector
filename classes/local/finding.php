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
use moodle_url;

/**
 * One result of a check: what was found, how certain it is and where to fix it.
 *
 * @package   tool_inspector
 * @copyright 2026 Nexterday {@link https://github.com/Nexterday}
 * @author    Nexterday
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class finding {
    /** @var string Something is in the way. */
    public const BLOCK = 'block';
    /** @var string Checked and fine. */
    public const OK = 'ok';
    /** @var string A path that gives access, or a neutral fact. */
    public const INFO = 'info';
    /** @var string Damaged or unusual, but not proven to be the cause. */
    public const WARNING = 'warning';
    /** @var string Worth checking, nothing was proven. */
    public const HINT = 'hint';
    /** @var string The check could not decide. */
    public const UNKNOWN = 'unknown';

    /** @var string Proven by stored data or by the check of Moodle itself. */
    public const CONFIRMED = 'confirmed';
    /** @var string Fits the data, but another cause is possible. */
    public const LIKELY = 'likely';
    /** @var string Another plugin gave this reason. */
    public const REPORTED = 'reported';

    /** @var string Topic: opening the course or activity. */
    public const ACCESS = 'access';
    /** @var string Topic: using an activity that can be opened. */
    public const USE = 'use';
    /** @var string Topic: grades. */
    public const GRADE = 'grade';
    /** @var string Topic: completion. */
    public const COMPLETION = 'completion';
    /** @var string Topic: messages. */
    public const MESSAGE = 'message';
    /** @var string Topic: blocks. */
    public const BLOCKS = 'blocks';
    /** @var string Topic: content and structure. */
    public const CONTENT = 'content';
    /** @var string Topic: the site. */
    public const SITE = 'site';

    /** @var string Certainty of the finding. */
    public string $certainty = self::CONFIRMED;

    /** @var array[] Conditions or steps below the finding: level, ok (bool or null), text. */
    public array $steps = [];

    /** @var array[] Stored values, for people who may see them: label, value. */
    public array $evidence = [];

    /** @var moodle_url|null Page with the responsible setting. */
    public ?moodle_url $fixurl = null;

    /** @var string Name of the page with the setting. */
    public string $fixlabel = '';

    /** @var bool Whether the person looking may use that page. */
    public bool $canfix = false;

    /** @var string Identifier of a known Moodle bug that fits. */
    public string $bug = '';

    /** @var bool Hidden from people without rights on the whole site. */
    public bool $sensitive = false;

    /** @var string the failed conditions in short, safe to show in lists */
    public string $detail = '';

    /** @var string Plain sentence for the person concerned. */
    public string $reply = '';

    /**
     * Creates a finding.
     *
     * @param string $key stable name of the finding
     * @param string $status one of the status constants
     * @param string $text plain sentence, not escaped
     * @param string $topic one of the topic constants
     */
    public function __construct(
        /** @var string stable name of the finding */
        public string $key,
        /** @var string one of the status constants */
        public string $status,
        /** @var string plain sentence, not escaped */
        public string $text,
        /** @var string one of the topic constants */
        public string $topic = self::ACCESS
    ) {
    }

    /**
     * Sets the certainty.
     *
     * @param string $certainty one of the certainty constants
     * @return self
     */
    public function certainty(string $certainty): self {
        $this->certainty = $certainty;
        return $this;
    }

    /**
     * Points to the page with the responsible setting.
     *
     * @param moodle_url|string $url address of the page
     * @param string $label name of the page
     * @param string|null $capability permission needed there; null means administrators only
     * @param context|null $context context of that permission
     * @return self
     */
    public function fix(moodle_url|string $url, string $label, ?string $capability = null, ?context $context = null): self {
        $this->fixurl = $url instanceof moodle_url ? $url : new moodle_url($url);
        $this->fixlabel = $label;
        $this->canfix = has_capability($capability ?? 'moodle/site:config', $context ?? \context_system::instance());
        return $this;
    }

    /**
     * Adds a stored value that proves the finding.
     *
     * @param string $label name of the setting or field
     * @param string|int|float|bool|null $value stored value
     * @return self
     */
    public function evidence(string $label, string|int|float|bool|null $value): self {
        $value = is_bool($value) ? ($value ? 'true' : 'false') : ($value === null ? 'null' : (string)$value);
        $this->evidence[] = ['label' => $label, 'value' => \core_text::substr($value, 0, 300)];
        return $this;
    }

    /**
     * Adds a step or condition below the finding.
     *
     * @param bool|null $ok passed, failed or neutral
     * @param string $text plain sentence
     * @param int $level depth in the tree
     * @return self
     */
    public function step(?bool $ok, string $text, int $level = 0): self {
        $this->steps[] = ['ok' => $ok, 'text' => $text, 'level' => $level];
        return $this;
    }

    /**
     * Marks details of an account or of the site that only people with rights on the whole site may see.
     *
     * @return self
     */
    public function sensitive(): self {
        $this->sensitive = true;
        return $this;
    }

    /**
     * Links a known Moodle bug, if this site runs an affected version.
     *
     * @param string $id ticket, such as MDL-12345
     * @return self
     */
    public function bug(string $id): self {
        if (util\known_bugs::affects($id)) {
            $this->bug = $id;
        }
        return $this;
    }
}

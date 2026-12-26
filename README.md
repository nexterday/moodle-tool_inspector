*Made especially for Alex!*

# Inspector

**Why can't they see it?**

[![Moodle Plugin CI](https://github.com/nexterday/moodle-tool_inspector/actions/workflows/ci.yml/badge.svg)](https://github.com/nexterday/moodle-tool_inspector/actions/workflows/ci.yml)
[![Latest release](https://img.shields.io/github/v/release/nexterday/moodle-tool_inspector)](https://github.com/nexterday/moodle-tool_inspector/releases)
[![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)](version.php)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL%20v3%20or%20later-blue)](LICENSE)

Inspector is an administration tool for Moodle. It explains why a person can or cannot see a course, an activity or a grade,
names the permission, date, group or setting that decides, and links to the page where it can be changed.

It works with fixed rules on the data of the site. It uses no AI and no outside service, and it never changes a setting, a
grade or a membership.

![Result for one person: the quiz is blocked by a group restriction and an opening date](docs/images/person.png)

## What it answers

| Page | Question | For |
|---|---|---|
| **One person** | Why can this person (not) open or use this? Why is the grade, tick, block or email missing? Why do they still see the old course? | Teachers, support |
| **Whole class** | Who cannot open this activity, grouped by cause? | Teachers, support |
| **Course health** | What is broken: images, files, quiz questions, question banks, gradebook, section order, cache? | Teachers, support |
| **Permissions** | Which role, in which place, allows or forbids this? | Teachers, administrators |
| **Site** | Which settings, background tasks, caches or damaged data affect everybody? | Administrators |
| **Web services** | At which condition does a call fail? | Administrators |
| **Messages** | What does this error message mean, and which plugin does it belong to? | Administrators |

Each result for a person comes with a **ready reply** in plain words and a **report for a ticket**.

<details>
<summary>More screenshots</summary>

**Whole class:** 5,002 people, grouped by cause

![Whole class](docs/images/class.png)

**Course health**

![Course health](docs/images/health.png)

**Permissions**

![Permissions](docs/images/permission.png)

**Dark mode**

![Dark mode](docs/images/person-dark.png)

</details>

## How sure is an answer?

| Mark | Meaning |
|---|---|
| **Confirmed** | The stored data or Moodle's own check proves it. The stored values can be shown. |
| **Likely** | The data fits, but Moodle's own answer does not confirm it. |
| **Reported by a plugin** | Another plugin gave this reason. |
| **Hint** | No cause, only something worth looking at. |

Inspector compares its result with Moodle's own answer. If Moodle refuses access and no cause was found, it says so. If a check
fails, it says that this area was not checked. Every result lists what was checked.

## Coverage

The checks were designed around 37 known problems from the Moodle tracker, the source code, documentation and support forums.
For each case marked as tested, an automated test creates the fault and expects the right explanation. For emails that were sent
but never arrived, that is only a hint: the reason lies outside of Moodle.

| Area | Known cases | Tested |
|---|---|---|
| Access | 9 | 7 |
| Grades | 7 | 7 |
| Completion | 3 | 3 |
| Questions | 7 | 6 |
| Site and data | 8 | 6 |
| Emails | 2 | 2 |
| Web services | 1 | 1 |
| **Total** | **37** | **32** |

The cases were picked because they are frequent or strange. The numbers are **not** a success rate for support requests. The five
other cases, and everything else Inspector cannot see, are listed under [limits](docs/limitations.md).

## Requirements

* Moodle 4.5 to 5.3
* PHP 8.1 or later, as required by the Moodle version
* PostgreSQL, MariaDB or MySQL. The tests run on PostgreSQL and MariaDB.

## Installation

1. Download `tool_inspector-v<version>.zip` from the [releases](https://github.com/nexterday/moodle-tool_inspector/releases). The
   file next to it with the ending `.sha256` holds the checksum.
2. Upload the ZIP under *Site administration > Plugins > Install plugins*, or unpack it to `admin/tool/inspector`
   (Moodle 5.1 and later: `public/admin/tool/inspector`) and open *Site administration > Notifications*.

There is nothing to configure. Inspector appears under *Site administration > Reports > Inspector*, in the menu of courses and
activities, and in profiles.

## Permissions

| Capability | Default roles | Allows |
|---|---|---|
| `tool/inspector:inspect` | Teacher, manager | People and content of an own course |
| `tool/inspector:viewevidence` | Manager | Stored values behind a finding |
| `tool/inspector:inspectsite` | Manager | Everybody, the site, web services, messages |

Inspector also respects Moodle's own rules for the person looking: separate groups, hidden grades, anonymous marking, hidden
activities and logs. Teachers learn that something about an account is in the way, but not what.

## Large sites

People, courses and activities are found by typing or by pasting a link. Whole classes are checked in small steps in the browser.

Measured on a test site with 300,000 accounts and 1,000,000 log entries, Moodle 5.3 and PostgreSQL on one laptop:

| Task | Time |
|---|---|
| Find a person | under 0.3 seconds |
| Explain one person and activity | under 0.2 seconds |
| Check 5,002 people for one activity | about 55 seconds |

Larger sites and other servers will give other numbers.

## Privacy

Inspector has no database tables and stores no results. It writes one entry to the Moodle log for each inspection, so
administrators can see who looked at whom.

## Quality

| What | How much (version 1.0.1) |
| --- | --- |
| Unit tests | 81 tests with 2,504 checks, on Moodle 4.5 with MariaDB, 5.0 and 5.3 with PostgreSQL |
| Browser tests | 8 scenarios with 125 steps in Chrome, on Moodle 4.5, 5.0 and 5.3 |
| Trial on a running site | 288 answers for 24 people and 12 activities compared with Moodle, none wrong |

Not tested: MySQL, and support requests of a real site. These numbers do not replace a trial on your own site. The [test plan](docs/TEST_PLAN.md) says how to repeat the tests.

## Documentation

* [Guide for teachers](docs/teachers.md)
* [Guide for technical support](docs/support.md)
* [Guide for administrators](docs/administrators.md)
* [Guide for developers](docs/developers.md): let a plugin explain itself in Inspector
* [Limits](docs/limitations.md)
* [Changelog](CHANGELOG.md) and [upgrade notes](UPGRADING.md)

## Help and contributions

See [SUPPORT.md](SUPPORT.md), [CONTRIBUTING.md](CONTRIBUTING.md) and, for security problems, [SECURITY.md](SECURITY.md).

## License

GNU General Public License v3 or later, see [LICENSE](LICENSE). Copyright 2026 [Nexterday](https://github.com/Nexterday).

Use at your own risk.

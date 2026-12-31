*Made especially for Alex!*

# Inspector

Explains why a person can or cannot see something in Moodle.

"I cannot see the quiz" is a common message before an exam. The cause can be a date, a group, a hidden section, an ended enrolment
or a missing permission, and each is set on another page. Inspector checks them all for one person. It names the cause in
plain words and links to the page where it can be changed.

It is made for teachers, support staff and administrators. It only reads: it never changes a setting, a grade or a membership.

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/figure-1-dark.svg"><img src="docs/images/figure-1-light.svg" width="100%" alt="Figure 1. A tree of causes for the question why Anna cannot see the quiz. Course, activity and permission are in order. The restriction blocks her: the quiz is only for group B, and Anna is in group A. It can be changed in the quiz settings under Restrict access."></picture>

*Figure 1. Inspector follows every possible cause until it reaches the one setting that decides. The case is an example.*

## Use

| Page | Question |
|:--|:--|
| One person | Why can this person not open this? |
| Whole class | Who cannot open this activity, and why? |
| Course health | What is broken in this course? |
| Permissions | Which role allows or forbids this? |
| Site | Which setting or task affects everybody? |
| Web services | Why does a call from another system fail? |
| Messages | What does this error message mean? |

Teachers use the first four pages, for their own courses. The others are for administrators.

A result for one person also has a short reply to send to the student, and a report for a support ticket.

## Method

Inspector works with fixed rules on the data of the site. It uses no AI and no outside service.

It compares its result with Moodle's own answer and says [how sure it is](docs/reference.md#how-sure-is-an-answer). If Moodle refuses
access and no cause was found, it says that too. Teachers see only what Moodle lets them see: hidden grades and other groups stay hidden.

## Limits

Inspector cannot see the browser, the network, the mail provider or an outside login system. It shows the state of now; past changes
are visible only while the log has them. Five of the 37 known problems behind its rules are not covered by a test. The
[limits](docs/limitations.md) name them all.

## Evidence

Version 1.0.1 passes 81 unit tests and 8 browser scenarios on Moodle 4.5, 5.0 and 5.3. On a running site, 288 answers for 24 people and
12 activities were compared with Moodle, and none was wrong.

On a test site with 300,000 accounts, one person was explained in under 0.2 seconds. A class of 5,002 people took about 55
seconds.[^1]

Not tested: MySQL, and support requests of a real site. The [test plan](docs/TEST_PLAN.md) says how to repeat the tests.

## Operation

Install a [release](https://github.com/nexterday/moodle-tool_inspector/releases) under *Site administration > Plugins > Install
plugins*. There is nothing to configure. Inspector appears under *Site administration > Reports*, in the menu of courses and
activities, and in profiles.

It stores no results. Each inspection leaves one entry in the Moodle log, so administrators can see who looked at whom.

Guides: [teachers](docs/teachers.md), [support](docs/support.md), [administrators](docs/administrators.md),
[reference with screenshots](docs/reference.md). See also [changes](CHANGELOG.md), [upgrading](UPGRADING.md), [help](SUPPORT.md),
[contributing](CONTRIBUTING.md) and the [security policy](SECURITY.md).

[^1]: Moodle 5.3 with PostgreSQL on one laptop. Other servers will give other numbers.

## Colophon

| Checks on `main` | Current release | Moodle | Licence |
|:--|:--|:--|:--|
| [![Result of the latest checks](https://img.shields.io/github/actions/workflow/status/nexterday/moodle-tool_inspector/ci.yml?branch=main&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-tool_inspector/actions/workflows/ci.yml) | [![Latest release](https://img.shields.io/github/v/release/nexterday/moodle-tool_inspector?include_prereleases&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-tool_inspector/releases) | 4.5 to 5.3 | [GNU GPL v3 or later](LICENSE) |

Copyright 2026 [Nexterday](https://github.com/nexterday). Provided without warranty. Use at your own risk.

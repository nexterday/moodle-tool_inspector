*Made especially for Alex!*

# Inspector

Explains why a person can or cannot see something in Moodle.

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/overview-dark.svg"><img src="docs/images/overview-light.svg" width="100%" alt="Anna cannot see the quiz. Without Inspector there are six places to look at: enrolment, roles, groups, section, dates and restrictions. Inspector shows one page: Anna is enrolled and may see it, the dates are fine, but the quiz is only for group B, and Anna is in group A."></picture>

It is made for teachers, support staff and administrators. They find it in the menu of courses and activities, in profiles and under
*Site administration > Reports*. It only reads: it never changes a setting, a grade or a membership.

## What happens when ...

Five cases, always drawn as the page with the result: a tick is in order, a cross is in the way. Names and numbers are examples.

### ... a student cannot see the quiz?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-person-dark.svg"><img src="docs/images/scene-person-light.svg" width="100%" alt="Three steps. Anna writes: I cannot see the quiz. Inspector shows that enrolment and dates are in order, but the quiz is only for group B. A short reply to Anna is ready to copy."></picture>

**Teacher:** changes the group or the restriction, and sends the reply. [Step by step](docs/teachers.md#i-cannot-see-the-quiz)

### ... many people cannot open it?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-class-dark.svg"><img src="docs/images/scene-class-light.svg" width="100%" alt="Three steps. A teacher checks all 120 people of a course for one quiz. 17 of them cannot open it: 14 are not in group B, and 3 have an enrolment that ended. The teacher puts the 14 into the group and checks again. Only the 3 remain."></picture>

**Teacher:** repairs one cause at a time. With separate groups, only the own groups are listed.
[Check the whole class](docs/teachers.md#check-the-whole-class)

### ... the quiz opens only tomorrow?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-moment-dark.svg"><img src="docs/images/scene-moment-light.svg" width="100%" alt="Three steps. Today two things keep Tom out of the quiz: it opens tomorrow at 9:00, and it is only for group B. The teacher chooses tomorrow at 9:00 as the moment. The date is then in order, but the group still blocks, and the teacher can repair it today."></picture>

**Teacher:** looks the day before. Only dates are calculated for the other moment, everything else is taken as it is now.
[Check another moment](docs/teachers.md#check-another-moment)

### ... a teacher may not know the cause?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-private-dark.svg"><img src="docs/images/scene-private-light.svg" width="100%" alt="Three steps. A teacher inspects Mia, whose account is suspended. The teacher only learns that something about the account is in the way. The reply for Mia says that somebody is looking into it. An administrator sees that the account is suspended and opens it with a button."></picture>

**Teacher:** passes the case on. Hidden grades and other groups stay hidden too.
[What you do not see](docs/teachers.md#what-you-do-not-see)

### ... Inspector finds nothing?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-unknown-dark.svg"><img src="docs/images/scene-unknown-light.svg" width="100%" alt="Three steps. Moodle refuses access, enrolment and dates are in order, and Inspector says that the cause is unknown. The student tries a second browser without extensions. If that does not help, a report for a ticket goes to the people who look after the theme or another plugin."></picture>

**Support:** compares with a second browser, then asks further. [If nothing is found](docs/support.md#if-nothing-is-found)

## Which page for which question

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

## How it decides

Inspector works with fixed rules on the data of the site. It uses no AI and no outside service.

It compares its result with Moodle's own answer and says [how sure it is](docs/reference.md#how-sure-is-an-answer). If Moodle refuses
access and no cause was found, it says that too. Teachers see only what Moodle lets them see: hidden grades and other groups stay hidden.

## What it cannot do

Inspector cannot see the browser, the network, the mail provider or an outside login system. It shows the state of now; past changes
are visible only while the log has them. Five of the 37 known problems behind its rules are not covered by a test. The
[limits](docs/limitations.md) name them all.

## Evidence

Version 1.0.2 passes 82 unit tests and 8 browser scenarios on Moodle 4.5 and 5.3; the version before it passed on 5.0 too. On a
running site, 288 answers of 1.0.1 for 24 people and 12 activities were compared with Moodle, and none was wrong.

On a test site with 300,000 accounts, one person was explained in under 0.2 seconds. A class of 5,002 people took about 55
seconds.[^1]

Not tested: MySQL, and support requests of a real site. The [test plan](docs/TEST_PLAN.md) says how to repeat the tests.

## Set it up

1. Install a [release](https://github.com/nexterday/moodle-tool_inspector/releases) under *Site administration > Plugins > Install
   plugins*. There is nothing to configure.
2. Open a quiz as a teacher and choose *More > Inspector*.
3. To give it to a support team, create a role as described for [administrators](docs/administrators.md#who-may-use-it).

It stores no results. Each inspection leaves one entry in the Moodle log, so administrators can see who looked at whom.

| You want to | Page |
|:--|:--|
| Help your own students | [Guide for teachers](docs/teachers.md) |
| Answer tickets | [Guide for support](docs/support.md) |
| Decide who may use it, and check the site | [Guide for administrators](docs/administrators.md) |
| See screenshots, permissions and figures | [Reference](docs/reference.md) |

See also [changes](CHANGELOG.md), [upgrading](UPGRADING.md), [help](SUPPORT.md), [contributing](CONTRIBUTING.md) and the
[security policy](SECURITY.md).

[^1]: Moodle 5.3 with PostgreSQL on one laptop. Other servers will give other numbers.

## Colophon

| Checks on `main` | Current release | Moodle | Licence |
|:--|:--|:--|:--|
| [![Result of the latest checks](https://img.shields.io/github/actions/workflow/status/nexterday/moodle-tool_inspector/ci.yml?branch=main&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-tool_inspector/actions/workflows/ci.yml) | [![Latest release](https://img.shields.io/github/v/release/nexterday/moodle-tool_inspector?include_prereleases&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-tool_inspector/releases) | 4.5 to 5.3 | [GNU GPL v3 or later](LICENSE) |

Copyright 2026 [Nexterday](https://github.com/nexterday). Provided without warranty. Use at your own risk.

# Inspector: reference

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
other cases, and everything else Inspector cannot see, are listed under [limits](limitations.md).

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

## Screenshots

One person:

![Result for one person: the quiz is blocked by a group restriction and an opening date](images/person.png)

Whole class, 5,002 people grouped by cause:

![Whole class](images/class.png)

Course health:

![Course health](images/health.png)

Permissions:

![Permissions](images/permission.png)

Dark mode:

![Dark mode](images/person-dark.png)

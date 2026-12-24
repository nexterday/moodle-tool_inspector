# Guide for administrators

## Who may use it

By default, teachers with editing rights can inspect people and content of their courses. Managers can inspect the whole site.
To give it to a support team, create a role in the system context with these permissions:

* `tool/inspector:inspectsite` and `tool/inspector:viewevidence`
* `moodle/site:configview` to open the administration menu
* `moodle/grade:viewall`, `moodle/grade:viewhidden`, `report/progress:view` and `report/log:view`, if support shall explain grades,
  completion and recent changes

Inspector explains only what the person looking may see in Moodle. Without the permissions for grades, it says that grades are
protected.

To keep the tool away from teachers, remove `tool/inspector:inspect` from their role.

## Site

The page **Site** shows:

* background tasks that never ran, run late or fail
* settings that block or hide something for everybody. This is not a list of mistakes: many are set on purpose
* settings fixed in `config.php`, which cannot be changed on the settings pages
* caches that are switched off or do not answer
* missing plugins and unfinished upgrades

**Search the whole site for damaged data** reads large tables: damaged places in the permission system, question categories
without a home, random questions that point to the wrong place, orphaned calendar events. Run it at a quiet time on a very large site.

Where Moodle has its own repair script, Inspector names it. It never runs one. Make a backup first.

## Conditions of a plugin that was switched off

Moodle ignores a restriction whose plugin is missing or switched off. An activity that was limited by it is then open to more
people than planned. **Course health** lists such activities. Look at them before you switch off a restriction plugin.

## Log

Every inspection writes the event *Inspection made* with the person looking, the person concerned and the place.

## Known bugs of Moodle

If data and version fit a known ticket of the Moodle tracker, the ticket is named. The list was compared with the tracker on 24
December 2026.

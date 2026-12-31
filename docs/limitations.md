# Limits

## Outside of Moodle

Inspector reads the data of Moodle. It cannot see:

* the browser, its extensions, the network and firewalls
* the mail provider and the spam folder. It can say whether Moodle would send an email, not whether it arrived
* outside login systems and student administration systems. It sees only whether the synchronisation runs
* what a theme or another plugin hides without giving a reason. Plugins can add their reasons, with the hook
  `\tool_inspector\hook\collect_checks`

## Past events

Inspector shows the state now. Changes in the past are visible only while the log still has them.

## Another moment

With a chosen moment, dates are calculated. Groups, roles, grades and visibility are taken as they are now, and Moodle's own answer
cannot be used for comparison.

## Known cases that are not explained

| Case | What Inspector does |
|---|---|
| A student collapsed a section and thinks its content is gone | Nothing. Moodle keeps this as a personal choice. |
| Another plugin breaks the page | Says that the cause is unknown |
| A quiz cannot be duplicated or restored because answers do not match (MDL-83541) | Nothing. Fixed in Moodle 4.5.3. |
| Images in a wiki disappear (MDL-58927) | Nothing. Pages of a wiki are not searched. |
| People in groups with hidden membership do not see an activity (MDL-79174) | Nothing. Fixed before Moodle 4.5. |

## Files

Missing files are searched in descriptions, sections, pages, books, files, folders and quiz questions. Other activities are checked
only in their description. For each text, one example of each problem is shown.

## Guests

A course with guest access can be opened without an enrolment. Moodle does not confirm this for other people, so there is no
comparison with Moodle's own answer in this case.

## Activities

The rules for "opens, but cannot be used" are known for quiz, assignment, forum, choice, database, feedback, lesson, SCORM and
workshop. For other activities Inspector explains access, not use.

## Rules of quiz access plugins

The rules delivered with Moodle are explained. For others Inspector only says that they exist.

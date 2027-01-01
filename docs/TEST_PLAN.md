# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Browser: ______

## Setup

Moodle 4.5 to 5.3 with cron. Inspector has no settings.

| Test data | |
|---|---|
| Course "Law & Ethics" | groups "A" and "B", completion on, separate groups in one forum |
| Mia Keller | student, group A |
| Jon Åberg | student, no group, enrolment suspended |
| Teacher, non-editing teacher | the second one belongs to group B |
| Quiz "Test 1" | opens tomorrow, only for group B |
| Assignment | anonymous marking, one submission with a hidden grade |
| Page | one picture whose file is missing |

## Automatic tests

| What | Command from the Moodle root |
|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite tool_inspector_testsuite` |
| One cause | `vendor/bin/phpunit --filter restriction` |
| Browser tests | `vendor/bin/behat --config <behat.yml of the site> --tags @tool_inspector` |

Each known cause has a test that creates the fault, and one without the fault.

## Short round

- [ ] TP-01 *Site administration > Reports > Inspector*: paste the address of "Test 1". The quiz is recognised.
- [ ] TP-02 Choose Mia Keller and **Inspect**. Two confirmed reasons: the group and the opening date.
- [ ] TP-03 **Copy reply** and paste it somewhere. It is understandable without knowing Moodle and has no technical terms.
- [ ] TP-04 **Copy report**: ids and versions, no name.
- [ ] TP-05 Jon Åberg: the suspended enrolment comes first.
- [ ] TP-06 Put Mia into group B and set the opening date to yesterday. Inspector says that nothing is in the way, and Mia can open it.
- [ ] TP-07 **Whole class** for "Test 1": everybody is listed once, grouped by cause.
- [ ] TP-08 **Course health** finds the missing picture and links to the page.
- [ ] TP-09 **Permissions**: why may a student not grade? The role and the place are named.
- [ ] TP-10 As a student, open the address of a result. No access.

## Causes to create by hand

- [ ] TP-20 Hide the section, hide the activity, set a restriction by date, by grade and by completion. One after the other, then two at
  the same time.
- [ ] TP-21 Hide a grade item, then a category. The reply says that the grade is not shown yet, without its value.
- [ ] TP-22 Turn off email notifications of forum posts for Mia. Area Emails names it.
- [ ] TP-23 Stop cron for an hour. **Site** reports it in red.
- [ ] TP-24 Paste `error/moodle/nopermissions` into **Messages**. It explains the message and names where it belongs.
- [ ] TP-25 A web service token without the right capability: the page names the condition that fails.
- [ ] TP-26 A cause from the list of [limits](limitations.md). Inspector says that it is unknown and does not guess.

## Who sees what

- [ ] TP-30 The non-editing teacher does not find Mia while she is in group A only.
- [ ] TP-31 As a teacher, inspect somebody whose account is suspended. "Something about the account" is named, but not what.
- [ ] TP-32 The assignment with anonymous marking: no way to connect a name with a submission.
- [ ] TP-33 A teacher changes the number of the course in the address to a foreign course. No access.
- [ ] TP-34 The log of Moodle has one entry for each inspection.
- [ ] TP-35 Call the web service `tool_inspector_search` with `kind=course` and an empty `query` as a student, as a guest and as
  somebody without a course: "nopermissions", not an empty list. As the teacher it returns "Biology"; with the query "zzz" the list
  is empty without an error. Automatic: `viewer_test`.

## Real test

1. A course with 100 or more people and at least ten activities with real restrictions.
2. Choose 12 people and 24 activities. For each pair, compare the answer of Inspector with what the person sees after a login of their own.
3. Take the last 20 support requests about access or grades and look each one up. Note right, wrong or unknown.
4. Pass: no wrong answer. Unknown is allowed.

## Figures

| Version | What | Value |
|---|---|---|
| 1.0.1 | 24 people with 12 activities each, compared with Moodle's own answer, 5.3 with PostgreSQL | 288 answers, none wrong, 2.3 seconds |

Measurements on a large site are in the [reference](reference.md#large-sites).

## Tracing a problem

- A wrong answer is the most important kind of report. It needs the text of **Copy report**, what the person sees, and the version of
  Moodle.
- "This area was not checked": developer debugging shows the error behind it.
- The page for a whole class stops: the browser console shows which step failed. Often the session has ended.

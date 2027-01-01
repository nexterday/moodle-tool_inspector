# Changelog

## 1.0.2
2027-01-01

- The search for courses tells people who may not inspect any course that they have no permission. They got an empty list before,
  which looked like a fault. They saw nothing of others.

## 1.0.1
2026-12-25

- Permissions: names of courses and activities with "&" are shown correctly, not as "&amp;"
- Whole class: the columns of names line up

## 1.0.0
First version.

- One person: why a course, activity, grade, completion, block or email is missing, now or at another moment, with every
  condition, permission and remaining way in
- Whole class: checks everybody in a course for one activity and groups people by cause
- Course health: order of sections, missing files and images, quiz questions, random questions, question banks,
  gradebook, stale course cache
- Permissions: follows any permission through roles, overrides and prohibitions
- Site: background tasks, settings that block or hide something, values fixed in `config.php`, caches, damaged data
- Web services: every condition for a call, in order
- Messages: finds the language string behind a message and explains the frequent ones
- Ready reply for the person concerned, report for a ticket and a link to the responsible setting
- Hook with which other plugins add their own checks

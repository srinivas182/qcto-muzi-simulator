# Fixes from Varad's observations, 29 Dec 2026 (Scene 4, part 2)

1. **"Already enrolled" with no hint.** A learner can be in only one current class per programme. The message now
   names the class they are in and says to use Move to class.
2. **No message to the learner when placed.** Placing a learner (or changing the company or mentor) now puts a
   message on their bell: the company, the mentor, and where to check in (Courses → course → Assessments →
   Workplace logbook). Not repeated on small edits.
3. **No "Workplace logbook" item.** Technical Support v4 (unit standards) has no logbook assessment task, so the
   item never showed. A placed learner now always sees "Workplace logbook" in Assessments, task or not.
4. **No SMS to the mentor / no email.** Not a code fault: the link is sent with **Send mentor link** (and weekly),
   not on save; SMS needs a messaging provider on the server; the tester's page was loaded before MENTOR-1 (no email
   field). Server email/SMS settings to be confirmed with Srini.

## Process change (Srini, 29 Dec 2026)
Every story is tested end to end before its PDF goes out: an automated "story run" plays the story as each person
on a fresh copy of the platform, a readiness check of the test server is printed in the PDF, and screenshots come
from that run.

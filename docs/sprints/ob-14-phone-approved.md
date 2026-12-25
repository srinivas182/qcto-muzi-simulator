# OB-14: tell the learner their check-in phone is approved (25 Dec 2026)

Varad: "I approved a learner's phone from the Facilitator account. Where can I see its status in the learner's
account? There was no notification." Srini: add an in-app notice and SMS/WhatsApp, show it on My account, and send an
email too.

Built:
- When a facilitator approves a check-in phone, the learner gets:
  - an **SMS or WhatsApp** (WhatsApp first, then SMS, as all our texts): "Your check-in phone is approved. At class,
    scan the code on the screen to check in", with a link to the check-in page;
  - an **email** ("Your check-in phone is approved") with an "Open check-in" button.
  Both are in the learner's language (English, Afrikaans, isiZulu, isiXhosa). Only the first name, the academy and the
  link are sent. The send is logged (`attendance.phone_approved_notice`, with the channels used).
- **Learner home:** a green notice "Your check-in phone is approved" for 7 days after approval, with "Open check-in".
  Closing it hides it on that browser.
- **My account (learners):** a "Your check-in phone" card: Approved (which phone, and the date), Waiting for approval
  (since when), or Not registered, with a link to the check-in page.

Where staff and learners see attendance (answer to Varad's second question, no change needed):
- Learner: My programme → "Check in to class" → "My classes" (present, late, absent).
- Academy admin, centre manager, facilitator: Teaching → Attendance (registers; sign and lock); Learners → a learner
  (attendance per programme); Reports.

Tests: API `AttendanceTest` (email sent on approval, SMS/WhatsApp and email logged); web `ob14.test.tsx` (home notice,
hidden for old approvals, My account card).

Watch: the web first load is 169.4 KB of 170 KB.

## Gaps we fill and best recommendations

| Gap against the leaders | What we do | When |
| --- | --- | --- |
| QR or app check-in tools often approve a device silently, so the learner is unsure whether they can check in | SMS/WhatsApp, email and a home notice on approval | This sprint |
| Learners cannot see their own device status in their profile | "Your check-in phone" card on My account | This sprint |
| A declined or removed phone is also silent | Tell the learner, with the facilitator's reason | Proposed for later |
| No in-app inbox for all notices (approval, marks, reminders) | One notifications inbox with a bell, for learners and staff | Proposed for later |

## OB-15: Attendance in the learner's menu (25 Dec 2026)

Varad could not find "My programme"; attendance sat two clicks deep inside a course. Srini approved a menu item.

- New **Learn → Attendance** item (after Courses) opens `/learn/attendance`: a "Check in to class" button, the check-in
  phone card (approved, waiting or not registered), and "My classes" for every course (rate, streak, present / late /
  absent per class).
- The phone's bottom bar stays Home · Courses · Challenges · Me; Attendance is in the side menu.
- The course page's "Check in to class" tile and its history are unchanged (the history card is now shared).

| Gap against the leaders | What we do | When |
| --- | --- | --- |
| Attendance hidden inside each course | One Attendance page for all courses, in the menu | This sprint |
| Learners cannot see why a class counted as late or absent | Show the check-in time and the facilitator's note per class | Proposed for later |

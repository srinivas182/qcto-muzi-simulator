# OB-17: Varad's learner observations, part 2 (25 Dec 2026)

| # | Observation | Finding and fix |
| --- | --- | --- |
| 1 | Notify the learner when the induction checklist is approved | When the academy countersigns, the learner gets a message in the bell on their home, an SMS or WhatsApp, and an email ("Your induction checklist is ready"), in their language. The phone approval now also lands in the bell. |
| 2 | "This phone is already the check-in phone of another learner" although it is not | One incognito window was used for several learners. Incognito windows share their storage until all of them are closed, so every learner in it is the same "phone". Working as designed; for testing, use a separate browser or browser profile per learner, or close all incognito windows between learners. |
| 3 | The admin can still approve that phone | Fixed: a waiting phone that is already another learner's approved phone shows "This phone is already Sonu Bhide's check-in phone…" in the class, without an Approve button, and the server refuses to approve it. Decline still works. |
| 4 | Notifications for the admin: phones, countersign, etc. | New bell for staff in the top bar ("Waiting for you"): check-in phones to approve and induction checklists to countersign, per class, and new applications, each linking to the place to act. Classes and My classes in the menu show the number too. Refreshed every minute. |
| 5 | Induction checklist not loading | The link was to another learner's checklist (the same incognito window, signed in as someone else), so the server refused it and the page kept loading. It now says "This checklist is not yours, or it no longer exists" with a link to My documents. |
| 6 | A learner can check in without a registered phone | As designed so far (5c-4): a learner without a registered phone can check in by signing in, and the register flags it ("not registered") for the facilitator. Question for Srini: keep this fallback, or require an approved phone (per academy setting)? |
| 7 | "Enrolled" but "Not registered" | Two different things: Enrolled is the class place; "Not registered" meant no check-in phone. The badge now says "No phone yet". |
| 8 | Code typed before it expired, still "not right or expired" | The code was for another class (the register was "Artificial Intelligence"; the learner is in "Machine Learning"). Codes change every 30 seconds and the last one is still accepted. A right code for another class now says "That code is for another class (Artificial Intelligence). Check in at your own class: Machine Learning." |

Also (Varad, class mode): the class mode screen now says learners join from their Home on their own device, and warns when the class has no learners ("Joined 0/0").

Tests: API `AttendanceTest` (approval refused for another learner's phone, list flag, other-class code), `InductionTest` (bell, email, staff alerts, menu count); web `ob17.test.tsx`.

## Gaps we fill and best recommendations

| Gap against the leaders | What we do | When |
| --- | --- | --- |
| Staff find waiting approvals only by opening each class | One bell with counts per class and a link | This sprint |
| Learners hear about signed documents only by checking | Bell, SMS or WhatsApp, and email when it is ready | This sprint |
| Attendance codes fail without saying why | "This code is for another class" | This sprint |
| Shared test computers confuse device binding | Tell testers: one browser profile per learner | This sprint (guidance) |
| Require an approved phone to check in | Academy setting, if Srini wants it | Proposed for later |
| Email staff once a day with what waits | Daily summary of the bell | Proposed for later |

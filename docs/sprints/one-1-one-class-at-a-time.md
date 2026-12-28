# ONE-1: one class at a time, one open register per class, forgotten registers close themselves

Approved by Srini, 28 Dec 2026, after Varad's Scene 3 retest.

## What happened
Sonu was marked present on two registers that were never closed (Machine Learning and an older Tech support
Dec2026 register). His "I need help" went to the first one, so Ms Naidoo did not see it on the register she had
open. Tech support Dec2026 also had two open registers at the same time.

In real life a learner is in one room and a class has one register. The records must say the same, even when staff
forget to close a register.

## What changes
1. **One class at a time.** When a learner checks in (phone or signed in), or a facilitator marks them present or
   late, they are checked out of any other register still open. The other class keeps their times; an open help
   request there is taken back. The learner sees "Checked out of Machine Learning." Going back to the first class
   checks them in there again (first check-in time kept). Audited (`attendance.moved_class`). An offline check-in
   sent later does not move anyone.
2. **One open register per class.** Starting a register while the class has one open for the same hours asks:
   **Use the open register** or **Close it and start new** (closing works exactly like Close register).
3. **Forgotten registers close themselves** 30 minutes after their end time, every 5 minutes, exactly like Close
   register: everyone not marked is absent ("Did not check in (register closed automatically)"). The register
   shows "Closed automatically at 12:30". Facilitators can still mark by hand afterwards, with a reason.
4. **The help card names its class**, for example "Tech support Dec2026 · 16:56", one card per open class.

## Market leaders
Attendance tools used by SA providers (QR/geo check-in apps and LMS registers) let a register stay open until a
person closes it, and allow the same learner to be present in overlapping sessions. Their weakness: inflated
attendance hours and wrong "who is in the room" lists when staff forget.

## Gaps we fill and best recommendations
| Gap / recommendation | When |
|---|---|
| A learner can't be present in two classes at once; SETA hours never counted twice | This sprint |
| Forgotten registers close by themselves, shown as "Closed automatically" | This sprint |
| No second open register for the same class and hours | This sprint |
| Help request names its class | This sprint |
| Reminder to the facilitator 10 minutes before the end ("Close the register?") | Proposed for later |
| Academy setting for the auto-close delay (default 30 minutes) | Proposed for later |

# HELP-1: "I need help" during class

Srini, 28 Dec 2026 (from Varad's question on Scene 3): "YES GOOD OPTION, PROCEED".

## Problem

A learner stuck on practical work has to wait until the facilitator notices. Shy learners don't ask, and in a busy
room the facilitator can't see who is stuck. Afterwards nobody knows who needed help, or with what.

## What market leaders do

| Product | Raise a hand | Weakness for our classes |
| --- | --- | --- |
| Zoom / Teams | "Raise hand" in online meetings | Online only; no record against the practical work |
| Nearpod / Pear Deck | Students flag "I'm stuck" on a slide | Paid per teacher; tied to slides, not real work |
| Classroom queue apps (e.g. HelpMe-style) | A help queue | Separate app; no link to attendance or evidence |
| Moodle | Forum or message | Not live in class |

## What we build

1. **Learner**: once checked in (by the class code, or marked present by hand) to a class that is open, an
   **I need help** button on Home, on Check in and on the phone's check-in page. A short note is optional ("the cable
   won't click"). One open request at a time; up to 5 per class.
2. **Facilitator**: the live register and the Practical work page show **"Needs help"** next to the learner's name
   with how long ago and the note, at the top of the list, and refresh by themselves. **Helped** clears it.
3. The phone check-in page proves it is the registered phone (signed, as for check-in); learners not checked in or not
   marked present cannot ask (they are asked to check in first).
4. The register keeps how many times each learner asked and was helped (for the facilitator's own patterns); it is
   not shown to the assessor and does not change any result.

## Gaps we fill and best recommendations

| Gap | What we do | When |
| --- | --- | --- |
| Stuck learners wait unseen | One tap, shows at once on the facilitator's screens | This sprint |
| Help is not linked to the class record | Kept with the learner's attendance mark | This sprint |
| Learners not checked in try to ask | Asked to check in first; the facilitator can mark them present by hand | This sprint |
| Help asked offline | Waits on the phone and sends when back online | Proposed for later |
| A sound or notification for the facilitator | Push notification to the facilitator's phone | Proposed for later (uses PUSH-1) |

## Report (28 Dec 2026)

- Learner: **I need help** (optional note) on Home and Check in when signed in, and on the phone's check-in page
  (signed by the registered phone). Works for learners checked in and for those marked present by hand. "I'm fine
  now" takes it back. One open request, up to 5 per class.
- Facilitator: "Needs help · n min ago · note" next to the name, listed first, on the live register (refreshes every
  4 s) and on Practical work (now refreshes every 10 s); **Helped** clears it. Audited (`attendance.help_asked`,
  `attendance.helped`). Not shown to assessors.
- Varad's Scene 3 note: "Send to those not there yet" renamed **"Send to those who need more practice"** with a line
  saying who counts (Not yet, Not today, Done with help); new **"Send to those absent today"**.
- First-load budget: staff menu labels now load with the staff (QA) language part; the access guard reads menu paths
  from a small list instead of the labels. Attendance staff text ('atp') moved to the flow part.

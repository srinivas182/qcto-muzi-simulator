# OB-16: Varad's learner observations, part 1 (25 Dec 2026)

| # | Observation | Finding and fix |
| --- | --- | --- |
| 1 | Postal code message shows in the wrong place (My details) | The server reported a postal code mistake on the whole address, so it showed under the street. It now reports it on the postal code (`home_address.postal_code`) and the message shows under Postal code; it also shows as soon as you leave the field. |
| 2 | No notice when the facilitator approves the phone | Fixed in OB-14 (#327): SMS or WhatsApp, email, a notice on the learner home, and the status on Sign-in and security and on Learn → Attendance (#328). |
| 3 | "Phone number already used by another learner" when registering the check-in phone | Not about the mobile number. The check-in phone is the phone or browser itself; one phone can belong to one learner only (so nobody checks in for a friend). The test used one browser for several learners. The message now says this and what to do: "This phone is already the check-in phone of another learner… If this phone is yours, ask your facilitator to remove it from the other learner." For testing, use a separate browser or a private window per learner. |
| 4 | Induction checklist "Waiting, being prepared by the academy"; cannot register the phone | The checklist waits for the academy to countersign; it is not about the phone. It now says "You signed it. Waiting for the academy to countersign it." The phone is registered on Learn → Attendance (#328). |

Tests: API `QctoRegisterTest` (postal code error key); web `ob16.test.tsx`.

## Gaps we fill and best recommendations

| Gap against the leaders | What we do | When |
| --- | --- | --- |
| Address forms that flag the whole address for one wrong part | Each part says what is wrong, under that part | This sprint |
| Device-binding errors that read like a duplicate account | Plain message with the next step | This sprint |
| The learner cannot see who has to act next on a document | "Waiting for the academy to countersign" | This sprint |
| Facilitator sees which learner holds a phone before removing it | Show the other learner's name to staff on a duplicate-phone request | Proposed for later |

# Sub-sprint U7-3: Apply, interview, contract and enrol

Status: approved with the U7 recap (Srini, 18 Dec 2026). Three PRs: **U7-3a** apply with the ID photo,
**U7-3b** invite-only interviews, **U7-3c** contract, signing (with mandatory location) and enrol.

## What the leaders do / weaknesses
Wemasoft and skillSYMS take online or manual registrations and documents, checked by hand later; interviews are
arranged by phone; contracts are printed, signed and scanned. Wrong names and ID numbers, stale certified copies and
unsigned or undated contracts reach the SETA.

## What we build
- **U7-3a** The applicant photographs their SA ID; our server reads it (no outside service), refuses an unreadable
  photo at once with tips, fills the form, seals the ID number (cannot be changed) and blocks names that do not match
  the ID. Passport holders upload the photo page. Certified copy optional at apply: stamp date checked (over 6 months
  refused, 3–6 flagged). Files encrypted; IP and time recorded; "already a learner here" flagged. Providers see the
  checks and can open the documents (recorded).
- **U7-3b** Shortlist and invite: each interview link opens only with a one-time code sent to the applicant's own
  phone. Slots from the interviewer (company or centre); reminders; one-tap outcome (appoint, reserve, decline);
  optional screening test per project.
- **U7-3c** Agreement and employment contract filled from the records (U7-1) and signed online by learner, employer
  and provider: typed name + one-time code + **mandatory location** (consent shown; rounded to about 100 m).
  Outside South Africa or far from the centre/workplace: signing goes through, the record is marked and the provider
  is alerted. No location from the device: sign in person at the centre, confirmed by a centre manager with their
  own location and code. Enrolment blocked until every signature is in. 3-month replacement rule. Stipend bank
  details encrypted, finance only. Mentor ratio warning (U7-2b) at assignment.

## Ease of use
Applicant: photo → check names → send (about 2 minutes, phone first). Centre: applicants board with the checks.
Company: interview calendar and one-tap outcomes. Signers: one link, one code, one tap.

## Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| Wrong names and ID numbers | Read from the ID photo; mismatches blocked | U7-3a |
| Unreadable or fake-looking uploads found late | Refused at upload with retake tips | U7-3a |
| Old certified copies | 3/6-month rule at upload | U7-3a |
| Shared interview links | One-time code to the applicant's phone | U7-3b |
| Unsigned or undated contracts | Online signing; enrolment blocked until complete | U7-3c |
| Remote or proxy signing | Mandatory location with alerts; in-person fallback | U7-3c |
| Live Home Affairs check | Add-on, off until HQ picks a provider and enters its key | U7-3c (switch) / U7-6 (billing) |
| Passport photo pages | Read the passport's machine-readable lines | Proposed later |

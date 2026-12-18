# Report U7-3b: Invite-only interviews

Spec: [sprint-u7-3.md](sprint-u7-3.md).

## What was built
- **Invite** (Applications → an applicant → Interview): choose the project and who interviews (a company on the
  project, or the provider). The applicant gets a link by SMS (or email). A new invitation replaces the old link.
- **The link is useless to anyone else**: it shows only the provider and "••• 101" (last digits of the phone) until
  the one-time code sent to the applicant's own phone is entered; the session lasts 2 hours.
- **Screening test** (optional per project, up to 10 multiple-choice questions): answers never leave the server;
  the applicant must answer every question; the score is kept for the interviewer.
- **Times**: the company (in its back office) or the provider (on the project page) adds interview times with place
  and how many people per time. Applicants see only their interviewer's free times; a full time cannot be double
  booked; a booked time cannot be removed.
- **Reminder** the day before (SMS when set up, otherwise email) from the daily `projects:remind`.
- **Outcome in one tap**: Appoint, Reserve, Decline, Did not come. Reserve puts the application on the wait list;
  Decline and Did not come close it; Appoint keeps it for contracting (U7-3c). The provider sees the interview on
  the application (status, company, time, screening score, outcome). Everything is audited.

## Checks
API InterviewsTest (36 assertions: replace link, hint only, code required, wrong code, company-only times, answers
hidden, all questions required, book once, reminder, company board and outcome, provider view, other provider
refused). Full API suite. Web 464 tests (public interview page, company outcome). First load 159.1 KB; play part
13.2 KB; flow part 3.9 KB. Mobile 71 tests.

## Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| Shared interview links | One-time code to the applicant's phone | Done |
| Interviews arranged by phone | Times in the system, booked by the applicant | Done |
| No-shows | Day-before reminder; "Did not come" outcome | Done |
| Screening by hand | Optional scored test per project | Done |
| Calendar invites | .ics file for the applicant and interviewer | Proposed later |
| Video interviews | Online link per time (place field) today; built-in video later | Proposed later |

# OB-5: professional, personal emails, academy interview times, and interview notes

Requested by Srini on 20 Dec 2026:
- emails should be professional and personal (no plain "Hello!")
- the interview page should be professional and personal
- it should be clear how staff set interview times
- in-person or online?
- interview notes and a score sheet

## What market leaders do
- **Greenhouse, Lever and Workable:** branded candidate emails with the company logo, the candidate's first name and one button. Interview invitations offer self-scheduling with time cards and calendar files. Interviewer scorecards are kept separately for each interviewer.
- **Calendly:** times grouped by day, "Add to Google / Outlook / Apple calendar", and the online meeting link shown only after booking.
- **South African learnership portals (SETA and provider sites):** mostly plain text emails from no-reply addresses. Interviews are arranged by phone, and there is no scorecard.

## Their weaknesses
- The applicant-tracking tools are built for hiring, not learnerships. They know nothing about SETA projects, host employers or POPIA roles.
- Plain no-reply emails mean the applicant's replies go nowhere.
- Scorecards are visible to everyone or to no one, with no rule like "the host company sees only its own and what we share".

## What we built
1. **One branded email layout for every message.**
   - The academy's logo or initials, its colour bar and button colour, and its contact details.
   - For HQ emails, Julo Code Simulators branding.
   - The locked Mayura footer.
   - The sender is shown as "<Academy> via Julo Code Simulators". The address stays the platform's authenticated one, and replies go to the academy's email.
2. **Personal greetings** ("Hi Lilli,") in every notification. Billing emails go to "Hello <Academy> team,". The sign-off is "Kind regards, The <Academy> team".
   - **Accepted learners get a welcome** ("Congratulations! You have a place at …", with a "Start my learning" button).
   - **Staff invitations** name the role and the person who invited them.
3. **Branded notifications replace plain-text emails** for interview invitations and reminders and for documents to sign. Online reminders carry a "Join the interview" button.
4. **Academy interview times** (admission interviews, with no project).
   - Endpoint: `GET /api/v1/interviews`.
   - On the web: an "Interview times" drawer on Applications.
   - Before inviting, staff see a warning when there are no free times, with "Add time" in place.
   - An admission interview sees only the academy's own times, never a project's.
5. **In person or online.** Each time is an address or an https meeting link (Meet, Teams or Zoom), and a broken link is rejected. The link is hidden until the applicant books.
6. **Interview page redesign.**
   - The academy's logo and colour, and a greeting by first name.
   - Times as cards grouped by day.
   - The confirmation shows the place (with a map link) or a Join button, plus Add to Google Calendar, a calendar file (.ics) for other calendars, and the academy's phone.
7. **Interview notes and score sheet** (communication, attitude, computer basics, each 1–5).
   - Who sees what: a company sees its own notes, plus the academy notes that staff share with it. The academy sees all notes.
   - The average score shows on the interview board and on the application.
   - New table `interview_notes`, with RLS and audit entries.

## Gaps we fill and best recommendations
| Gap / recommendation | Status |
|---|---|
| Plain "Hello!" emails from no-reply addresses | **This sprint**: branded, personal, replies reach the academy |
| A student invited from Applications saw "No times are open yet" | **This sprint**: academy times, plus a warning before inviting |
| No way to say whether an interview is online or in person | **This sprint**: in person or online, link revealed after booking |
| No calendar entry for the applicant | **This sprint**: Google Calendar and .ics |
| Interviewers had nowhere to write notes; the outcome note was never shown | **This sprint**: notes and score sheet with company sharing |
| Terms of Use and POPIA notice are plain text, with no pages behind them | Proposed **OB-5b**: default `/terms` and `/privacy` per academy, editable and versioned |
| SETA learnership openings with their own apply link | Proposed **OB-6** |
| Companies seeing a CV only with the learner's consent | Proposed **OB-6** |
| Generating Google Meet links automatically | Later, needs a Google connection |
| WhatsApp interview reminders | Later, with a WhatsApp Business provider |

## Checks
Pint, PHPStan, the full API suite, web lint, types, build and size budgets. The `ivs` strings moved from the flow language part (14.7 KB) to the QA part, which loads together with it for staff.

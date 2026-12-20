# OB-3d: Apply follow-ups — thank-you page, CV, start date, WhatsApp, applications waiting (20 Dec 2026)

Srini's notes after testing the new apply page.

## What changed
- **Thank-you page** in the same branded layout as the apply page: steps all ticked, "Thank you, <first names>!",
  the programme, a **reference** (also shown to the academy on the application), "What happens next" as a timeline,
  "While you wait, try a job simulator" and "Back to the home page". The name is the first names the applicant typed.
- **Start date:** a date picker from today onwards (a past date is refused). Shown as a date to the academy.
- **CV (optional):** PDF or Word up to 5 MB, stored encrypted; "View CV" for the academy (Word files download).
- **Phone numbers:** "72 294 7896" typed without its 0 is saved as +27722947896 (it was saved as +722947896);
  WhatsApp links add 27 the same way, including the academy's own WhatsApp number on its website.
- **Applications (academy):**
  - a red number on the menu for new applications waiting for a call (refreshes every minute), a red bar on the page
    ("N new application(s) waiting for a call") that opens the New list, and a red count on the New tab;
  - the identity badge says what happened: "ID read from its photo", "SA ID number typed: check it against the photo",
    or "Passport: check the photo by eye" (only for applicants who chose the passport route);
  - when the ID file is also the certified copy, one link: "View ID (also the certified copy)";
  - **View opens on the page** (with a Download button) instead of downloading.
- The WhatsApp message already uses the applicant's first names ("Hello Thandiwe, this is …").

## What market leaders do
Admissions CRMs (Salesforce Education Cloud, Ellucian CRM Recruit) show unworked applications as counts and queues;
job boards accept a CV upload with the application.

## Their weaknesses
Counts live in dashboards people don't open; phones are stored as typed, so click-to-WhatsApp breaks.

## Gaps we fill and best recommendations
| Gap | Recommendation | When |
| --- | --- | --- |
| New applications unnoticed | Red count on the menu and page | This sprint |
| WhatsApp links broken for numbers without 0 | Normalise to +27 | This sprint |
| "View" downloads | View on the page | This sprint |
| Plain thank-you page | Branded, reference, timeline, next action | This sprint |
| Follow-up timing | Count turns amber after 24 h and red after 48 h without a call; daily summary email to the academy | Proposed |
| Applicant tracking | "Track my application" page by reference and phone | Proposed |

## Checks
Pint, PHPStan, full API suite, web lint, types, tests, build and size budgets, mobile types.

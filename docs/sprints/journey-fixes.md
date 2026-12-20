# Journey fixes — found walking the provider journey end to end (20 Dec 2026)

While capturing the user-journey document (HQ price list → academy sign-up → centres → staff → website → applications →
learner → induction → attendance → workplace and mentor → documents), these issues were found and fixed.

| # | Where | Issue | Fix |
|---|---|---|---|
| 1 | Academy menu | "Staff" appeared twice; the first went to a page that no longer exists (`/admin/staff`) | One Staff item (the CS-1 page) |
| 2 | Academy menu | "Centres" opened an "On the way" placeholder, so a provider could not see or edit its centres | New **Centres** page: each centre's address, phone, email (printed on its documents), check-in radius, and its staff, classes, learners and seats; edit in a drawer; "Add a centre" goes to Plan & seats (a purchase) |
| 3 | Teaching menu | "Live classroom" opened an "On the way" placeholder | Removed from the menu: the live class runs from each class's Class mode |
| 4 | Wording | The menu said **Classes** but the page said **Cohorts** | "Class" everywhere in English; page title, menu and "New class" in af/zu/xh |
| 5 | Staff invitations | Inviting the same email again left two pending invitations | A new invitation replaces the earlier one (its link stops working) |
| 6 | Staff joining | Staff were asked to consent to "my training records" | Staff see "my personal details"; learners keep the training-records wording |
| 7 | Sign-up wizard | The web-address hint showed "….simuwork.test" while empty | Shows "your-academy.simuwork.test" |
| 8 | Mentor, interview and contract links | When a code could not be sent (for example too many requests), nothing happened on screen | The reason is shown |
| 9 | Mentor link and mentor account | After confirming days, the "Sign the Statement of Work Experience" card stayed hidden until the page was reloaded | The card appears as soon as days are confirmed |
| 10 | Class page | After countersigning an induction, the readiness checklist and signature trail still showed it as waiting | They refresh with the class |
| 11 | Applications | "Enrolled, and the invitation is on its way" was shown even when the contract had to be signed first, or could not go out | The message says which happened: invited; contract out for signing (invitation follows); or contract blocked by missing details |
| 12 | Learner check-in | "1 classes in a row" | "Classes in a row: 1" |
| 13 | Documents | Times on documents were printed in UTC (a document signed at 01:27 on 20 Dec showed 19 Dec, 23:27) | `app.display_timezone` (default Africa/Johannesburg) for printed dates and times; stored times stay UTC |

Tests: JourneyFixesTest (menu, Centres page, re-invite and staff consent), centres.test.tsx; shell test updated.

## Noted for later (not changed here)
- A new academy's `/apply` shows a plain 404 until the website is published: show a branded "website not published yet" page.
- "Highest level" on an application shows the stored value ("diploma") rather than its label.
- Contracts need the learner's and employer's details first; the Applications message now lists them. A short
  "Prepare contracts" checklist on the SETA project page would help.
- Dates in the web app follow the browser's English format (e.g. "Feb 1, 2027"); South African format is recommended.

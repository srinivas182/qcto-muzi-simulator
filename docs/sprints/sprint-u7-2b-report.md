# Report U7-2b: Contracting companies and their back office

Spec: [sprint-u7-2.md](sprint-u7-2.md). Approved by Srini, 18 Dec 2026.

## What was built
- **Companies** (provider, `projects.manage`): name, registration number, SDL number, address, contact. Added to a
  project; each learner on the project can be put with one company.
- **Time-limited access**: the provider invites a company contact to one project until a date (the project end by
  default) by SMS or email. Accepting the invitation creates a **Company contact** account (new external role,
  permission `company.portal`). After the end date the contact is refused with a clear message ("Your access
  ended on … Ask the training provider to extend it"). The provider can **extend** or **end** access at any time;
  14 days before the end the provider's project managers are emailed once.
- **Company back office** (`/company`, phone friendly): the projects it can see, days left, its learners only, and
  **Place learner**: workplace site, mentor and start date. Placing a sixth learner with one mentor (ratio from the
  project, default 5) saves and **warns** the company. Every view is audited.
- **Templates fill the employer** from the company record: name, registration number, SDL number, address,
  contact person (U7-1).
- **Language files**: apply-to-exit words (templates, projects, companies) now load as their own small part
  ("flow", 3.5 KB), so no part passes its 15 KB budget as U7 grows.

## Checks
API: CompaniesTest (48 assertions: add, learners, invitation and acceptance, only own learners, placement warning,
cross-company refusal, template values, 14-day notice once, expiry message, extend, end, provider view); role tests
updated for the 13th role; full suite 479; PHPStan; Pint. Web 461 tests, lint, types, build; first load 158.8 KB.
Mobile 71 tests; company words kept out of the app.

## Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| Companies outside the system | Company back office | Done |
| Open-ended access for outsiders | Access per project until a date; extend or end | Done |
| Mentor ratio breaches | Warning when placing over the limit | Done |
| Employer details retyped | Filled from the company record | Done |
| Interviews by phone and email | Invite-only interviews in the company back office | Next: U7-3b |
| Attendance and stipend proof from companies | Uploaded in the company back office | U7-4b |

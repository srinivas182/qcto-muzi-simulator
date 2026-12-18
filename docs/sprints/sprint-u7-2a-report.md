# Report U7-2a: Projects, tranches and the board

Spec: [sprint-u7-2.md](sprint-u7-2.md). Approved by Srini, 18 Dec 2026.

## What was built
- **Projects** (`projects.manage`, TP admins): name, funding SETA, contract number, type (learnership, skills
  programme, internship/WIL), programmes, centres, intake target, dates, monthly allowance, mentor ratio (default 5).
- **SETA dates (SLA)** filled on creation: registration 30 days after the start, a quarterly report 15 days after
  each quarter, exit verification 2 months after the end. Each can be ticked done.
- **Tranches** filled on creation by type (MICT pattern: 3 for internship/WIL, 5 for learnerships and skills
  programmes), each with its evidence. Agreements (final signed learnership agreements), registration (QCTO upload
  marked done) and results (SoR issued) are **counted from the records**; registers, stipend proof, progress reports
  and exit verification are ticked by hand until U7-4/U7-5 count them. Amounts, dates and status (open, claimed,
  paid) are editable; a claimed or paid tranche cannot be removed.
- **Classes belong to a project**: only classes of the project's programmes at its centres can join.
- **Board** (`/admin/projects`): per project intake against target, per-centre totals, next SETA date, next
  tranche's evidence, and flags: date late, date within 14 days, intake short, a mentor over the ratio, tranche
  evidence incomplete within 14 days.
- **Centre managers** (`projects.view`) see only their centre's share and cannot change projects.
- **Reminders**: `projects:remind` daily at 07:20 SAST emails project managers 14 and 3 days before each open
  SETA date and each tranche whose evidence is not complete.
- **Templates** now fill project name, funding SETA, contract number and allowance from the class's project (U7-1).

## Checks
API: ProjectsTest 3 tests, 43 assertions (defaults, classes, board flags, tranche edits and locks, template
values, reminders, centre scope, other provider). Full API suite, PHPStan, Pint. Web 459 tests, lint, types, build;
first load 158.7 KB; QA language part 12.4 KB. Mobile 71 tests; project words kept out of the app.

## Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| Tranches in spreadsheets | Schedule with evidence per milestone | Done |
| SLA dates missed | Flags and reminders 14 and 3 days ahead | Done |
| Multi-centre accountability | Centre totals; centre managers see their share | Done |
| Contract details retyped on forms | Filled from the project | Done |
| Employer details and company access | Companies and their back office | Next: U7-2b |
| Grant cash forecast | Expected tranche income per month | Proposed later |
| Muzi's MICT milestone wording | Entered on the project when it arrives (data) | When received |

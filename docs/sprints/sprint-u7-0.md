# Sprint U7-0: route to certification on each programme

Status: built (Srini approved "Go ahead", 18 Dec 2026).

## Why
Muzi's programmes are mixed. Titles beginning "Occupational Certificate (OC)" follow the QCTO route (Statement of
Results, Statement of Work Experience, EISA, QCTO certificate). The rest are legacy unit-standard qualifications
certified by a SETA (Services SETA legacy extended to 2028; MICT may follow). Everything in U7 (apply to exit)
depends on knowing which route a programme follows, so it comes first.

## What we built
- Programme fields: `route` (qcto | legacy), `quality_body`, `quality_partner` (EISA centre, QCTO only),
  `last_enrolment` (legacy only), `route_confirmed_at`.
- `ProgrammeRoute::suggest` at import: OC / Occupational Certificate title or KM/PM/WM codes → QCTO;
  FETC / NC / unit-standard codes → legacy. The import report shows the suggestion with a link to confirm.
- HQ Route card on the programme page: one click to confirm the suggestion; SETA list for legacy;
  funder note (who funds a class is set on the project in U7, not on the programme).
- `PUT /api/v1/platform/programmes/{code}/route` (programmes.manage, throttled, audited `programme.route_set`).
- A legacy programme blocks new classes that start after its last enrolment date (`Cohorts::create`).
- Programmes list: route badge on every row, "Route not set" in amber, filter by route.

## What the leaders do
- QCTO/SETA management systems (e.g. LMS add-ons used by SDPs) record the qualification type, but rarely tie it
  to the end-of-journey steps; providers track legacy teach-out dates in spreadsheets.
- Weakness: a programme's route is retyped per class, and teach-out dates are missed until the SETA rejects the
  registration.

## Gaps we fill and best recommendations
| Gap | Our answer | When |
|---|---|---|
| Route retyped per class | Set once on the programme by HQ; every TP and TC inherits it | This sprint |
| Route guessed by hand | Suggested at import from the title and codes, one-click confirm | This sprint |
| Legacy teach-out dates missed | New classes blocked after the last enrolment date | This sprint |
| Unconfirmed routes hidden | Amber "Route not set" badge and filter on the list | This sprint |
| Funder confused with certifier | Funding SETA lives on the project (contract), certifier on the programme | U7 projects |
| End-of-journey steps differ by route | Exit checklist driven by the route (SoR/SoWE/EISA vs SETA verification) | Proposed U7-5 |
| Warning before teach-out | Remind HQ and TPs 90 days before the last enrolment date | Proposed later |

## Checks
API ModulePack|Cohort|Programme: 100 passed. Web vitest 454 passed. Lint clean. First load 158.5 KB.

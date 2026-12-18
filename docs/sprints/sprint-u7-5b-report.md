# Sprint U7-5b report: exit by route and the SETA query tracker

Spec: `sprint-u7-5.md` (U7-5b). Approved by Srini with the U7 plan (18 Dec 2026).

## What we built
- **Ready for exit (class page).** Every learner shows one of: ready, gaps (what is still needed), exited, or left.
  A file is complete when all of these hold:
  - results are competent;
  - the workplace module is done;
  - no moderation is open;
  - the QCTO learner details are filled in;
  - for project classes, the agreement is signed;
  - where there is an allowance, there is stipend proof for every completed month;
  - no SETA query is open.

  Centre managers see only their centres' classes.
- **Exit blocked until the file is complete.** Steps follow the programme's route, in order:
  - **QCTO:** Statement of Results, then Statement of Work Experience, EISA registration, EISA result and
    certificate. The SoR is issued from Results (as before) and shows here by itself.
  - **Legacy:** exit verification sent, the SETA's outcome, certificate.

  Each step keeps its date and reference (for example the EISA registration number) and is audited.
- **Exit verification application (legacy).** One click fills the ETQA-EX02-layout starter (or the SETA's
  official form) for the class and adds the achievement matrix as an annex: learner by required task, C or NYC. It
  lists only learners whose file is complete. QCTO classes are told they end with the EISA instead.
- **Statement of Work Experience.** A new starter template, filled with the days and hours the mentor confirmed
  (new fields `workplace.days`, `workplace.hours`, `workplace.from`, `workplace.to`).
- **SETA query tracker.** Each correction is logged against a class or a learner, with an owner and a due date.
  Late ones are flagged. A query closes only with a note of what was done, plus an evidence file if there is one
  (kept encrypted, and opening it is audited). An open query on a learner blocks their exit.
- **Termination report.** A learner who left is flagged until their termination report is made (from Documents).
- **HQ sees counts only.** Nothing here is exposed to HQ; learner detail stays with the provider.

## Files
- API:
  - migration `2027_01_18_000001_exit_steps_and_seta_queries`, models `ExitStep` and `SetaQuery`;
  - `Exit/ExitFiles`, `Exit/SetaQueries`, `Api/V1/Exit/ExitController`, routes;
  - `Cohort::project()`, `FieldDictionary` (workplace days), `StarterTemplates` (Statement of Work Experience).
- Web: `pages/admin/ClassExit.tsx` (lazy) on the class page; locale prefix `ext` (flow part, 5.6 KB).
- Tests: `ExitTest` (2), `TemplateLibraryTest` (15 starters), web `classExit.test.tsx`.

## Checks
API full suite, PHPStan, Pint; web 472 tests, first load 159.6 KB; mobile 71 tests, bundle 3.58 MB.

## Gaps we fill and best recommendations
| Gap against leaders | What we do | When |
|---|---|---|
| No single view of who can exit and why not | Ready for exit per class with the gaps named | This sprint |
| Exit sent with incomplete files | Steps blocked until the file is complete, in route order | This sprint |
| Achievement matrices typed by hand | Matrix annex from the results | This sprint |
| Corrections lost in email | Query tracker with owner, due date and closing evidence | This sprint |
| QCTO MIS (QCTO01/02) export files | Export in the QCTO layout | Proposed later |
| EISA booking straight with the assessment centre | Where a centre offers an API | Proposed later |

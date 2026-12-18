# Sprint U7-5a report: monitoring reports and claim packs

Spec: `sprint-u7-5.md` (U7-5a). Approved by Srini with the U7 plan (18 Dec 2026).

## What we built
- **Monitoring reports from live records.** Beside each quarterly report date the provider makes a draft or the
  final report on the SETA's monitoring template (the starter until HQ uploads the official one). The quarter's
  figures are filled from the records:
  - registered, active and left in the period;
  - placed at a workplace;
  - attendance rate;
  - confirmed workplace hours;
  - competent results;
  - stipend months proven.

  "Issues and actions" is typed in plain words. A final report ticks the date done and replaces any earlier final
  report for that date. Reports carry counts only, never names.
- **Repeating rows (annex).** Any generated document can now carry tables after the form, on extra pages that keep
  the document number and the locked Mayura footer. The monitoring report adds learners by training centre. This
  is the base U7-5b uses for the achievement matrix.
- **Claim packs.** When every evidence item of a tranche is done, Claim pack downloads one ZIP:
  - a cover sheet (contract, tranche, amount, evidence counted);
  - every final learner agreement;
  - for finance users only, each month's stipend register and bank statement.

  Until then the tranche shows how many items are still open. Each pack is audited, and the tranche shows when it
  was last made.
- **Starter revisions.** A starter whose layout changes (the monitoring report) gets a new version automatically
  where the starter is still in use. An official form HQ uploaded is never touched.

## Files
- API:
  - migration `2027_01_17_000001_project_documents` (`generated_documents.project_id`/`subject`,
    `project_tranches.pack_downloaded_at`);
  - `Projects/ProjectReports`, `Api/V1/Projects/ProjectReportController`;
  - `DocumentFiller` (annex), `GeneratedDocuments::make` (annex, project subject);
  - `FieldDictionary` (`report.*`), `StarterTemplates` (revised monitoring report), `TemplateLibrary::ensureStarters`.
- Web: `pages/admin/ProjectReports.tsx` (lazy) on the project page; locale prefix `prp` (flow part, 5.1 KB).
- Tests: `ProjectReportsTest` (2: figures, annex, final ticks the date; pack waits for evidence, then holds cover,
  agreements and stipend files); web `projectReports.test.tsx`.

## Checks
API full suite, PHPStan, Pint; web 471 tests, first load 159.6 KB; mobile 71 tests.

## Gaps we fill and best recommendations
| Gap against leaders | What we do | When |
|---|---|---|
| Reports retyped from several systems | Generated from live records on the SETA's template | This sprint |
| Fixed forms can't hold variable rows | Annex tables on any generated document | This sprint |
| Evidence found missing at claim time | Pack only when evidence is complete; open items shown | This sprint |
| Packs assembled from inboxes | One ZIP with cover, agreements and stipend proof | This sprint |
| Learner-level monitoring lists some SETAs ask for | Optional learner annex (names only to the SETA) | Proposed later, if Muzi's SETA asks |
| Direct SETA upload | Where a SETA offers an API | Proposed later |

# Sprint U5-4b: Build a report, and class consolidated marks (preview T4)

## Spec and report

**What leaders do.**
- Docebo and TalentLMS have custom report wizards: pick a report type, users and dates.
- Moodle has a configurable reports builder.

**Their weaknesses for providers:**
- Many steps and many fields.
- No consolidation of practical real jobs with assessments.
- No "which job does this class find hardest".

**Built:**
- **Reports opens on "Build a report"** with three choices:
  - **What:** simulator attempts, mid + final assessments, progress and time, outcomes and readiness.
  - **Who:** a class, or one learner, who opens their own report.
  - **When:** this month, the last 30 or 90 days, all time, or chosen dates.
  - **Show** options, and "Save as my default" (kept on this device).
- **Class consolidated marks:** one row per learner with simulator tries, real jobs passed of tried, the best and average real job, level reached, mid-course and final (tries · best), time, the consolidated mark, and a status (Ready / On track / Retake with its date / At risk). A class row at the bottom.
- **The real jobs the class finds hardest:** tried at least twice, lowest average first, with the outcomes most lost on and how many runs failed on a safety (critical) step.
- **Outputs:** PDF (print) and Excel (the marks book CSV). "Progress & time" shows the earlier academy overview.
- **API:** `GET /cohorts/{c}/consolidated?from&to` (reports permission). The date range also limits the learner report data.
- **Also:** the launch card's "with presenter videos" box is now unticked by default, and while a launch runs it shows that launch's own choice.

**Screen:** `assets/U5-4b-T4-preview-vs-built.png`.

## Gaps we fill and best recommendations

| Gap against the leaders | What we do | When |
|---|---|---|
| Long report wizards | Three choices and one button | In this sprint |
| Practicals and assessments reported apart | One consolidated row per learner | In this sprint |
| No insight into what is hard | Hardest real jobs, with the outcomes lost and safety fails | In this sprint |
| Weekly email of a saved report | A scheduled email of the saved report | Proposed |
| PoE packs per class | A zip per learner for the SETA/QCTO verifier | Proposed |

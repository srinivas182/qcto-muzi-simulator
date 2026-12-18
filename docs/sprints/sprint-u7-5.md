# Sprint U7-5: reports, tranche claims and exit

Part of U7 "Apply to exit" (recap: `sprint-u7-recap.md`). Approved by Srini with all 11 U7 PRs (18 Dec 2026).

## U7-5a Reports and claims
**What we build**
- **Monitoring reports from live data.** Each project has quarterly report dates (its SLA). Beside each one the
  provider presses Generate. The report is filled on the SETA's monitoring template (HQ uploads it; the starter
  stands in until then). It covers the quarter's figures: registered, active, left, placed at a workplace,
  attendance, confirmed workplace hours, competent results and stipend months proven. It also adds a per-centre
  table, with counts only and no names. "Issues and actions" is typed by hand. Draft first, then final; a final
  report ticks the date done.
- **Repeating rows.** Any generated document can carry tables after the form (an annex): rows per centre, per
  evidence item or per learner. Official templates can't hold a variable number of rows, and the annex keeps the
  locked footer and document number on every page.
- **Claim pack per tranche.** When every evidence item of a tranche is done, Claim pack downloads one ZIP:
  - a cover sheet (contract, tranche, amount, evidence counted);
  - every final learner agreement;
  - for finance, the stipend registers and bank statements for the months covered.

  Until then it lists what is missing. Downloading is audited, and the tranche shows when the pack was last made.
- **Late items red** on the board (already flagged since U7-2a). Generated reports are listed on the project.

**What leaders do:** MIS tools (for example SETA MIS exports, Skills-Wise-style LMSs) keep learner lists. Monitoring
reports and claim packs are assembled by hand in Word and Excel from several systems, and evidence is emailed.
**Their weaknesses:**
- Figures are retyped and go stale.
- Evidence is missing at claim time and found late.
- Packs are put together from inboxes.

## U7-5b Exit by route
**What we build**
- **Legacy route:**
  1. exit verification application (ETQA-EX02 layout) per class;
  2. achievement matrix annex (learner × unit standard);
  3. the SETA's outcome and corrections.
- **QCTO route:** the Statement of Results and Statement of Work Experience, then EISA registration with the
  programme's assessment centre or Quality Partner, then the result and certificate.
- **SETA query tracker:** each correction is logged, assigned, and closed with evidence.
- **Termination report** when a learner leaves.
- **Exit is blocked** until the learner's file is complete: agreement, results, workplace hours, stipends and
  moderation.
- **HQ sees counts only.**

**What leaders do:** they offer an SoR export; corrections are tracked in email and spreadsheets.
**Their weakness:** no single place shows whether a learner can exit, or why not.

## Roles
- **TP admin:** "Reports due" on the project with Generate and what is missing; Claim pack per tranche.
- **Finance (stipends.manage):** stipend files included in packs.
- **Centre manager:** "Ready for exit" per class (U7-5b).

## Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| Reports retyped from several systems | Generate from live records on the SETA's own template | U7-5a |
| Variable rows on fixed forms | Annex tables on any generated document | U7-5a |
| Evidence missing at claim time | Claim pack only when evidence is complete, with what is missing shown | U7-5a |
| Packs built from inboxes | One ZIP: cover, agreements, stipend proof | U7-5a |
| No single exit view | Exit checklist per learner and "Ready for exit" per class | U7-5b |
| Corrections lost in email | SETA query tracker with owner and closing evidence | U7-5b |
| Direct SETA upload | Upload where a SETA offers an API | Proposed later |
| QCTO01/02 MIS export files | Export in the QCTO MIS layout | Proposed later |

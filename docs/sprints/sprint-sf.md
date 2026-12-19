# Sprint SF: SETA forms (Services SETA first)

Srini (19 Dec 2026): use the forms Muzi sent so every document the platform produces is the SETA's own layout,
filled in automatically. Muzi is sending the rest.

## What we received (zip "S.S.M 2026", 9 files)

| Muzi's list | Received | Kind of file | How we use it |
|---|---|---|---|
| 1 Enrolment form (Services SETA) | Skills programme learner enrolment form | flat PDF, 7 pages | Official Services SETA template; fields placed on the page (SF-2) |
| 2/3 Employment contract and learner contract | Ekasi learnership/skills contract 2025 | Word | Ekasi's own template (provider copy, not official): `{{fields}}` |
| 5 Attendance register | Learner register | flat PDF, 25 rows | Template with a row grid (SF-2); more than 25 learners go to the annex |
| 6 Stipend proof | Bank payment history | PDF with real data | Reference only: the stipend proof format is the bank's export, so the platform attaches it, nothing to fill |
| 7 Termination report | Terminations and abscondment form (Services SETA) | Word | Official Services SETA template: `{{fields}}` |
| 11 Quarterly report | Facilitation report + Annexure A learner list | Excel (.xls) | Official Services SETA monitoring report: converted to PDF on upload, fields placed, learner list as the annex |
| 12 Statement of Results | SSETA SoR (a real learner's) | PDF with real data | Layout reference only: our SoR is redrawn to match; no names or IDs kept |
| extra | External moderation report (SSETA evaluator's) | PDF with real data | Reference: what the evaluator checks, for the moderation readiness checklist (SF-4) |
| extra | Site-visit declaration (SSETA) | flat PDF with names | Reference only |

**Still to come from Muzi:**
- the induction checklist;
- the declaration of authenticity, assessment plan and appeals form;
- the logbook and mentor checklist;
- the ETQA results spreadsheet;
- the exit verification application;
- the Statement of Work Experience;
- the EISA requirements and form;
- the SETA enrolment report;
- MICT SETA versions.

Until each arrives, the platform's starter template for that kind stays in use.

**POPIA:**
- Four files carry real people's details: names, ID numbers, an account number and phone numbers.
- They are used only as layouts. They are not committed to the repository, not uploaded as templates and not
  sent to any AI.
- Muzi is asked for blank forms from now on.

## What leaders do, and their weaknesses
- **SDP / LMS tools used in SA** (for example Skills Development and accredited-provider suites) ship their own form
  designs. Providers re-type everything into the SETA's PDF, or the SETA rejects the vendor layout.
- **Adobe Acrobat and DocuSign "prepare form":** you can place fields on any flat PDF, but nothing fills them from
  learner records, and repeating rows (registers) are manual.
- **SETA portals:** take uploads only. Every form is still hand-made.

## Gaps we fill and best recommendations
| Gap or recommendation | Status |
|---|---|
| Any SETA form, including flat PDFs and Excel, filled from the learner, class, employer and project records | SF-2 |
| Fields suggested automatically next to the form's own labels ("ID NUMBER", "CELL NUMBER"), HQ only checks them | SF-2 |
| Tick boxes (gender, equity, employed or unemployed) ticked from the record | SF-2 |
| Registers with a fixed number of rows: the rest goes to an annex with the same document number and footer | SF-2 |
| The right form picked by the programme's SETA (Services SETA programme → Services SETA form) | SF-1 |
| Our SoR and SoWE drawn in the SETA's layout | SF-4 |
| Moderation readiness checklist from what the SSETA evaluator checks | SF-4 |
| Bulk "print all enrolment forms for a class" in one PDF | Proposed for later |

## Sub-sprints
**SF-1, forms per SETA**
- Templates get a SETA (`quality_body`: blank means any).
- A document for a learner uses the template for the programme's SETA, or else the general one.
- HQ's Document templates page shows and filters by SETA.

**SF-2, flat PDFs and Excel**
- HQ places fields on a page preview: click where a value goes and choose it from the field list.
- Tick boxes and a row grid for registers.
- On upload, labels are found on the page and fields are suggested beside them.
- Excel files are converted to PDF on upload.
- The filler writes each value at its place, then stamps the document number and the locked footer as today.

**SF-3, the Services SETA pack**
- Srini uploads the blank official forms in HQ → Document templates (Services SETA) and checks the suggested
  fields: enrolment, termination and facilitation report.
- Muzi's academy uploads its own contract.
- A step-by-step guide and test documents for each.

**SF-4, layouts from references**
- The SoR in the SSETA layout.
- A moderation readiness checklist built from the external moderation report's sections.
- The remaining forms as they arrive.

## SF-1 report (19 Dec 2026)
- Templates already record their issuing body (`body`: "Services SETA", "MICT SETA", "QCTO"…). But every automatic
  document passed no body, so a Services SETA programme could get any form.
- Now every document derives it:
  - contracts, exit file and moderation report from the learner's programme's certifying body;
  - the monitoring report from the project's funding SETA.
- Matching ignores case and spaces. The SETA's own form wins; otherwise the general form. With no SETA known, the
  general form comes first.
- Test: `TemplateLibraryTest::test_the_form_of_the_programmes_seta_is_chosen`. Documents, Exit, Projects,
  Assessment, Learners and Workplace suites: 53 passed. PHPStan clean.

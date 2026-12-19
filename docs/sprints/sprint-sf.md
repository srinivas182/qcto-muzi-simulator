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

**Already in the Technical Support pack (Muzi, 19 Dec 2026):**
- The assessments carry their own cover pages: pre-assessment / assessment plan, declaration of authenticity
  (22 assessments) and the appeal section. SF-3 takes these from the pack as templates instead of new forms.
- The WIL logbook is the "Level 4 Workplace Logbook" (Word) in the pack.
- Services SETA's online external moderation request form (with the SDP checklist) was received separately.

**Still to come from Muzi:**
- the exit verification pack (SoR/transcript spreadsheet, bulk upload spreadsheet, verification report). It isn't
  in the zips received so far; only a MICT SETA verification report (PDF) is;
- the induction checklist;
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

## SF-2 report (19 Dec 2026)

**Flat PDFs**
- A PDF with no form fields is read line by line with positions (`pdftotext -bbox-layout`).
- A line that reads like a label gets a field just to its right, with the suggested value.
- Muzi's 6-page Services SETA enrolment form gets about 50 suggestions.
- The dictionary was tightened:
  - "E-MAIL ADDRESS" → email;
  - "SAQA qualification title" → title, not the SAQA ID;
  - middle and previous names are left blank, as they're not on the learner record.

**Excel**
- .xlsx, and .xls checked by its content and name, is turned into a PDF on upload (LibreOffice Calc, macros
  never run).
- The Docker image adds `libreoffice-calc-nogui`.

**Placing fields**
- The fields drawer shows each page (72 dpi, so one pixel is one point).
- HQ picks a field and clicks to move it, places a new one from the field list, or takes a suggested one off.
- The API accepts `anchor` moves, `remove`, and `add`.

**Filling**
- Placed values are written on a see-through layer over each page (dompdf + `pdftk multistamp`).
- The document number and the locked Mayura footer are stamped as before.

**Tests**
- New API tests: a flat form (suggest, move, add, remove, learner's document) and an Excel upload. Documents
  suite: 8 passed.
- New web test: placing on a page. Templates: 4 passed.

**Next (SF-3)**
- Srini uploads the blank Services SETA forms and checks the fields: enrolment, termination, facilitation report,
  and the external moderation request.
- The assessment cover pages and the logbook come from the TS pack.
- Tick boxes and register row grids.

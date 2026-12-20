# SF-4a — MICT exit verification pack (SoR, transcript, NLRD upload, verification report)

Source: MICT SETA's email "Link to Upload Exit Verification Supporting Documents" (received by Muzi, 20 Dec 2026) and its
blank templates: `SOR_Demo_template.xlsx` (both copies identical), `Transcript_Speadsheet.xlsx`,
`MICT_Bulk_Upload-NLRD_Submission.xlsx` and `MICT_SETA_Verification_Report_Template.doc` (22 pages). The templates are
blank official forms; they are used for their layout only and are not committed.

## What MICT asks for (desktop evaluation, within 10 working days)
| # | Document | Where it comes from in the platform |
|---|---|---|
| 1 | Verification Report Template: provider details (pages 1–2), learner list and sample | **SF-4a-4** filled from the academy, class, staff and results |
| 2 | SDP accreditation letter | **SF-4a-1** uploaded once per academy, with expiry |
| 3 | Assessor MICT SETA registration | **SF-4a-1** uploaded per assessor (number, scope, expiry) |
| 4 | Moderator MICT SETA registration | **SF-4a-1** uploaded per moderator |
| 5 | SLA of assessor | **SF-4a-1** uploaded per assessor |
| 6 | SLA of moderator | **SF-4a-1** uploaded per moderator |
| 7 | Assessment report | **SF-4a-4** generated from assessment decisions |
| 8 | Moderation report | **SF-4a-4** generated from moderation records |
| 9 | SOR or transcript spreadsheet | **SF-4a-2** generated in MICT's exact columns |
| 10 | MICT bulk upload: NLRD submission | **SF-4a-3** generated in MICT's exact columns |

## The MICT layouts (read from the blank templates)
- **SOR sheet** (17 columns): First Name, Middle Name, Last Name, ID Number, "ID (please leave it blank)" (MICT's own
  `=LEN(D)` check), SDP Name, Accreditation Number, US 1 ID/Title/Level/Credits, US 2 ID/Title/Level/Credits, Date of Issue,
  SOR Number. One row per learner per pair of unit standards.
- **Transcript** (151 columns): Last Name, Middle Name, National ID, Trade Name, Accreditation No, Certificate Number,
  Date of Issue, then 36 × (SAQA ID, Unit Standard Title, Level, Credits). One row per learner. (The template has no
  First Name column; we keep MICT's layout exactly and put the first name in a note column only if MICT confirms.)
- **NLRD bulk upload** (38 columns): number, surname, name, middle name, ID number, date of birth, ID type, title, gender,
  nationality, home language, citizenship, socio-economic status, disability, phones, email, enrolment and end dates,
  qualification ID, learnership registration number, achievement status, training provider, assessor registration number,
  assessment date, moderator registration number, moderation date, achievement date, home and postal address, province.
- **Verification report**: provider details (verification type, accreditation no, provider, host company, location,
  representative, address; programme type, title, SAQA ID, number of unit standards, NQF level and credits, electives,
  learners started/completed/certificate/SoR, assessor and moderator names, registration numbers and dates), the
  provider checklist (section 1), the internal moderation review checklist (section 2), the learner list (section 13,
  samples highlighted) and the sample table.

## What leaders do, and their weaknesses
- Learner-management systems (e.g. SA LMS/ETQA tools) export a generic learner list; staff retype it into each SETA's
  spreadsheet, NLRD codes are fixed by hand, and registrations and SLAs live in email folders. Missing or expired
  assessor registrations are found by the verifier, not before.

## Sub-sprints (small PRs)
- **SF-4a-1 Verification documents:** per academy: accreditation letter (number, scope, expiry); per assessor and
  moderator: MICT SETA registration number, scope, expiry, registration letter and signed SLA. Expiry warnings 60 days
  ahead. Feeds NLRD columns and the report.
- **SF-4a-2 Unit standards, SoR and transcript sheets:** HQ lists each legacy programme's unit standards (SAQA ID, title,
  level, credits), optionally mapped to topics; a learner achieves a unit standard when its topics are competent (all,
  when unmapped, once the SoR is issued). Class → download the SOR sheet and the transcript in MICT's columns.
- **SF-4a-3 NLRD bulk upload:** the 38 columns from the learner's QCTO details, enrolment, results and staff
  registrations, with MICT's code values; a "fix before sending" list for learners with missing fields.
- **SF-4a-4 Verification report, assessment report, moderation report:** pages 1–2, the learner list and sample
  (25%, highlighted) as Word, ready for the moderator to complete; assessment and moderation reports on the letterhead.
- **SF-4a-5 The pack:** on the class, the 10 items as MICT lists them, each ready / missing with its download, the
  10-working-day deadline from the date the email arrived, and **Download all (ZIP)** to upload to MICT's link.

## Gaps we fill and best recommendations
| Gap / recommendation | When |
|---|---|
| Spreadsheets in MICT's exact columns, filled from records (no retyping) | SF-4a-2, SF-4a-3 |
| Missing NLRD fields listed per learner before submission | SF-4a-3 |
| Registrations and SLAs with expiry warnings before the verifier finds them | SF-4a-1 |
| One pack with the deadline and a single ZIP for MICT's upload link | SF-4a-5 |
| The same pack for other SETAs (Services, CETA) from their templates | proposed for later |
| Upload straight to MICT's SharePoint link (needs a connection to their SharePoint) | proposed for later |

## SF-4a-2 report (delivered)
- `unit_standards` (platform catalogue) and `App\Programmes\UnitStandards`: list, replace (audited), and a paste reader
  for lines copied from Excel or the SAQA site (tabs, "|" or ";"; headings skipped; type optional).
- `App\Reports\Seta\MictSheets`: summary, **SOR sheet** (MICT's 17 columns exactly, two unit standards a row, learner
  details repeated on each row, MICT's `=LEN()` check kept, ID numbers as text, real dates) and **transcript** (151 columns,
  up to 36 unit standards). Only learners with an issued Statement of Results; the rest are named. Exports audited.
- API: HQ `GET/PUT /platform/programmes/{code}/unit-standards`, `POST /platform/unit-standards/parse`;
  academy `GET /cohorts/{id}/mict`, `/mict/sor.xlsx`, `/mict/transcript.xlsx` (reports.export).
- Web: HQ **Unit standards** card on the programme page; **MICT exit verification sheets** card on the class exit page.
- Version 1 lists every unit standard of the programme for a learner whose SoR is issued (the SoR certifies them all).
  Mapping unit standards to topics, so partial achievement shows per unit standard, is proposed for later.
- To confirm with MICT: the transcript template has no First Name column (kept exactly as MICT wrote it), and whether
  a learner with more than two unit standards takes several SoR rows (as built) or one row.
- Tests: MictSheetsTest (HQ list, paste, validation; both sheets cell by cell; >36 flagged), mict.test.tsx, classExit.

## SF-4a-3 report (delivered)
- `App\Reports\Seta\MictNlrd`: MICT's **NLRD bulk-upload sheet** in the 38 columns of MICT_Bulk_Upload-NLRD_Submission.xlsx,
  headers kept exactly as MICT wrote them (including "TITTLE", "CITIZIENSHIP", "REGISTRATIOJN", "HOME ADDRESS LINE3"),
  because a bulk upload matches on the header text. One row per learner on the class (withdrawn and no-shows left out).
- Values come from records already kept: the learner's QCTO details (SAQA/QCTO codes for ID type, nationality, home
  language, citizenship, socio-economic and disability status, province), the enrolment (start, SoR date), the class
  (end date, qualification: the legacy SAQA ID on MICT's legacy route, otherwise the QCTO qualification), the SETA
  project's contract number for learnerships, the latest assessment decision and the latest agreed moderation (learners
  outside the moderation sample take the class's moderation date). Achievement status: Competent (SoR issued),
  Not yet competent (finished without one), or Enrolled.
- **Missing columns per learner**, by MICT's own column names, on the class exit page before downloading. Achievement
  columns are only asked for once a learner is competent; the learnership number only on a learnership.
- Assessor and moderator registration numbers stay empty and listed as missing until SF-4a-1 adds them to the staff
  records.
- API: `GET /cohorts/{id}/mict` now also returns `nlrd`; `GET /cohorts/{id}/mict/nlrd.xlsx` (reports.export, audited).
- Web: an NLRD section on the **MICT exit verification sheets** card (count, missing list, download).
- To confirm with MICT: whether the NLRD upload wants codes (as built, the same SAQA codes QCTO uses) or words, the
  date format (built as real dates shown yyyy/mm/dd), and the achievement-status values.
- Tests: MictNlrdTest (columns, a full row cell by cell, leading zeros, missing lists, learnership number, permission),
  classExit.test.

## SF-4a-1 report (delivered)
- `practitioner_registrations` (RLS): per assessor and moderator and SETA (MICT by default): registration number, scope,
  expiry, registration letter, signed SLA and its date. `tenants` gains the accreditation scope and letter.
- `App\Verification\VerificationDocuments`: overview (who assesses or moderates here, from their roles' permissions),
  save, file upload (PDF, JPEG or PNG of at most 8 MB, checked by content, stored encrypted), download (audited), and the
  registration numbers for other exports. Expiry state: in date, expiring (60 days or less), expired, no number, no expiry.
- The accreditation number and expiry stay where HQ records them (from the accreditation letter); the academy adds the
  scope and the letter itself.
- **NLRD (SF-4a-3) now fills the assessor's and moderator's registration numbers** from these records, and stops listing
  them as missing once entered.
- API (academy.manage): `GET /verification/documents`, `PATCH /verification/accreditation`,
  `POST|GET /verification/accreditation/letter`, `PUT /verification/registrations/{user}/{role}`,
  `POST|GET /verification/registrations/{user}/{role}/{letter|sla}`. Audited: registration saved, file uploaded, file viewed.
- Web: **Quality assurance → Verification documents**: one count of what needs attention, the accreditation card and a
  card per assessor/moderator with the form, state badge and the two files.
- Gaps we fill: leaders keep registrations in spreadsheets or a document library with no link to the learner
  records; here the numbers flow into the NLRD sheet and the verification report, and expiry is visible before a visit.
  Proposed for later: email the academy 60, 30 and 7 days before an expiry; let assessors upload their own letter and SLA
  from their profile; the same records for other SETAs (Services, CETA).
- Tests: VerificationDocumentsTest (save, validation, file type, encrypted storage, download, audit, other academy,
  permission), MictNlrdTest (numbers filled), verificationDocuments.test.tsx.

## SF-4a-4a report (delivered): verification report (Word)
- `App\Reports\Seta\MictVerificationReport`: the provider's part of MICT's exit verification report as a Word file:
  1. provider details in MICT's own rows (pages 1–2: accreditation, provider, centre, representative, programme title,
     SAQA ID, unit standards, NQF level and credits, learners started/completed/SoR, assessors and moderators with their
     MICT registration numbers from Verification documents, assessment and moderation dates);
  2. the advisor's outcome table, left blank;
  3. MICT's provider checklist: Yes/No only where records answer it (learner list, moderation evidence, progress
     tracking, SLAs and registrations, summative results, attendance), each with where to find the evidence; the rest blank;
  4. the sample: every internally moderated portfolio, then spread evenly to reach at least 25%;
  5. the full learner list with the sample highlighted; 6. the approval table.
- `DocxWriter` gained paragraphs, tables (header row, highlighted rows, widths) and a footer on every page (the locked
  "Developed and Maintained by Mayura Consultancy Services" line).
- On MICT's legacy route the report names the legacy qualification; otherwise the class's QCTO qualification.
- API: `GET /cohorts/{id}/mict` returns `report` (learners, sample); `GET /cohorts/{id}/mict/verification-report.docx`
  (reports.export, throttled, audited). Web: a download on the MICT card.
- Gaps we fill: leaders hand the provider MICT's blank Word file to retype; here pages 1–2, the checklist evidence,
  the sample and the list are filled from the class. Proposed for later: let the moderator complete the findings
  sections online and sign; the same report for other SETAs.
- Tests: MictNlrdTest (report content, highlighted sample row, footer, audit; sample rule), classExit.test.

## SF-4a-4b report (delivered): assessment and internal moderation reports (PDF)
- `App\Reports\Seta\ExitReports`: two numbered PDFs on the letterhead (QR check, locked footer), MICT items 6 and 7.
  - **Assessment report:** totals (competent, not yet competent, in progress), assessment dates, assessors with their
    MICT numbers, and per learner: required assessments passed, opportunities used, last decision, assessor, result.
  - **Internal moderation report:** learners, portfolios moderated, the 25% sample (met or not), agreed / sent back /
    open, moderators with their MICT numbers, and every moderated decision with the reason, outcome, date and comments.
  - Signature lines for the assessor and moderator. No ID numbers (the verification report's learner list has them).
- API: `GET /cohorts/{id}/mict` returns `exit_reports`; `GET /cohorts/{id}/assessment-report.pdf` and
  `/moderation-report.pdf` (reports.export, throttled, audited, registered as issued documents).
- Web: both downloads on the MICT card, with a warning while the 25% sample is not met.
- Gaps we fill: leaders print these by hand from spreadsheets; here they come from the recorded decisions, so the
  numbers match the SoR, NLRD and verification report. Proposed for later: the moderator signs the report online.
- Tests: MictNlrdTest (summary, both PDFs, audit, issued documents), classExit.test.

## SF-4a-5 report (delivered): the MICT pack
- `App\Reports\Seta\MictPack`: MICT's ten items in its order (verification report, accreditation letter, assessor and
  moderator registrations, their SLAs, assessment report, moderation report, SoR or transcript, NLRD), each ready or
  with the reason and what to do. `cohorts.seta_pack_requested_on`: the day MICT's email arrived; the due date is 10
  South African working days later (public holidays excluded, e.g. 16 December), with days left or days late.
- **Download pack (ZIP):** every item that can be produced now, numbered as MICT lists them (01 … 10), the uploaded
  letters and SLAs decrypted into it, and a README with the due date and what is still missing. Audited.
- API: `GET|PUT /cohorts/{id}/mict/pack`, `GET /cohorts/{id}/mict/pack.zip` (reports.export, throttled).
- Web: **MICT exit verification pack** card at the top of the class exit page; the sheets card stays below with details.
- Fixed on the way (Srini's test): HQ route card. "MICT SETA" was a grey placeholder that looked filled in; the hint now
  says to type the SETA, and switching to Legacy fills in the suggested SETA when there is one.
- Gaps we fill: leaders leave the provider to gather ten documents from folders and email threads against a deadline
  they track themselves; here the class shows what is missing and builds the upload in one click. Proposed for later:
  upload straight to MICT's SharePoint link; the same pack for Services SETA and CETA.
- Tests: MictNlrdTest (ten items, reasons, deadline with a public holiday, ZIP contents and README, permission), classExit.test.

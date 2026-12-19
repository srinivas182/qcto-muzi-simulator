# SF-4c report — SETA enrolment report (delivered)

Spec: `docs/sprints/sprint-sf4.md` (SF-4 plan). Muzi: no SETA enrolment report exists; "please develop for our internal use".

## Gaps we fill and best recommendations
| Gap / recommendation | Status |
|---|---|
| One report per class with the details SETAs ask for at registration (ID, date of birth, gender, population group, disability, citizenship, home language, employment), plus agreement, induction and acceptance-letter status | delivered |
| Same data as a PDF on the letterhead (numbered, QR) and as a styled Excel sheet ready to print or upload | delivered |
| ID numbers and phones kept as text in Excel, so leading zeros survive | delivered |
| Only staff with "export reports" get it; every export is numbered and audited (POPIA) | delivered |
| A SETA's own upload template filled column for column | SF-4a, when Lillian's spreadsheet arrives |

## Delivered
- `App\Reports\EnrolmentReport`:
  - `data()`: class facts (programme, SAQA ID, NQF level, quality partner, funder, SETA contract, class, centre, dates, learners) and one row per learner, current learners first;
  - `pdf()`: landscape A4 on the class centre's letterhead, numbered with a QR check. It leaves out e-mail and home language to stay readable;
  - `xlsx()`, using PhpSpreadsheet (new dependency, MIT): the academy logo and details in a header block, a coloured heading row, the data as text, borders, frozen headings, filters, auto widths, landscape and fit to one page wide, the heading row repeated on each printed page, and a footer with the document number and the MCS line.
- `GET /api/v1/cohorts/{id}/enrolment-report` (PDF) or `?format=xlsx`. Needs `reports.export`, throttled, audited as `reports.enrolment_report`. Centre limits apply (CS-2).
- `FieldDictionary::profile()` is now public (shared with the report).
- Web: a **SETA enrolment report** card on the class page with **Download PDF** and **Download Excel**, for staff who can export reports.
- Tests: `EnrolmentReportTest` (PDF text, Excel header block, headings, text cells, frozen pane, filter, two numbered documents, audit, a learner refused) and `cohorts.test.tsx` (download; card hidden without the permission).

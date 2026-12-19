# Sprint SF-3 — Professional documents: letterhead, letters, induction, received forms

Approved by Srini, 19 Dec 2026, from Muzi's answers:
- no induction checklist exists (we develop one);
- no Statement of Work Experience exists (we develop one);
- EISA isn't used yet (legacy route only);
- no SETA enrolment report example exists (we develop one);
- add an automatic letter of registration and acceptance;
- every spreadsheet, report and letter must look professional, with the academy's or centre's logo and address, and digital signatures.

## Sub-sprints
| # | What | |
|---|---|---|
| SF-3a | Academy letterhead (logo, legal name, registration, accreditation, SDP code, SETA, address, contact, signatory and signature); centre address and contacts; document numbers; a public QR check; applied to existing PDFs | this spec |
| SF-3b | Letter of registration and acceptance: made and e-mailed when a learner is placed in a class; signed digitally; kept for the learner | next |
| SF-3c | Induction checklist: the learner ticks and signs in the app, the academy countersigns | next |
| SF-3d | Received SETA forms and TS pack cover pages and logbook loaded as templates (tick boxes, register rows) and a step-by-step guide for Srini | next |
| SF-4 | SoR in the SETA layout (Lillian's sheet), moderation and verification readiness checklist, Statement of Work Experience on the letterhead, SETA enrolment report (PDF and Excel), signature chase, learner document wallet | after |

## What market leaders do
- SA learner-management systems and SDP tools (Edu-Tracker style, LMS add-ons): fixed report layouts with the provider's logo pasted into a Word header. Letters are mail-merged by hand.
- Global LMSs (Docebo, TalentLMS, Moodle): certificates with a logo, a certificate ID and sometimes a verify URL. Little else is branded.
- E-signature tools (DocuSign, SignRequest): an audit trail per document, but separate from the training records.

## Their weaknesses
- Logo and address are set per report template, so documents drift apart, and a centre's own address is rarely supported.
- No way for a SETA verifier or employer to check a letter or SoR is genuine without phoning the provider.
- Signatures are scanned images pasted in, with no record of who signed and when.
- Excel exports are raw data dumps, not printable.

## Gaps we fill and best recommendations
| Gap / recommendation | Status |
|---|---|
| One letterhead set once per academy, used by every PDF, letter and spreadsheet | SF-3a |
| A centre's own address, phone and e-mail on documents for that centre | SF-3a |
| A document number on every issued document, and a QR code anyone can scan to check it is genuine (no personal data shown) | SF-3a |
| Signatory and signature image on file. Each use is recorded, with who, when and the document number | SF-3a (record); SF-4 (full trail page) |
| Withdraw a document (the QR then shows "withdrawn") | SF-3a |
| Acceptance letter sent automatically on placement | SF-3b |
| Induction checklist signed in the app | SF-3c |
| Styled, print-ready Excel (header block, frozen headings, page setup) | SF-4 (first Excel export) |
| Learner document wallet; missing-signature reminders | SF-4 |
| EISA forms | parked (legacy route only) |

## SF-3a design
- **Academy details** already hold the legal name, registration, accreditation, SDP code, VAT, address and contacts.
- **Letterhead settings** (academy settings): signatory name and title, a SETA line, a footer note. Logo and signature images are uploaded privately (PNG/JPG, max 1 MB) and embedded in documents; the logo falls back to the branding logo.
- **Centres** get an address, phone and e-mail. Documents for a centre show it under the academy name.
- **Document register** `issued_documents`:
  - number per academy and year (`DOC-2027-000123`);
  - kind and title;
  - subject (the learner's enrolment, for example) and centre;
  - SHA-256 of the issued file;
  - who issued it, and when;
  - whether it was withdrawn, and why;
  - a random public check code.
- **Public check**: `GET /api/v1/verify/{code}` and the web page `/verify/:code`. They show only the document type, number, academy, issue date and status. No learner data.
- **QR code** (SVG, made on our server) on each issued PDF, pointing at the check page.
- **First users:** the Statement of Work Experience moves onto the letterhead and is registered when issued.

## SF-3a report (delivered)
- `App\Documents\Letterhead`:
  - settings: signatory, title, SETA line, footer note;
  - private logo and signature images (PNG/JPG ≤ 1 MB, checked as images);
  - `for($tenant, $centre)` gives every template the legal name, the "t/a" trading name, the registration, accreditation, SDP and VAT numbers, the address and contacts (the centre's own when given), the logo (or the branding logo, fetched once a day), the signature and the brand colour.
- `App\Documents\DocumentRegister` and `issued_documents` (with RLS):
  - `reserve` gives each document a number per academy and year (`DOC-2027-000001`) and a random check code;
  - `seal` stores the file's SHA-256 and writes the audit entry;
  - `withdraw` marks a document withdrawn (audited);
  - `qr()` makes a PNG QR code on our server;
  - the check URL is on the academy's own domain.
- Public check: `GET /api/v1/verify/{code}` on the academy's host. It shows only the type, number, academy, issue date and status. Web page `/verify/:code`.
- Blade partials `documents.letterhead` (header with logo and details; footer with number, QR and the MCS line) and `documents.signature`. `PdfDocument::render` never loads anything remote.
- Centres: new `phone` and `email` columns (the address already existed).
- API (`academy.manage`):
  - `GET|PUT /letterhead`;
  - `POST|DELETE /letterhead/images/{logo|signature}`;
  - `PUT /letterhead/centres/{id}`;
  - `GET /letterhead/preview` (sample PDF);
  - `POST /documents/issued/{id}/withdraw`.
- Web: a **Letterhead** card on Academy. It covers missing-details hints, the signatory form, logo and signature uploads, centre contacts, a preview, and the issued documents with check and withdraw. Strings in en/af/zu/xh.
- The Statement of Work Experience is now on the letterhead (the class's centre), numbered, QR-checkable and signed by the academy signatory. Each issue is registered.
- Tests: `LetterheadTest` (settings, upload checks, centre contacts, preview, numbering, SHA-256, public check without personal data, another academy's host can't see it, withdraw), `letterhead.test.tsx`.

## SF-3b report (delivered)
- `App\Documents\AcceptanceLetter`: the letter of registration and acceptance.
  - One A4 page on the letterhead of the class's centre: learner, ID ending, programme, quality partner, funder, centre and address, class, start and end dates, next steps, and how to contact the centre.
  - Signed by the academy signatory, numbered and QR-checkable.
  - The file is kept (`issued_documents.path`), so a download is byte-for-byte what was sent.
  - A reissue withdraws the earlier letter ("Replaced by DOC-…").
- `SendAcceptanceLetters` job: dispatched after placements are saved (after commit). It skips learners who already have a letter and is controlled by Letterhead → "Send acceptance letters automatically" (on by default). The e-mail (`AcceptanceLetterIssued`) is sent when the learner has an address; learners without one still get a letter staff can download.
- API:
  - `GET /enrolments/{id}/acceptance-letter`, for staff or the learner. Staff with learners.manage get one made if a learner was placed before this sprint.
  - `POST /enrolments/{id}/acceptance-letter` reissues the letter and e-mails it.
- Web: a **Letter** link on each learner in the class, and the auto-send switch on the Letterhead card.
- Tests: CohortTest `placed learners get their acceptance letter on the letterhead`, and the letterhead web test (switch).

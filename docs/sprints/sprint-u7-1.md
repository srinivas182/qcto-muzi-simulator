# Sub-sprint U7-1: Template library

Status: spec for approval (18 Dec 2026). Part of [U7 Apply to exit](sprint-u7.md).
Two PRs: **U7-1a** library, upload, versions, starters; **U7-1b** field mapping, filled documents, completeness gate.

## 1. Problem

Every step from apply to exit produces a document a SETA or QCTO will check. Today those are Word files copied
between people. When a SETA changes a form, nobody knows which version a learner signed, and the SETA's reports
show the result: blank fields, missing signatures and dates, forms not filed. Muzi is sending some forms tomorrow
and requesting the rest from the SETA, so the system must accept forms **as and when** they arrive, without a
developer.

## 2. What the leaders do

- **Wemasoft**: paperless registration to PoE; providers share workbooks and learner guides; forms are part of
  the product.
- **skillSYMS / eduSYMS**: digital PoE with document upload; QCTO MIS exports and Statements of Results.
- **aNewSpring (New Leaf)**: moderation workflow added to an LXP; documents attached to assignments.
- **General document tools** (DocuSign, PandaDoc) used by some providers: templates with merge fields and
  e-signature, but no knowledge of learners, SETAs or required evidence.

## 3. Their weaknesses

1. Fixed forms: a new SETA version waits for the vendor's next release.
2. Word files passed around: no version control, no record of which version a learner signed.
3. Nothing stops an incomplete form; blanks are found by the SETA, months later.
4. Provider QMS documents and official SETA forms are mixed in one folder with no owner.
5. Generic e-signature tools know nothing about the learner record, so every field is typed again.

## 4. What we build

### U7-1a Library, upload, versions, starters
- **Library with two owners.**
  - *Official* (HQ): SETA and QCTO forms for every provider. Each has a **kind** (learnership agreement,
    employment contract, induction checklist, declaration, assessment plan, appeal, attendance register,
    logbook/mentor checklist, termination report, achievement matrix, exit verification application,
    monitoring report, SoR, SoWE, EISA registration), a **body** (QCTO, MICT SETA, Services SETA, …) and the
    **route** it applies to (QCTO, legacy or both).
  - *Provider* (TP back office): the TP's own documents (policies, PoE index, induction pack, appeal form,
    letters), visible to that TP only.
- **Upload as and when.** DOCX or PDF up to 10 MB, virus-checked and type-checked by content, not name. Each
  upload is a new **version** with a note ("what changed") and a start date. Old versions stay readable.
- **Which version applies.** New documents use the latest published version. A class already running keeps the
  version it started with, unless HQ marks the change **required** (then the TP sees "re-sign needed" in U7-3/4).
- **Starter set.** 14 starter templates built from the documents Muzi already sent (MICT learnership agreement,
  SETA monitoring report, internal moderation report, ETQA-EX02 exit verification) and our existing SoR and SoWE.
  Each is labelled **Starter** until HQ uploads the official file. HQ sees a **Waiting for** list.
- **TP: copy or upload.** A TP can copy an official template to adapt (required fields stay locked) or upload its
  own. A TP that gets a newer SETA form first can use it at once for itself and tick **Suggest to HQ**; HQ sees it
  in a review list and can publish it to all providers in one click.
- **Audit.** Every upload, publish, retire and suggestion is in the audit log.

### U7-1b Field mapping, filled documents, completeness gate
- **Find the fields.** On upload the system finds:
  - `{{placeholders}}` in DOCX, if the form has them;
  - blanks after labels ("Surname: ______", empty table cells next to a label);
  - PDF form fields;
  - signature and date lines.
- **Suggest what fills each one.** From our data dictionary: learner (names, ID number, date of birth, contact,
  address), programme (title, SAQA ID, NQF level, credits, route, certifying body), project and employer (from
  U7-2), mentor, assessor, moderator, dates and signatures. AI may help match labels to the dictionary, using
  **only the blank template text**, never learner data.
- **Confirm with one click per field** (or "accept all suggestions"). Each field can be marked **required**.
  Fields HQ marks required cannot be un-marked or removed in a TP copy.
- **Preview** with a sample learner before publishing.
- **Fill and produce PDF.** DOCX: placeholders and mapped blanks are filled in the original file, then converted
  to PDF, so the layout matches the SETA's form exactly. PDF: form fields are filled and flattened.
- **Completeness gate.** A document cannot be generated as final while a required field is empty; the screen
  lists what is missing and who must supply it. Signature fields stay open until signed (U7-3).
- **Stamped.** Every page carries the template name and version, the document ID, the date generated and the
  locked footer. Final documents are stored against the learner and never edited; a correction is a new
  document that replaces the old one, with both kept.

## 5. Ease of use by role

| Role | What they do | How easy |
|---|---|---|
| HQ | Drag a file in → confirm suggested fields → publish | 3 steps; "Waiting for" list shows starters still to replace |
| HQ | Review TP suggestions | One list, publish or decline with a note |
| TP admin | "Our documents" tab: copy an official one or upload their own | Same 3 steps; locked fields shown with a lock |
| TC manager | Nothing to set up; documents just appear filled in their to-do lists from U7-3 | Zero setup |
| Learner, mentor, company | See only filled documents to check and sign (U7-3/4) | Never see a template |

## 6. Technical design

- Tables (all with `tenant_id` nullable for official, RLS: official rows readable by all tenants, writable only
  by platform; provider rows by their tenant only):
  - `document_templates` (id, tenant_id, owner official|provider, kind, title, body, route, status
    draft|published|retired, based_on_id, suggested_to_hq_at, timestamps).
  - `document_template_versions` (id, template_id, number, file_path, file_type docx|pdf, sha256, note,
    starts_on, required_change, is_starter, published_at, published_by).
  - `document_template_fields` (id, version_id, key, label, source, required, locked, position data).
  - `generated_documents` (id, tenant_id, version_id, subject type/id, status draft|final|replaced,
    file_path, missing_fields, document_number, replaced_by_id, generated_by, timestamps). Used by U7-3 onwards.
- Services: `TemplateLibrary` (upload, publish, copy, suggest), `TemplateFields` (detect, suggest, confirm),
  `DocumentFiller` (fill DOCX via the file's XML, fill PDF form fields, convert, stamp), `FieldDictionary`.
- API under `/api/v1/platform/templates…` (HQ) and `/api/v1/templates…` (TP), permissions `templates.manage`
  (HQ) and `documents.manage` (TP admin).
- Conversion: DOCX → PDF with LibreOffice running headless in the worker, as a queued job with a 60-second
  limit; PDF form filling with `pdftk`. **Image size grows by about 200 MB** (LibreOffice Writer only);
  alternative below.
- Web: HQ `Templates` page (library, upload, mapping, waiting-for, suggestions); TP `Documents` page.
  Lazy chunks ≤ 25 KB; keys under a new HQ-code prefix `tl`.
- Storage: private disk, never public URLs; downloads through signed, short-lived routes with an audit entry.

### Alternatives considered
| Option | Pros | Cons | Choice |
|---|---|---|---|
| Fill the original DOCX, convert with LibreOffice | Layout identical to the SETA form | +200 MB image, conversion job | **Recommended** |
| Re-draw each form in HTML, render with dompdf (as SoR today) | Small, fast | Looks different from the SETA's form; every new form needs a developer | Keep for SoR/SoWE only |
| Keep DOCX output only | No conversion | Editable after signing; not acceptable as evidence | Rejected |

## 7. Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| New SETA forms need a developer | Upload, map fields, publish; no code | This sprint (U7-1a/b) |
| Unknown version signed | Version and document ID on every page; old versions kept | This sprint |
| Blank required fields reach the SETA | Completeness gate blocks final documents | This sprint (U7-1b) |
| TPs wait for HQ | TP uses a newer form at once and suggests it to HQ | This sprint (U7-1a) |
| Templates not ready yet | Starter set from Muzi's documents, replaced on upload | This sprint (U7-1a) |
| Typing the same data again | Fields filled from the learner, programme, project and people | This sprint (U7-1b) |
| Mixed official and own documents | Two owners, clear labels and locks | This sprint |
| Scanned (image-only) PDF forms | Click to place fields on the page | Proposed later |
| Re-issue after a required change | "Re-generate for this class" in one action | Proposed for U7-3 |
| Afrikaans/Zulu versions of a form | Language variant per template | Proposed later |

## 8. Risks

- Some SETA DOCX files split words across formatting runs, which hides `____` blanks: mitigated by normalising
  runs before detection, and by manual mapping if detection misses a field.
- LibreOffice conversion can be slow on large forms: queued, with a time limit and a clear "retry" state.
- Starter wording may differ from the official form: labelled **Starter** everywhere until replaced.

## 9. Done when

- HQ can upload, map, preview and publish an official template; TP can copy, upload and suggest.
- A filled PDF is produced from a DOCX and from a PDF form, matching the layout, stamped and footer-locked.
- Final generation is blocked while a required field is empty.
- RLS tests prove a TP cannot see another TP's templates or documents; locked fields cannot be removed.
- All CI checks green; sizes within budget; report written.

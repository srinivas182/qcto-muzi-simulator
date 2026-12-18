# Report U7-1b: Field mapping, filled documents, completeness gate

Spec: [sprint-u7-1.md](sprint-u7-1.md). Approved by Srini, 18 Dec 2026 (LibreOffice on the server included).

## What was built
- **Fields found on upload.** Word forms: `{{placeholders}}` (also when Word splits them across runs),
  "Label: ______" blanks, "Label:" at the end of a line, and a label cell next to an empty cell in a table.
  PDF forms: their form fields (check boxes are left for ticking by hand). Bold or heading-style lines are read as
  section headings, so "Name" under "EMPLOYER DETAILS" is the employer's name.
- **Suggested by words, not AI.** `FieldDictionary` matches each label (and its heading) to the learner,
  enrolment, class, centre, programme (including the U7-0 route and certifying body), provider, workplace
  (employer and mentor), and signatures with their dates ("Signature of Learner … Date" → learner's signature
  date). Project, SDL and assessor fields are in the dictionary and fill once U7-2 and U7-4 store them; until
  then HQ can mark them "typed in when the document is made". No AI is needed, so no form text leaves the server.
- **Check fields** (HQ and provider): one drawer lists every field with what fills it, the suggestion, and
  Required. **Accept all suggestions** confirms in one click. **Preview with a sample learner** downloads the form
  filled for a made-up learner, marked SAMPLE. **Publish stays disabled until the fields are checked.**
- **Locked fields.** In a provider's copy, every field HQ made required is locked: it cannot be un-required.
- **Filled PDF in the form's own layout.** Word forms are filled in the original file and converted by
  LibreOffice; PDF forms are filled and flattened with pdftk. Every page is stamped with the template, version,
  starter flag, document number, date and the locked footer "Developed and Maintained by Mayura Consultancy
  Services". Drafts say DRAFT across every page.
- **Completeness gate.** `POST /api/v1/documents` makes a learner's document from the template in force for
  that class. A draft may have gaps (listed); a **final document is refused while any required field is empty**,
  and the answer lists exactly which ones. Signatures stay open until signing in U7-3.
- **Never edited.** A new final replaces the earlier one (marked replaced, both kept). The learner's ID number is
  stored only inside the PDF (the record keeps the last four digits). Downloads are audited.
- **Server:** the image adds LibreOffice Writer (no GUI), pdftk and fonts; CI installs the same tools.
- **Phone app:** HQ-only words (routes, templates, build controls) are kept out of the app bundle (3.58 MB of 3.6).

## Where providers use it next
The learner screens that make each document (agreement at contracting, registers, logbooks, exit forms) come in
U7-3 to U7-5; they call the same endpoint. Today a provider can check fields, preview and publish its forms.

## Checks
API: TemplateFieldsTest (a SETA-style Word form with headings, blanks, a table and a split placeholder; a
fillable PDF; locked fields; final refused with the missing list; replace; another provider cannot open it) and
TemplateLibraryTest: 6 tests, 118 assertions; full suite; PHPStan; Pint. Web: 457 tests, lint, types, build;
first load 158.6 KB; QA language part 11.4 KB. Mobile: 71 tests; bundle 3.58 MB.

## Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| Same data typed on every form | Fields filled from the records | Done (U7-1b) |
| Blank fields reach the SETA | Final refused while a required field is empty | Done |
| Layout differs from the SETA form | The SETA's own file is filled | Done |
| Which version was used | Template, version and document number on every page | Done |
| Provider removes a required field | HQ's required fields locked in copies | Done |
| Scanned (image-only) PDF forms | Click to place fields on the page | Proposed later |
| Repeating rows (registers, matrices) | Fill a table row per learner or day | Proposed for U7-4/U7-5 |
| Labels the words don't recognise | Optional AI suggestion on the blank form only | Proposed later |
| Re-issue after a required change | "Make again for this class" | Proposed for U7-3 |

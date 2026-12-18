# Report U7-1a: Template library, upload, versions, starters

Spec: [sprint-u7-1.md](sprint-u7-1.md). Approved by Srini, 18 Dec 2026.

## What was built
- **Library with two owners.** `document_templates` and `document_template_versions`, with row-level security
  that lets every provider read official rows (tenant NULL) and only its own; writes reach only the owner's rows.
- **HQ → Document templates** (`/hq/templates`, permission `templates.manage`, also given to Content Managers):
  upload an official form, see the **Waiting for** list (forms still on the starter), upload the official file
  as a new version ("Upload official form"), publish with **"Classes already running must move to it"**,
  download, retire, and accept or decline providers' suggestions.
- **Provider → Document templates** (`/admin/documents`, permission `documents.manage`, held by TP admins):
  official forms (read only), **Copy to adapt**, upload its own documents (policy, PoE index, induction pack,
  letter, other) or its own version of an official form, publish, retire, **Suggest to HQ**.
- **Starter set**: 14 Word templates built from Muzi's documents (learnership agreement, employment contract,
  induction, declaration, assessment plan, appeal, attendance register, logbook/mentor checklist, termination,
  achievement matrix, moderation report, exit verification (ETQA-EX02 layout), monitoring report, EISA
  registration). Each uses `{{field}}` placeholders that U7-1b fills, and says it is a starter.
- **Which version applies** (`TemplateLibrary::versionFor`): new documents use the latest published version in
  force; a class that started earlier keeps the version in force at its start, unless a later version is a
  required change. `current(kind, body)` prefers the provider's own published form, then the official one.
- **Safe files**: checked by content. Word must be a real .docx without macros or ActiveX; PDFs without
  JavaScript, launch actions or embedded files; zip bombs and path tricks refused; 10 MB limit. Files are private,
  downloaded only through the API, and every download, upload, publish, copy, suggestion and answer is audited.

Change from the spec: the server has no antivirus engine, so "virus-checked" is delivered as content checks that
refuse macros, scripts and embedded files (the ways a form can carry malware). An antivirus scan can be added
later if HQ wants one.

## Checks
API: TemplateLibraryTest 4 tests, 61 assertions (starters, replace a starter, safe files, provider copy/upload/
suggest, isolation between providers, HQ accept, permissions, version rules). Full API suite, PHPStan, Pint.
Web: 456 tests (2 new), lint, types, build. First load 158.6 KB; QA language part 11.0 KB.
Mobile: types, 71 tests.

## Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| New SETA forms need a developer | Upload as and when; each upload a version | Done (U7-1a) |
| Unknown version signed | Versions kept, rules for running classes | Done; stamped on every page in U7-1b |
| Providers wait for HQ | Provider uses a newer form at once and suggests it | Done |
| Forms not ready yet | Starter set, replaced on upload, "Waiting for" list | Done |
| Fields typed again on every form | Field mapping and filling | Next: U7-1b |
| Incomplete forms reach the SETA | Completeness gate | Next: U7-1b |
| Antivirus scan of uploads | Add ClamAV in the worker if HQ wants it | Proposed later |
| Provider sees when HQ publishes a required change | Notice on the provider's dashboard | Proposed for U7-3 |

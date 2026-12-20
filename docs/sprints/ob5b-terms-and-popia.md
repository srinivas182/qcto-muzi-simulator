# OB-5b: Terms of Use and POPIA notice pages (plus induction sign fixes)

Requested by Srini on 20 Dec 2026:
- "Terms, POPIA: it should be a link with default content."
- On the induction checklist, the typed name must match the learner's name.
- After signing, offer Home or Download.

## What market leaders do
- **Moodle Workplace, TalentLMS and Docebo:** a site-wide privacy and terms page, with versioned policies and re-consent when a policy changes. Moodle's policy tool records who agreed to which version.
- **SA providers' websites:** usually a generic PAIA/POPIA PDF from a template, rarely linked at the point of consent.

## Their weaknesses
- One policy for the whole platform, when in South Africa each academy is its own responsible party.
- Consent checkboxes without links (our own join page had this), so learners agree to text they cannot open.

## What we built
- **Default pages for every academy:**
  - `/terms` and `/privacy` on the academy's own address, served even before its website is published.
  - The text is filled in with the academy's name, legal name, registration number, address, email, phone and Information Officer.
  - Mayura Consultancy Services is named as operator. The Information Regulator's verified contacts are included (inforegulator.org.za, enquiries@inforegulator.org.za, 0800 017 160, eService complaints).
  - The locked Mayura footer is on both pages.
- **Linked at every point of consent and in footers:**
  - the join page (the phrase in each consent sentence opens the page in a new tab)
  - the apply page consent
  - the website footer
  - the "website coming soon" page
- **Academy edits:** Academy settings → "Terms of Use and POPIA notice".
  - The academy can edit the Markdown text or go back to the default, and set its Information Officer.
  - Any HTML typed into the text is stripped.
  - Each save raises the academy's version (consent version `2026-11.aN`), so learners and staff are asked to agree again at their next sign-in. The admin who published the change is recorded as agreeing.
  - Changes are audited (`legal.updated`, `legal.reset`).
- **Induction:**
  - Sign stays off until the typed name matches the learner profile, with a red hint showing the expected name. The server already refused a wrong name.
  - After signing, the page shows "Back to home" and a Download button, which becomes active once the centre countersigns.
- **Fixes:**
  - When two consent decisions were saved in the same second, the later one now wins (consents are ordered by their time-ordered id).

## Gaps we fill and best recommendations
| Gap / recommendation | Status |
|---|---|
| Consent checkboxes without links | **This sprint** |
| One notice for all academies | **This sprint**: per academy, with its own details and Information Officer |
| Re-consent when the academy changes its text | **This sprint** |
| Signing the induction with any name | **This sprint**: blocked in the UI, already blocked on the server |
| Afrikaans, isiZulu and isiXhosa versions of the notices | Later; the English text is the binding version, and translations need a legal check |
| PAIA manual page | Proposed later (academies with PAIA duties) |
| Learner "My name is wrong" correction request | Proposed **OB-5c** |
| HQ correcting a staff email address; refusing sign-up emails on the platform's own domain | Proposed **OB-5c** |

## Checks
Pint, PHPStan, the full API suite, web lint, types, build and size budgets. The `lgl` strings are in the QA language part. Two small link phrases were added to the learner part (xh 14.4 KB).

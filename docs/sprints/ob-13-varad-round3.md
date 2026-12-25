# OB-13: Varad's observations, round 3 (24 Dec 2026)

Source: "Observations for JuloCode Simulators 24-12-2026" (17 points). Each point is fixed and covered by a test.

| # | Observation | Fix |
| --- | --- | --- |
| 1 | The CV is removed when the form comes back with a mistake | A good CV (and a passport photo page or certified copy) is kept, encrypted, when the form comes back. The form says "We kept your file my-cv.pdf. Choose a file only to replace it." The kept file is used when the form is sent. Kept files that are never sent are deleted after 2 days. |
| 2 | Only a red border for a wrong email | A message under the field: "Enter an email address like name@example.com, or leave it empty." It shows as soon as you leave the field. |
| 3 | Say the CV type is not supported before sending | The public academy pages run no scripts (security policy), so the file type cannot be checked in the browser. The file picker shows only PDF and Word, and the hint says "Only PDF or Word files (.pdf, .doc, .docx)". If another file is forced, the message shows straight after sending, and nothing else on the form is lost (point 1). |
| 4 | Add learner, passport: checks before "Add learner"; no future birth date | Each field says what is wrong when you leave it: passport number (6 to 20 letters and digits), mobile, email, and "add a mobile or an email". The birth date picker stops at today, and the server refuses a future date too. The passport hint no longer says "13 digits". A gender choice was added for passports. |
| 5 | Add learner, SA ID: checks before "Add learner" | The same checks: 13 digits and a valid ID number, mobile, email. |
| 6 | Mobile and email in separate columns | The Learners table has Mobile and Email columns. |
| 7 | Search pop-up alignment | One clean search row: the second focus box inside it is gone. The row's line turns brand-coloured when in use. |
| 8 | A Close symbol instead of "Esc" | A Close (X) button. Esc still works. |
| 9 | Ask cannot count learners | Ask now has learner counts: total, by status, by ID type, joined this week. It can also count learners by a name typed in the question. The name never goes to the AI: it is sent as "Name 1", counted on our server, and put back in the answer. |
| 10 | No passport column in the template | The ID column is now "SA ID or passport number". |
| 11 | The ID number turns into 8.0E+12 in Excel | New Excel template (learners-template.xlsx): the ID and mobile columns are text, so Excel keeps every digit. It has an example row and a "How to fill" sheet. The CSV template stays as a second link. An ID that Excel already changed gets a clear message on import. |
| 12 | Gender shows "Female" without being asked | An SA ID number holds the gender, so the learner's details now say "Female (from the SA ID number)". For passports the gender is chosen on the form. |
| 13 | Back or reload opens Add learner again | The ?add=1 (and ?open=) part leaves the address once used. |
| 14 | New class: end date before start date | The end date picker starts at the start date. A message shows at once, and the form is not sent until it is fixed. The name, programme and start date also say when they are missing. |
| 15 | Invite staff: email check | A message under Email when you leave it (academy Team and HQ team). |
| 16 | Applications: show ID, phone and email | Each application row shows the ID's last 4 digits, the mobile and the email: the same details you can search by. |
| 17 | Applications CSV: "Heard about us" wrong; change the label | The answers are in words ("I tried a simulator on your website", "Grade 12 (matric)", "Contacted"). The headings are clear: "Highest school or study level", "How they heard about us", "Mobile". Mobiles are written so Excel keeps them as typed (082 123 4567), with no stray apostrophe. |

Found on the way:
- POPIA purge: old applications now delete their CV file too, and orphaned certified copies.
- The search row's inner focus outline came from a global focus style that Tailwind's `focus:outline-none` could not override.

## Gaps we fill and best recommendations

| Gap against the leaders | What we do | When |
| --- | --- | --- |
| Many application forms on low-cost phones lose uploaded files after a server-side error | Files are kept, encrypted, for 2 hours across tries | This sprint |
| Spreadsheet templates that Excel silently breaks (long ID numbers) | Text-formatted Excel template with an example row and instructions | This sprint |
| Admin assistants that either cannot count people or send names to the AI | Counts on our server; names sent as "Name 1" | This sprint |
| Forms that only show a red border, or only fail after pressing the button | Field messages on leaving the field, in four languages | This sprint |
| Checking the CV file type on the public form before sending | Needs a small, signed inline script, which the public pages' policy (no scripts) would have to allow | Proposed for later, if Srini wants it |
| Preview of the uploaded CV on the public form | Same reason as above | Proposed for later |

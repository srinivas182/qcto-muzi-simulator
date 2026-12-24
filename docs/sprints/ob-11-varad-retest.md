# OB-11: Varad's 16 observations, fixed and ready for retest (24 Dec 2026)

Srini shared the updated "Observations for JuloCode Simulators" (16 points, tester Varad). Points 1–5 and 10–12 were
fixed in OB-8, OB-9 and OB-10. This sprint fixes the other eight. A retest sheet for Varad lists all 16 with how to
check each one.

| # | Observation | Cause | What changed |
|---|---|---|---|
| 6 | Admin can't view a learner's CV | A Word CV (.doc/.docx) can't be shown in a browser, so the viewer only said "download it". | The CV viewer asks for `?as=pdf`. The server turns a Word CV into a PDF with LibreOffice (macros never run) and shows it on the page. The uploaded original is not changed. Download still gives the original file. |
| 7 | "Heard about us" shows the wrong answer | The drawer showed the stored code (`taster`) instead of the words the applicant picked. | The drawer shows the same words as the apply form, in the admin's language, for every answer. Highest grade gets the same fix ("Grade 12 (matric)" instead of "grade 12"). |
| 8 | "Add time" opens at the very bottom | The interview board put the new-time form under all interviews and times. | Opened from "Add time", the form comes first, right under the notice. It scrolls into view and the date is ready to pick. |
| 9 | No "Hours" and "Minutes" labels | The browser's date-and-time box has no labels on many phones and computers. | Three labelled boxes: Date, Hour (00–23), Minute (5-minute steps). The duration box is now called "Length (minutes)" so it can't be mixed up with "Minute". |
| 13 | Test code doesn't work for login by mobile | An academy admin who signed up at /start proved a mobile number with a code, but the account kept only the email. So no code was ever set for that number, and 123456 was refused. | The verified sign-up number is now saved on the admin's account, and existing admins get it too (a data migration, skipped if someone else in that academy already uses the number). If the code still fails, the message now adds: "If this mobile number is not on your account yet, sign in with your email instead." It still doesn't say whether a number has an account. |
| 14 | "Read my ID" gives no sign it was clicked | The public site has no scripts (for speed and safety), and the button looked the same while the photo uploaded. | Clicking turns the button grey and changes it to "Reading your ID…". "Send my application" does the same ("Sending…"). This is CSS only, in four languages. |
| 15 | Show errors before "Send my application" | The form had `novalidate`, so the browser's own checks were off and every error came back from the server. | The browser now checks required fields, the 13-digit ID pattern and the certification date before anything is sent. The date can't be in the future or more than 6 months old. A field turns red with a short hint as soon as you leave it. The ID number's check digit (a typo test) can only be checked on the server, so that message still shows after sending. |
| 16 | CV accepts any document | The file picker allowed any file, and the server's refusal only showed after sending. | The picker now offers only .pdf, .doc and .docx. The server still refuses anything else ("Upload your CV as a PDF or Word file, up to 5 MB"), and a test covers it. |

## Market leaders and our position

Applicant tracking tools (Greenhouse, Workable, BambooHR) open Word CVs in the browser by converting them, label time
pickers clearly, and check forms as you type. They depend on heavy scripts. Our public pages do the same checks
without scripts: HTML checks and CSS `:user-invalid`, so they stay fast on budget phones.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Word CVs unreadable without downloading | Show as a PDF on the page | This sprint |
| Admin sees codes, not answers | Show the applicant's words in the admin's language | This sprint |
| Forms only check after sending | Browser checks plus hints when a field is left | This sprint (apply form); proposed for other public forms |
| No feedback on slow uploads | Button greys and says it's working | This sprint |
| Phone sign-in broken for academy admins | Save the verified sign-up number | This sprint |
| Admin can't add or change their own mobile number | A "My mobile number" setting with a code check | Proposed |
| ID check-digit only checked on the server | A small, hashed inline check, if the no-script rule is relaxed | Proposed (needs Srini's OK) |

## Checks

- API: `ProviderSiteTest::test_ob11_…` (Word CV to PDF; no `novalidate`; date limits; PDF/Word picker; busy labels).
  `SignupTest` (the admin gets the sign-up number and signs in with 123456).
- Web: `site.test.tsx` "OB-11" (answers in words, CV asks for a PDF, Add time first with Date/Hour/Minute and focus).

## Retest result (Varad, 24 Dec 2026)

All 16 passed. One note on #2: "Did not find phone link on academy site". After a reset request on an academy,
the "sign in with your mobile number" advice was only words. OB-12 adds a "Sign in with my mobile number" link
there too, and both links open sign-in on the phone tab (`/sign-in?with=phone`).

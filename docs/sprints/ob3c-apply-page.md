# OB-3c: Apply page — no dead end at the ID step, modern design (20 Dec 2026)

Srini: four sample RSA ID PDFs could not be read, so the applicant was blocked; the apply page "looks like a box";
"how do we make it so easy for students to apply that they don't get frustrated?"

## What changed
- **ID reading tries harder** (on our server, nothing leaves it): text inside a PDF is used directly; up to two PDF
  pages at 300 dpi; the picture as it is, then cleaned (grey, enlarged, sharper) and turned 90/270/180 degrees, with a
  digits-only pass; names are read from the same picture once the number is found. At most about 15 seconds.
- **No dead end:** if the ID still cannot be read, the form opens with a friendly note and an ID number box (checked
  by its check digit). The uploaded file is kept; the provider sees "ID typed — check it against the photo"
  (the existing `id_read: false` badge). "Try another photo" is offered too.
- **Sample IDs:** when a 13-digit number is found but fails the check digit (common in internet samples), the note
  says so plainly.
- **One upload:** "The ID file I uploaded is already a certified copy" — tick it and give the stamp date; the same
  file is used, no second upload. The passport photo field appears only on the passport path.
- **Design:** branded side panel (programme, what happens next, contacts), a step bar (Your ID → Your details → We
  contact you), the form in three short groups, a dashed upload area, a POPIA note, phone-first spacing.

## What market leaders do
Onfido/Smile ID (KYC) let users retake or fall back to manual review; university application portals (UCT, Wits)
ask for typed ID numbers plus an upload.

## Their weaknesses
KYC tools hard-block on failed reads; portals make applicants type everything.

## Gaps we fill and best recommendations
| Gap | Recommendation | When |
| --- | --- | --- |
| Blocked when the ID can't be read | Type the number, keep the photo, provider checks | This sprint |
| Second upload for a certified copy | Reuse the ID file | This sprint |
| Box-like form | Branded panel, steps, grouped fields | This sprint |
| Reading progress invisible (15 s worst case) | A "Reading your ID…" state (needs a small script; the site's security policy allows none today) | Proposed |
| Live Home Affairs check | Add-on HQ can switch on | Proposed (already planned) |

## Checks
Pint, PHPStan, full API suite, site tests (new: unreadable ID typed, certified copy reused, sideways photo read,
sample-number detection).

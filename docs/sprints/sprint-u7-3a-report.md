# Report U7-3a: Apply with a photo of the ID

Spec: [sprint-u7-3.md](sprint-u7-3.md).

## What was built
- **Step 1 on the provider's website** (no JavaScript, works on any phone): choose the programme, photograph the SA
  ID (smart card front or green book photo page; JPEG, PNG or PDF up to 8 MB; the phone camera opens directly), with
  tips: flat, good light, four corners, no glare.
- **Read on our own server** (tesseract, already in the image; nothing is sent to an outside service): the 13-digit ID
  number is found and checked with its check digit (look-alike letters such as O/0 and I/1 corrected), and the
  surname and names are read where the card shows them. An unreadable photo is **refused at once** with what to fix.
- **Step 2 opens filled in**: names from the ID, the number shown only as "ending 9087" and **sealed** in a token
  (2 hours); a typed ID number is ignored. Names that do not match the ID (one OCR slip allowed) are refused.
- **Passport holders**: passport number plus a photo of the photo page (required).
- **Certified copy** (optional at apply; required later at contracting): the stamp date is checked: future or over
  6 months refused; 3 to 6 months accepted and flagged for the provider.
- **Stored safely**: ID photos and certified copies encrypted on the private disk; the page with the token is never
  cached; IP and time recorded; ID photos never used in an application are deleted after 2 days; files go with the
  application when it is purged.
- **Provider view** (Applications): identity checks (ID read, names match, certified copy age, already a learner
  here) and View ID / View certified copy (permission `learners.reveal_id`, each look audited).
- Words in English, Afrikaans, isiZulu and isiXhosa.

## Checks
API: ProviderSiteTest 16 tests (a real ID-card photo read by tesseract; blurry photo refused; wrong file refused;
names mismatch refused; 7-month copy refused; 4-month copy flagged; number taken from the photo, not the form; files
encrypted; provider view and audited download; passport path); existing site tests updated for the photo step.
CI now installs tesseract. Web 462 tests; first load 158.8 KB. Mobile 71 tests.

## Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| Wrong names and ID numbers | Read from the photo, sealed, mismatches refused | Done |
| Unreadable uploads | Refused at upload with tips | Done |
| Old certified copies | 3/6-month rule | Done |
| Duplicate applicants | Same programme updates the open application; "already a learner" flagged | Done |
| Passport machine-readable lines | Read the MRZ for passport holders | Proposed later |
| Live Home Affairs check | Add-on switch | U7-3c |

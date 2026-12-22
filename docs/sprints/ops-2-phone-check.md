# OPS-2: phone numbers to fix (22 Dec 2026)

Pending since OB-5c (Srini: "+913511765 this number…"): numbers saved before they were checked can't receive a
sign-in code, a WhatsApp or an SMS, and nobody can see which ones.

## What leaders do

CRMs (HubSpot, Salesforce) flag invalid phone formats on the record and offer bulk formatting. Weakness: the list
sits with sales admins; the people who can fix it (the academy) don't see it, and a central list of everyone's numbers
is more personal data than HQ needs.

## What we built

- **Admin → People → Phone numbers to fix** (`learners.manage`): learners, open applications and workplace mentors
  whose number can't be reached.
  - *Written another way* (0821234567): shown with what it becomes; **Fix formats** fixes them all at once.
  - *Can't be reached* (+913511765): corrected one by one, checked like every number in the app.
  - Every change is audited (which record and who, not the numbers).
- **HQ → Phone number check** (`providers.view`): counts per academy only (POPIA), no names or numbers.
- Tests: PhoneCheckTest (another academy's numbers not listed, fix formats, correct, refuse a bad number, audit, HQ
  counts only, permissions), phoneCheck.test.tsx.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Unreachable numbers are invisible | A list per academy with one-click format fixes | This sprint |
| HQ can't see the size of the problem | Counts per academy, nothing personal | This sprint |
| Staff accounts' numbers (shared across academies) | Checked by the person on their own profile | Proposed later |
| Numbers that are valid but not in service | A delivery report from SMS/WhatsApp marks them | Proposed later |

# OB-5c-1: signing in (phone checks, learner email and password, password links, acceptance email)

Requested by Srini on 20 Dec 2026:
- A learner could not sign in: their number was saved as "+913511765", an Indian number with 4 digits missing.
- "Forgot password" sent nothing.
- "Allow students to set a password and sign in with email."
- "Can we ask the learner for an email when they join?"
- The acceptance email said "Dear Student / MCS is pleased…".

## What market leaders do
- **Moodle, TalentLMS and Docebo:** email and password, with optional SSO. Phone-only sign-in is rare.
- **WhatsApp-first SA platforms (Siyavula, Mindset):** phone and OTP, with an optional password.
- **libphonenumber:** each country's number lengths are checked when the number is entered.

## Their weaknesses
- Email-only LMSs exclude learners without email.
- OTP-only systems strand learners when SMS is slow or the number was typed wrong. A wrong number fails silently.

## What we built
1. **Country-aware phone numbers.** South Africa +27 (9 digits), India +91 (10 digits, starting 6–9), Zimbabwe, Botswana, Lesotho, Eswatini, Mozambique, Namibia, Zambia, Malawi, Kenya, Nigeria, UK and US/Canada. Numbers with the wrong length are refused with a message that shows the country code format. Sign-in tells people outside South Africa to start with their country code.
2. **Joining by phone:** an optional section, "Sign in without waiting for a code", for an email and a password. Both are optional. The checks run before the code is used, so a wrong password does not use up the code.
3. **Sign-in and security page** (`/account`, from the avatar menu), for everyone:
   - add or change email, confirmed with a code sent to that email
   - set a first password (no current password needed)
   - change a password (current password needed), which signs out other devices
   - all changes are audited
4. **Staff "Send a link to choose a password"** on an active learner. It sends a branded email, the link works for 3 days, and it is audited.
5. **Acceptance email:** "Srini, your place on … is confirmed", "Hi Srini, congratulations! Mayura Academy has accepted you…", next steps and an "Open my learning" button. It uses the academy's name, not its registered company name, in the academy's branding.
6. **Language parts:** joining, consent and account text moved to a new small "account" part, which loads with the learner part (the learner part was at 14.4 KB).

## Gaps we fill and best recommendations
| Gap / recommendation | Status |
|---|---|
| Wrong-length numbers saved silently | **This sprint** |
| Learners locked to SMS codes | **This sprint**: optional email and password |
| Stuck learners | **This sprint**: staff password link |
| A country picker beside the phone box | Proposed **5c-2** (the learner shell work) |
| Fixing numbers already saved with the wrong length | Proposed: an HQ report of invalid saved numbers per academy |
| Signing record (time to the second, IP, GPS) on every signature | Next: **5c-S** |

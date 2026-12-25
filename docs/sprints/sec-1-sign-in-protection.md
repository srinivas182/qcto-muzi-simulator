# SEC-1: Sign-in protection (approved by Srini, 25 Dec 2026, with option A for learners)

First of seven security sprints (SEC-1 to SEC-7) agreed with Srini on 24 Dec 2026 to take SimuWork from 7/10 to
9/10. This sprint protects accounts: people are told when their account is used somewhere new, can shut out
everyone else in one tap, and from go-live everyone uses two-step sign-in.

## What is there today

- Sign-in by password (staff) or by a code to the mobile number (learners, and staff who prefer it).
- Optional authenticator-app two-step sign-in with 8 recovery codes, encrypted at rest; 5 tries per 5 minutes.
- "Signed-in devices" list (one token per device, 30 days) with "sign out" per device.
- Passwords of at least 10 characters. Sign-in, codes and resets are rate-limited. Sign-ins are in the audit log.

## Missing

1. No message when the account signs in on a new device.
2. No "This wasn't me" path to lock the account fast.
3. No "sign out everywhere" (only one device at a time).
4. No trusted devices: two-step sign-in asks every time, so people avoid turning it on.
5. No passkeys (Face ID, fingerprint, phone screen lock); authenticator app only.
6. No check against passwords already leaked online.
7. Two-step sign-in is optional for everyone, HQ included. Srini's decision (24 Dec): required for everyone
   once we go live; optional while testing.

## What the market leaders do

| Product | What they do well | Weakness for our users |
|---|---|---|
| Google Workspace for Education | New-device email and phone alert with "Check activity"; passkeys; admin-enforced 2-step | Built for staff with smartphones and email; no plan for learners who share phones |
| Microsoft Entra (Office 365 Education) | Number-matching push, risk-based sign-in, "sign out everywhere", trusted devices | Needs the Authenticator app and licences; complex for small providers |
| Moodle (MFA plugin) | TOTP, email and SMS factors, admin can require MFA by role | No new-device alerts by default; SMS codes are interceptable; setup is technical |
| Canvas LMS | Optional or required MFA per account, TOTP or SMS | No passkeys; no learner-friendly recovery; admins only see failures in logs |
| TalentLMS / Docebo | Email-code 2FA, IP restrictions | No device list, no "this wasn't me", no passkeys |

## Gaps we fill and best recommendations

| Gap against the leaders, for our learners and providers | Our recommendation | When |
|---|---|---|
| Learners often have no email | New-device alert by email, or by SMS when there is no email (WhatsApp when the channel is set up) | This sprint |
| Shared and borrowed phones | Trusted device is per device and per person; "sign out everywhere" also clears trusted devices | This sprint |
| People avoid 2-step because it asks every time | Trust this device for 30 days, so the second step is asked once a month per device | This sprint |
| Authenticator apps confuse first-time users | Passkey first ("Use your fingerprint or face"), authenticator app second; plain steps with pictures | This sprint (web); mobile app later, see below |
| A stolen account is found too late | "This wasn't me" link in the alert: signs out everywhere, clears trusted devices, asks for a new password, emails HQ | This sprint |
| Leaked passwords reused from other sites | Check new passwords against Have I Been Pwned (only the first 5 characters of a hash leave the server) | This sprint |
| Turning 2-step on for everyone at once breaks sign-in on launch day | One go-live switch with a grace period, daily reminders and a count of who has set it up | This sprint |
| Admins can't see who is protected | HQ and the TP see how many people have 2-step set up (counts, then names only for their own academy) | This sprint |
| Risk-based sign-in (unusual country, impossible travel) | Proposed for SEC-4 (detect and block) | Later |

## What we build

### 1. New-device alert and "This wasn't me" (SEC-1a)

- A sign-in on a device the account has not used in the last 90 days sends one alert: device name, time,
  IP address and two links:
  "Yes, it was me" (nothing happens) and **"This wasn't me, secure my account"**.
- Sent by email; when the person has no email, by SMS (WhatsApp when set up). Never more than one alert per device.
- "This wasn't me" (a signed link, valid 24 hours, works once): signs out every device, removes trusted devices,
  turns off password sign-in until a new password is set (phone-code sign-in still works for the real owner),
  records it in the audit log and emails HQ security.
- The first sign-in after an account is created sends no alert.

### 2. Sign out everywhere (SEC-1a)

- "Sign out everywhere else" on the Signed-in devices page (web and mobile): ends every other device and removes
  trusted devices. Changing the password or turning 2-step off does the same automatically.

### 3. Trusted devices (SEC-1b)

- After the second step, "Trust this device for 30 days" (ticked by default on the mobile app, unticked on a
  shared computer). The trust is a random value stored only as a hash, tied to that person and that device, shown
  in the device list, and removable.
- HQ staff can trust a device for 7 days at most.

### 4. Passkeys (SEC-1c)

- Web: "Add a passkey" (Face ID, fingerprint, Windows Hello or the phone's screen lock) using the WebAuthn
  standard. A passkey counts as both steps: no password and no code needed.
- Mobile app: authenticator app and phone code in this sprint. Native passkeys need an extra native module and the
  mobile bundle is already at 3.57 MB of its 3.6 MB limit, so they come in a later mobile sprint.
- Text-message codes are never offered as a second step for staff (they can be intercepted).

### 5. Leaked-password check (SEC-1a)

- New and changed passwords are checked against Have I Been Pwned using k-anonymity. A leaked one is refused:
  "This password has appeared in a data leak. Choose another one." If the service can't be reached, the password is
  accepted (a sign-up must never fail because the service is down).

### 6. Two-step sign-in required at go-live (SEC-1d)

- HQ setting **"Require two-step sign-in for everyone"**, off while testing. Turning it on starts the grace period.
- Grace period 7 days for everyone, with a daily reminder; **none for HQ staff and anyone with finance or billing
  permission**: they set it up at their next sign-in. After the grace period, sign-in stops at "Set up two-step
  sign-in" until it is done.
- What counts as the second step:
  - **Staff (HQ, TP, centre managers, facilitators, assessors, moderators, company contacts):** a passkey, or
    password plus an authenticator app.
  - **Learners:** decision needed, see "Decision for Srini" below.
- Lost phone: recovery codes; a TP admin (or HQ for TP admins) can reset someone's two-step sign-in; every reset is
  audited and emails the person.
- The go-live checklist and the readiness check include this switch, so it cannot be forgotten.
- Counts on the HQ security page and the TP's team page: how many have set it up, how many are in grace.

## Decision for Srini

**How should learners do the second step?** Most learners sign in with a code sent to their mobile number, on
budget phones, often shared, and many have no email or authenticator app.

| Option | Security | Ease for learners |
|---|---|---|
| **A (recommended):** learners sign in with the phone code on a **trusted device**; a new device needs the phone code **plus** a second check (their date of birth on file, or a one-time code from the facilitator in class) | Good: a stolen SIM alone is not enough on a new device | Easy: once per device, no app to install |
| B: learners must use an authenticator app or passkey like staff | Best | Hard: many will not manage, more drop-outs |
| C: phone code alone counts for learners | Weakest (SIM swap) | Easiest |

My recommendation is A: strong enough for learner accounts, which hold less sensitive data than staff accounts,
without adding drop-outs.

## Sub-sprints (one PR each, merged only when CI is fully green)

| Sub-sprint | Scope |
|---|---|
| SEC-1a | New-device alert, "This wasn't me", sign out everywhere, leaked-password check |
| SEC-1b | Trusted devices |
| SEC-1c | Passkeys on the web |
| SEC-1d | Go-live switch, grace period, required second step, resets and counts |

## Tests

- New-device alert sent once per new device, by email or SMS; none on a known device or the first sign-in.
- "This wasn't me": every token and trusted device gone, password sign-in blocked until reset, HQ emailed, link works
  once and expires.
- Sign out everywhere keeps only the current device. Password change signs out other devices.
- Trusted device skips the second step for 30 days (7 for HQ), is per person and device, and is removed by sign out
  everywhere.
- Passkey register and sign-in (WebAuthn test vectors); a passkey from another account is refused.
- Leaked password refused; service down means accepted and logged.
- With the switch on: HQ and finance blocked until set up; others blocked after 7 days; reminders sent; resets audited.
- Tenant isolation: one academy's admin cannot see or reset another academy's people (RLS tests).
- Locked footer still on every page touched.

## POPIA

- The alert and the device list keep the device name and its last IP address; no location history is built.
- Trusted-device values and passkey keys are stored as hashes or public keys only.
- Only the first 5 characters of a password's SHA-1 hash leave the server for the leak check.

## Budgets

- No new web dependency over 10 KB gzip in the first load (the WebAuthn browser helper loads only on the security
  page). Mobile bundle unchanged in this sprint.

## SEC-1a report (25 Dec 2026)

Built: new-device alert (email, or SMS without an email), "This wasn't me, secure my account" page and link (signs
out everywhere, locks password sign-in until a new password, emails `SECURITY_ALERT_EMAIL`), "Sign out everywhere
else" and a signed-in devices list on My account, the leaked-password check on every password form, and each
browser's and phone's own random device id so a browser update is not taken for a new device.

Found and fixed on the way: **the reset-password page was missing**, so password reset links, HQ welcome links and
learner set-up links ended on "page not found". `/reset-password` now exists (web, HQ and academies).

To switch on in production: set `SECURITY_ALERT_EMAIL` in `.env` (HQ's security inbox). Leaked-password checks are on
by default (`BREACHED_PASSWORD_CHECK`).

## SEC-1b report (25 Dec 2026)

Built: "Trust this device for 30 days" on the web two-step screen (off by default, for shared computers), on by default
in the mobile app (a personal phone). The trust value is random, kept on the device, stored on the server only as a
hash, tied to one person and one device, and ends after 30 days (7 days for HQ staff). Sign out everywhere else, a new
password, a password reset, "This wasn't me" and turning two-step off all end every trust.

Moved to SEC-1d: the learners' extra check on a new phone (option A). It only applies once two-step sign-in is
required, so it ships with the go-live switch.

## SEC-1c report (25 Dec 2026)

Built: passkeys on the web with the WebAuthn standard (server library `lbuchs/webauthn`, MIT; no browser library, so
the first load is unchanged). "Add a passkey" on My account; "Sign in with a passkey" on the sign-in page (academies
and HQ). A passkey counts as both steps; it is made for one address (academy subdomain, own domain or HQ) and only
works there. The sign-in options name no account, so nobody can find out whether an email has an account. Challenges
last 5 minutes and work once; the signature counter is checked. "This wasn't me" removes every passkey, because
someone in the account could have added their own.

Tests use a software passkey (real P-256 keys and signatures): add, sign in, reuse of a challenge, a wrong signature,
another academy's address, removal, and "This wasn't me".

Found on the way: `composer audit` reports a medium advisory in `league/commonmark` (not from this sprint). SEC-2 adds
`composer audit` to CI, so it is updated there.

## SEC-1d report (25 Dec 2026)

Built:

- **Go-live switch** in HQ → Settings → Two-step sign-in: "Require two-step sign-in for everyone". HQ can only turn it
  on after setting up their own (so HQ cannot lock itself out). The first date is kept if it is turned off and on.
  Counts only: staff, set up, not yet, for everyone and for the HQ team.
- **Grace days:** academy staff get 7 days with a banner showing the date and a reminder email each morning (08:05 SAST,
  `two-step:remind`). HQ staff and anyone who can see billing or stipends get no grace days.
- **After the deadline:** every staff screen shows "Set up two-step sign-in to continue" with one button to My account.
  The API refuses everything else with `two_step_required` (403); sign-in, the session, My account and the two-step
  set-up stay open. Support viewing is not affected.
- **Learners (option A):** not asked for an app. On a phone or browser we have not seen before, they confirm their date
  of birth, or a 6-digit code from their facilitator (Learners → the learner → "Code for a new phone"; works once, for
  30 minutes). Five wrong tries end the attempt. Web and app.
- **Resets:** Team (academy) and HQ team pages show who still has to set it up and a "Reset two-step" button per person
  for a lost phone. It clears the app, passkeys and trusted devices, signs them out everywhere, is logged
  (`auth.two_step_reset`) and emails them. Nobody can reset their own.

Tests: API `TwoStepRequiredTest` (switch, grace, no grace for HQ and money staff, blocked routes vs open routes,
learner birth date and facilitator code, tries limit, reset and its log); web `sec1d.test.tsx` (new-phone step,
gate, banner, HQ switch and counts, Team reset).

Found on the way: the welcome tour no longer opens over the gate, and the gate and banner wait for the staff text, so no raw keys flash. The new-phone words use a
new `nph` prefix so they reach both the web account part and the app (the `acct` words are left out of the app).

### Gaps we fill and best recommendations

| Gap against the leaders | What we do | When |
| --- | --- | --- |
| Many LMSs switch MFA on without showing admins who is still left to set it up | Counts and a named waiting list on the Team page; dated banner; daily reminder | This sprint |
| Most LMSs ask learners for an authenticator app, which shared or budget phones cannot keep | Option A: date of birth or a facilitator code on a new phone only | This sprint |
| Lost-phone recovery usually needs a support ticket | Academy admin resets it from Team, logged and emailed | This sprint |
| Turning MFA on can lock out the admin | HQ must set up their own before the switch turns on | This sprint |
| SMS one-time codes as a second step for staff on low-cost phones | Proposed for later (cost per SMS; passkeys cover most phones) | Later |
| Passkeys in the mobile app | Proposed for later (needs app-site association files) | Later |

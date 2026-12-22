# OPS-1: turn test sign-in codes off from HQ (22 Dec 2026)

Pending since 5c: "remove OTP_TEST_CODE before real learners". The live server has a test code so Muzi's team can
test: every one-time code is the same and none is sent. Removing it needs server access; HQ should be able to do it.

## What leaders do

Auth0, Okta and Firebase keep test phone numbers per number in the console, so test mode never applies to real users.
Weakness: set up per number, and easy to forget on a test project that becomes live.

## What we built

- **HQ → Settings → Sign-in codes:** shows whether test codes are on, and a switch to turn them off (and back on for
  a test day), with a reminder to check SMS, WhatsApp and email are set up first. Audited.
- Off means every code is random and sent, whatever the server's OTP_TEST_CODE says; the screens stop showing the
  test code. `php artisan ops:check` says where to turn it off.
- Tests: TestCodesTest (off, real code sent, test code refused, back on), testCodes.test.tsx.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Test mode needs server access to remove | HQ switch, audited | This sprint |
| Test mode left on by mistake | A banner for HQ while test codes are on | Proposed later |
| Testing after go-live | Named test numbers only (like Auth0), never everyone | Proposed later |

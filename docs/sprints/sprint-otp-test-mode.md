# OTP test mode and the invitation page

Asked for by Srini (19 Dec 2026): "test code for all can be OTP_TEST_CODE=123456, if enabled test mode, wherever OTP
ask, u can show this code for people to enter."

## What we built
- **Test mode (test servers only).** Setting `OTP_TEST_CODE=123456` in the server's `.env.production`, then running
  `./deploy.sh`, turns it on. In test mode:
  - every one-time code (sign-in, invitations, interviews, signing, mentor links, in-person signing) is that number;
  - no SMS or WhatsApp is sent, and nothing is metered or billed;
  - a value without exactly 6 digits is ignored.
- **The code is shown wherever one is asked for:**
  - web sign-in by phone;
  - the invitation page;
  - the interview and signing pages;
  - the mentor page;
  - in-person signing on a project's contracts;
  - the phone app's sign-in.

  Each of these has a "Use it" button that fills the code in.
- **Warnings so it isn't left on.** Staff and HQ see a banner on every page. `ops:check` prints a note.
- **The invitation page `/join/<token>`, which was missing.** The link in invitation emails and texts had no page, so
  invited staff, learners and company contacts landed on "not found". The new page works like this:
  - invited by phone: a code to that phone;
  - invited by email: choose a password (at least 10 characters);
  - either way: agree to the terms and the POPIA notice, then land signed in;
  - an expired or used invitation says so.

## Files
- API: `config/identity.php` (`otp.test_code`), `OtpService::testCode()`, `/tenant` (`otp_test_code`), the session
  (`otp_test_mode`), `OpsCheck`, the env examples.
- Web:
  - `components/auth/TestCodeHint.tsx`;
  - `pages/auth/Join.tsx` with the route `join/:token`;
  - the hint on SignIn, Interview, Sign, MentorDays and ProjectContracts;
  - the banner in `AppShell`;
  - `auth.*` keys in 4 languages.
- Mobile: the hint on `sign-in.tsx`.
- Tests: `OtpTestModeTest` (2), web `join.test.tsx` (4).

## Checks
API 497 tests; web 477; mobile 71, bundle 3.58 MB; first load 159.9 KB.

## Gaps we fill and best recommendations
| Gap | What we do | When |
|---|---|---|
| Testing needs a paid SMS gateway | Fixed test code shown on screen | This sprint |
| Invitation links led nowhere | Invitation page | This sprint |
| Test mode left on by mistake | Banner and ops note | This sprint |
| Test mode limited to listed phone numbers | Optional allow-list | Proposed later |

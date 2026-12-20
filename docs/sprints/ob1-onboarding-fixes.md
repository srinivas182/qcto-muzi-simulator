# OB-1: onboarding fixes from Srini's test (pages 1–11 of the user journey, 20 Dec 2026)

## What leaders do, and their weaknesses
SaaS sign-ups (Teachable, Thinkific, TalentLMS, Moodle Workplace) verify the email by code or link, set a password at
once, collect billing details for tax invoices, and only sell what is ready. Their weakness for South African
training providers: no CIPC/VAT/SETA formats, no SA tax-invoice address, and "coming soon" content sold on trial.

## What was fixed
| # | Srini's observation | Fix |
|---|---|---|
| 1 | /start looked like a plan box, no logo | Branded header (platform mark and name, Sign in), three reasons to start, clearer steps |
| 2 | Book a demo: Cloudflare "Email Protection" error | A form on the landing page (#demo) posting to `/demo`; stored as a demo request, emailed to the platform contact, listed on HQ → Sign-ups; email links wrapped in `email_off` |
| 3 | Validate email/phone; registration and accreditation numbers | Codes to email and mobile before the account is made (test mode 123456, shown as a hint); SA mobile check; CIPC `YYYY/NNNNNN/NN`; accreditation characters; on by default, HQ switch in Price list; grey example placeholders |
| 4 | Minimum seats only checked on the next screen | Checked as you type, Next disabled, message under the field |
| 4b | Programmes not ready show "coming soon" | Sign-up offers only live programmes (every topic ready, or HQ's pilot switch) |
| 4c | Trial allowed more than its programmes | Trial or pay is chosen on the seats step; after N programmes the rest are locked "Available after the trial" |
| 5 | Collect the admin password | Password and confirmation at sign-up; the account exists at once (email proven by code), sign-in by email + password |
| 6 | VAT number | Optional, 10 digits starting with 4, printed on invoices |
| 7 | Billing address | Required (SARS full tax invoice above R5,000 needs the buyer's address); printed on invoices |

## Gaps we fill and best recommendations
| Recommendation | When |
|---|---|
| SA formats and SARS invoice details at sign-up | this sprint |
| Demo requests tracked in HQ with a status | this sprint |
| CIPC and SAQA lookups when a paid API is chosen | proposed for later |
| Book the demo straight into a calendar slot | proposed for later |

## Report
- API: `POST /signup/codes`; sign-up requires phone + codes + password, takes VAT and billing address; `billing_settings.signup_validate_numbers` (default on);
  `signups.admin_password` (hash, cleared once the account exists); `Readiness::liveCodes()`; `demo_requests`, `POST /demo` (platform domain only, honeypot and timing),
  `GET|PATCH /platform/demo-requests`.
- Web: StartAcademy rebuilt steps 1 and 3; Price list switch; HQ Sign-ups "Demo requests".
- Tests: SignupTest, TrialRenewalTest (OB-1 case), ProviderSiteTest (demo form), onboarding.test, trialRenewal.test.

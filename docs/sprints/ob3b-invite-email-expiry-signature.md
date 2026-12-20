# OB-3b: Invitation email status, accreditation expiry, signature preview (20 Dec 2026)

Srini's retest notes:
1. The academy could save an accreditation expiry date that had already passed.
2. After drawing a signature and saving, the preview showed only after reloading the page.
3. Brevo is enabled, but the staff invitation email from the academy did not arrive.

## What changed
- **Expiry date:** a date before today is refused (academy and HQ), with the reason: "The expiry date has passed.
  Enter the date on your current accreditation letter (renew with the QCTO first if it has expired)". Dates more
  than ten years ahead are refused as typing mistakes.
- **Signature and logo:** the preview refreshes as soon as a new image is saved.
- **Invitation emails:** every invitation (staff, TP admin, learner, partner company) records whether its email was
  handed to the email service, with the service's message id (to find it in Brevo → Transactional → Logs), or why it
  could not be sent (the service's own words; anything that looks like a key is removed). The academy's Staff page
  shows "Invitation email handed to the email service …" or "Invitation email not sent: …", and **Send again** makes
  a fresh link (the old one stops working). A failed email no longer risks breaking the invitation itself.
- **Platform name in emails and texts:** "Julo Code Simulators" instead of the old working name "SimuWork". `deploy.sh`
  updates `APP_NAME` and `MAIL_FROM_NAME` once on servers that still have the old name.

## Why an email can be "sent" but not arrive (Brevo)
- The sender address (HQ → Settings → Email, "From") must be a verified sender or on an authenticated domain in
  Brevo; otherwise Brevo refuses it (now shown on the Staff page) or delivers to spam.
- A new Brevo account's transactional sending can be on hold until Brevo activates it; the API accepts the email but
  Brevo does not deliver it. Brevo → Transactional → Logs shows each email's status.
- Gmail may put the first emails from a new domain in Spam or Promotions.

## What market leaders do
TalentLMS, Docebo and Moodle Workplace show "invited" and allow resending; Docebo and TalentLMS have an email log
for admins.

## Their weaknesses
They show "invited" even when the email bounced; the admin finds out when the person complains.

## Gaps we fill and best recommendations
| Gap | Recommendation | When |
| --- | --- | --- |
| "Invited" shown when the email never left | Email status and reason per invitation, and Send again | This sprint |
| Expired accreditation saved as current | Refuse past dates with a clear reason | This sprint |
| Signature preview needed a reload | Refresh at once | This sprint |
| No view of delivered/bounced/opened | Brevo webhook into an HQ email log (delivered, bounced, spam) | Proposed |
| Invitations only by email | Copy the invitation link to share on WhatsApp | Proposed |

## Checks
Pint, PHPStan, full API suite, web lint, types, tests, build and size budget.

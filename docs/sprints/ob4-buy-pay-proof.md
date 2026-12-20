# OB-4: Buy seats, pay in the same panel, upload the proof (20 Dec 2026)

Srini: "Buy seats shows programmes that are not live. After adding licences it says an invoice is created; I then have
to go to Billing, click Pay, choose EFT, and after paying there is no way to upload the receipt. How can this be
simple?" Decisions (AskUserQuestion): seats start at once on upload; live programmes only; pay in the same panel;
upload proof of payment.

## What changed
- **Live programmes only** in Buy seats (`/shop` lists only programmes that are live or in pilot go-live; Plan &
  seats already used the live sign-up offer).
- **Pay at once:** after buying (shop, top-up, Plan & seats, renewal) the invoice opens straight away with card /
  instant EFT (if a gateway is on), the bank details and reference, and **Upload proof of payment**.
- **Proof of payment:** PDF or photo up to 8 MB, the date paid and the reference; stored encrypted in
  `payment_proofs` (the invoice itself stays a frozen legal document; every upload is kept). The seats start at once.
  The invoice shows "Proof sent"; the academy sees "Your seats are active; HQ will confirm the payment".
- **HQ:** Billing overview shows "N proofs of payment to check" → the invoice list filtered to them; on the invoice:
  View proof, **Confirm payment** (records the EFT for what is owed, with the academy's date and reference) or **Not
  received** with a reason. A rejected proof emails the academy the reason; until settled the academy cannot buy or
  enrol new learners (as with a 30-day overdue invoice); learners already enrolled keep learning.

## Also fixed (email)
- Emails sent from an academy's pages could miss HQ's saved Brevo settings when the mail manager was built early in
  the request, so they went to the server's default (log) mailer while showing "sent". HQ's settings are now applied
  just before every email notification and after boot. Regression test added.
- HQ → Integrations → Email: "Send the test to" a real inbox, and Brevo's message id is shown.
- Staff page: the message id next to "Invitation email sent", and **Copy link** after an invite or Send again.

## What market leaders do
Xero / Sage invoices: "Pay now" with card or EFT, and the customer can attach remittance; SaaS LMS vendors
(TalentLMS, Docebo) take cards only.

## Their weaknesses
Card-only excludes many SA academies that pay by EFT; remittance attachments are not tied to access, so seats wait for
finance to reconcile.

## Gaps we fill and best recommendations
| Gap | Recommendation | When |
| --- | --- | --- |
| Non-live programmes on sale | Live programmes only | This sprint |
| Pay in a second place | Invoice opens to pay right after buying | This sprint |
| No way to send EFT proof | Upload proof; seats start at once; HQ confirms | This sprint |
| HQ reconciles by hand | Match bank statement lines to proofs automatically (CSV import) | Proposed |
| Instant EFT without a gateway | Ozow / PayFast instant EFT gateway in HQ Integrations | Proposed |

## Checks
Pint, PHPStan, full API suite, web lint, types, tests, build and size budgets, mobile types.

# CP-3 report: onboarding and one checkout

Part of the commercial plan in `sprint-cp.md`. A new academy now goes from a link (or a public sign-up) to centres,
seats and bundles that open automatically when one invoice is paid.

## What was built

**"Set up your academy" (`/start/<token>` from HQ's link, `/start` for public sign-up)**
1. Your academy: name, web address (filled in from the name and checked), registration and accreditation numbers,
   and the admin's name, email and phone. On an HQ link the email is fixed.
2. Centres: add or remove centres (name, town), with "N × R… a year" shown as you go.
3. Programmes and seats per centre: one seats box per programme per centre, with the starting price and the
   fewest seats.
4. What you get and what you pay: what every centre gets, the optional bundles, and the full price from the
   server (every line, VAT, total and the renewal date). Terms and POPIA consent are required.
5. Done:
   - **HQ link:** "Your academy is ready". The academy is created at once, the admin gets the invitation email,
     and the one invoice is waiting.
   - **Public sign-up:** "HQ is checking your details".

**Paying and opening**
- One plan order and one invoice cover the whole cart.
- The admin signs in from the invitation and pays on the Billing page by card or instant EFT (Paystack), or by EFT
  that HQ records. Full payment opens everything:
  - the centres, each with its plan running to the renewal date;
  - one seat pool per centre and programme, ending the day before renewal, locked at the band's yearly price;
  - the bundle credits;
  - the academy's renewal date, and its status moves from trial to active.
- "On account" academies open at once with 30 days to pay.
- Crediting the invoice closes what opened (seats already in use stay counted).
- Opening is safe to run twice.

**HQ → Business → Sign-ups (`/hq/signups`)**
- Tabs: Waiting for HQ, Link sent, Created, Turned down.
- "Send a set-up link": email, optional name and academy, optional on account. The link is emailed and can also be
  copied. It lasts 30 days and works once.
- A waiting sign-up shows the admin, address, registration, centres and the priced cart. HQ can approve and create
  it (optionally on account), or turn it down with a reason, which is emailed.

**Safety and data**
- Public endpoints are rate-limited.
- Link tokens are stored only as a hash.
- A public sign-up is refused when sign-up is off, the email already has one waiting, or the web address is taken.
- `signups` is platform-level: it records the academy it created as `created_tenant_id`, so the tenant-isolation
  rule (every `tenant_id` table has forced RLS) still holds.
- `plan_orders` has RLS.
- Invoices never change: `plan_order_id` has no ON DELETE action.

## Checks
- API 511 passed (4 new in `SignupTest`), PHPStan and Pint clean.
- Web 483 passed (3 new in `onboarding.test.tsx`), first load 160.1 KB.
- Mobile 71 passed, bundle 3.58 MB (new strings stripped).

## What leaders do, and their weaknesses
- **Moodle Workplace and Totara:** onboarding runs through a partner sales cycle, and the site exists only after a
  contract.
- **TalentLMS and Docebo:** self-serve trials, but a branch (centre) is added afterwards in admin, and seats and
  billing sit on a separate subscription page.
- **SA SDP and LMS vendors:** quotes, then manual set-up by the vendor, often taking days, with EFT matched by hand.

## Gaps we fill and best recommendations
| Gap or recommendation | Status |
|---|---|
| Academy, centres, seats per centre and price in one flow, before paying | In this sprint |
| HQ link for guided sales, public sign-up with approval for inbound | In this sprint |
| One invoice, and payment opens everything automatically | In this sprint |
| On account for trusted academies (open now, pay in 30 days) | In this sprint |
| Proof-of-payment upload for EFT, so HQ matches faster | Proposed for later |
| Pay straight from the done screen, before the admin signs in | Proposed for later (needs a signed pay link) |
| Save and resume a half-filled sign-up | Proposed for later |
| Setup checklist opened on first sign-in after payment | Proposed with CP-4 |

## Next
CP-4: the academy's **Plan & seats** page: add a centre, add a programme, add or move seats, and renew, all using
the same checkout. It also adds centre management (there is no centres page today).

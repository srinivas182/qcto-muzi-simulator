# CP-5 report: free trial, self sign-up and renewal

Last part of the commercial plan in `sprint-cp.md`, with Srini's decisions of 19 Dec 2026:
- public sign-ups skip HQ approval;
- a free trial by default: 30 days, the centre plan and a couple of programmes;
- EFT bank transfer is the default way to pay;
- renewal happens from the academy's back office.

## What was built

**Website → sign-up**
- julocodesimulators.com shows **"Start a free 30-day trial"** (or "Set up your academy" when the trial is off)
  whenever HQ allows academies to sign up from the website. It opens `/start`.
- Public sign-ups now **create the academy at once**. HQ can still ask to approve each one (Price list →
  "HQ approves each sign-up first", off by default). HQ's Sign-ups page opens on "Created".

**Free trial (default)**
- The last wizard step asks "How do you want to start?":
  - **Free 30-day trial** (selected by default): everything opens now with nothing to pay, up to 2 programmes,
    and the price after the trial is shown.
  - **Pay now**: one invoice for the year. Pay by EFT bank transfer (bank details on the invoice) or by card; it
    opens when paid.
- A trial creates the centres and seat pools ending with the trial, no invoice and no bundles. The academy stays
  "trial".
- HQ sets this in the Price list: trial days (0 turns the trial off) and programmes in the trial.

**Renewal: "Start my paid plan" or "Renew" on Plan & seats**
- During a trial, Plan & seats shows "Free trial until …" and one action, **Start my paid plan**. Adding centres
  or seats opens after that.
- **Renew** prices every centre and its seats for 12 months. The 12 months start at the renewal date, or today
  after a trial or a lapse. Seats can be changed per centre and programme, but never below the seats in use.
  The result is one renewal invoice.
- Paying (EFT recorded by HQ, or card) **extends the same seat pools and centre plans** to the new date, so
  learners keep their seats. The academy becomes active, with one new renewal date. Seats that lapsed in the last
  90 days come back when renewed.
- Only one renewal invoice can wait at a time.
- The existing reminders before seats end (and the expiry of unpaid seats) now point to Plan & seats.

## Checks
- API 518 passed (3 new in `TrialRenewalTest`; the approval path is still tested in `SignupTest`). PHPStan and
  Pint clean.
- Web 486 passed (2 new in `trialRenewal.test.tsx`; one existing test made timing-safe). First load 160.1 KB.
- Mobile 71 passed, bundle 3.58 MB.

## What leaders do, and their weaknesses
- **TalentLMS and Docebo:** free trials exist, but the trial portal is separate from the paid set-up, and converting
  means re-picking plans.
- **SA vendors:** usually no self-serve trial. Renewals are emailed quotes that HQ re-keys.

## Gaps we fill and best recommendations
| Gap or recommendation | Status |
|---|---|
| Self sign-up from the website, academy created at once | In this sprint |
| 30-day free trial with real centres and programmes, no card needed | In this sprint |
| Trial converts to paid with one invoice, keeping learners' seats | In this sprint |
| One-click renewal of everything, seats adjustable, EFT default | In this sprint |
| Cap trial seats per programme (stops oversized "trials") | Proposed: HQ setting |
| Email the academy 7 and 1 days before the trial ends | Proposed for later |
| Proof-of-payment upload for EFT | Proposed for later |
| Retire the old per-package shop and the monthly apply-to-exit invoice | Proposed after Srini's end-to-end test |

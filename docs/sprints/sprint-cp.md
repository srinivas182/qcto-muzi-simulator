# Sprint CP: centre plans, programme add-ons and one-step onboarding

Status: **spec for approval**. Srini (19 Dec 2026) agreed to all the recommendations:
- one main package per training centre, with programmes as add-ons;
- the centre fee paid yearly, with an optional monthly plan;
- no monthly per-learner fee;
- one renewal date, with purchases in between pro-rated;
- unused seats can move between centres;
- onboarding started by HQ or by a public sign-up, with HQ approving sign-ups before payment.

## Why
Today a provider meets three separate ideas:
- seats bought for the whole academy;
- an apply-to-exit switch that only HQ can turn on;
- a second, metered monthly invoice.

A training provider can't see what it gets or what it will pay before it starts. Srini: "TP chooses how many centres,
then for each centre programmes and seats, pays once and gets access; adding a centre, a programme or seats later
must be seamless and automatic."

## The model
| What | What it gives | Price (HQ sets every price) |
|---|---|---|
| **Centre plan** (main package, one per training centre) | The full apply-to-exit workflow for that centre: website and applications, interviews, contracts and e-signing, attendance, workplace logbook and mentors, assessment and moderation, SETA projects, reports and claim packs, exit. Also the back office, staff, reports and Ask | Fixed fee per centre per year; optional monthly plan at a higher monthly price |
| **Programme add-on** (per centre) | One programme in that centre: courses, simulators, quizzes, mid and final assessments | Per seat for the term, with HQ's bands counted across all the provider's centres |
| **Extra seats** | More learners in a programme the centre already has | Same seat price, pro-rated |
| **Messaging and ID-check bundles** (optional) | SMS, WhatsApp and Home Affairs checks for the year, with a cap | Bundle prices; reminders fall back to email when a bundle is used up; codes always go |

**One renewal date per provider.** It is the first purchase date plus 12 months. Anything bought later is pro-rated by
whole months to that date. One renewal invoice is made 30 days before it, with reminders at 30, 14 and 7 days. The
30-day grace rule stays: after it the provider can't buy or enrol, but enrolled learners keep access.

## What market leaders do
- **TalentLMS, Docebo and LearnUpon** price per active user or per user tier for the whole account. Self-service checkout
  covers the account only, with nothing per site or branch.
- **Moodle Workplace partners and Totara** sell through quotes and annual contracts, with multi-tenancy for branches.
  Changes go through a salesperson.
- **South African SDP and MIS systems** (SETA learner-management tools) are licensed per provider by quote, usually
  with set-up fees. Programme content is bought separately from content vendors.

**Their weaknesses for our providers:**
- no price per centre, so multi-centre providers overpay or share one pool loosely;
- quotes and emails instead of instant checkout;
- several renewal dates;
- seats stuck where they were bought;
- content and compliance workflow sold by different companies.

## Gaps we fill and best recommendations
| Gap | What we do | When |
|---|---|---|
| Can't see what you get or pay before starting | Onboarding shows everything included and the full price, VAT and renewal date before payment | CP-3 |
| Multi-centre providers can't buy per centre | Centre plans; seats per centre and programme | CP-1, CP-2 |
| Changes need a salesperson | Add centre, programme or seats yourself: choose, see the price, pay, and it's open | CP-4 |
| Many renewal dates | One renewal date, everything pro-rated | CP-2 |
| Seats stuck in one place | Move unused seats between centres, free | CP-4 |
| Paying before access is confirmed | Card or instant EFT through Paystack opens access automatically; EFT proof opens when HQ marks it paid; on-account providers open at once | CP-3 |
| Surprise monthly meters | No per-learner meter; messaging as yearly bundles with a cap | CP-5 |
| Discount for scale | Seat bands count across all centres | CP-2 |
| Quotes for very large groups | HQ can issue a custom quote that becomes a checkout link | Proposed later |
| Paying in instalments | Monthly plan through card debit orders | Proposed later |

## Screens

### HQ: Price list (replaces the scattered prices)
```
Price list                                                     [Save]
Centre plan       R ______ per centre per year   R ____ per month (monthly plan)
Programme seats   Technical Support  from 1: R2,500 · from 50: R2,100 · from 200: R1,800   [edit]
                  Systems Support    ...                                                    [edit]
Bundles           SMS 1,000: R___   WhatsApp 1,000: R___   Home Affairs 100 checks: R___
Sign-ups          [x] Public sign-up on julocodesimulators.com (HQ approves before payment)
```

### Onboarding ("Get started": a link from HQ, or public sign-up)
1. **Your academy:** name, registration number, accreditation number, admin name, email and phone.
2. **Your centres:** add each centre (name, town). It shows "2 centres × R____ / year".
3. **Programmes and seats per centre:** for each centre, tick programmes and enter seats. The price updates live.
4. **What you get:** a plain list of what is included, then a cost table per centre and in total, with VAT and the
   renewal date. Below it, the optional bundles.
5. **Pay:** card or instant EFT (Paystack), EFT with proof of payment, or on account (only if HQ allows it).
6. **Done:** the academy, centres and seat pools are created, the admin is invited, and the setup checklist opens.

A public sign-up stops after step 4 with "HQ is checking your details". HQ approves it, and the provider gets the
payment link.

### Academy: Plan & seats (replaces "Licences & packages")
```
Plan & seats                          Renews 1 Dec 2027 · R___ next year   [Renew now]
Soweto centre        Centre plan ✓
  Technical Support   30 seats · 22 used · 8 free        [Add seats] [Move seats]
  Systems Support     15 seats · 15 used · 0 free        [Add seats]
  [+ Add a programme]
Durban centre        ...
[+ Add a centre]                                   Bundles: SMS 640 / 1,000 left [Top up]
```
Every button opens the same three steps: **choose → see the price (pro-rated, with VAT) → pay**. Access opens
automatically when payment is confirmed.

### Class page and enrolment
Enrolment uses the seats of the class's centre and programme. When none are free, the message offers **Add seats**,
or **Move seats** from another centre.

## Sub-sprints (one PR each, CI green before merge)
| # | What | Notes |
|---|---|---|
| **CP-1** | Seats belong to a centre: pools get `centre_id`; enrolment uses the class's centre's pool. Existing pools move to each academy's main (first) centre | No change in what anyone sees except "per centre" |
| **CP-2** | Price list and pricing engine: centre plan (yearly and monthly), seat bands across centres, bundles, one renewal date, month pro-rating; the HQ Price list page | Existing packages become the programme seat prices |
| **CP-3** | Onboarding wizard (HQ link and public sign-up with HQ approval), one checkout, payment through Paystack, EFT proof or on account, automatic opening | Uses the existing invoices and gateways |
| **CP-4** | Academy Plan & seats: add a centre, programme or seats; move seats; renew | Replaces Licences & packages |
| **CP-5** | Renewal and clean-up: one renewal invoice with reminders; messaging bundles replace the usage meter; the old monthly apply-to-exit invoice and switch are retired | Muzhi Academy is moved over without losing anything |

## Moving current providers over
Each academy's current seat pools move to its first centre, with the same seats and dates. Each centre with active
classes gets a centre plan that renews on the academy's latest pool end date, free until then. HQ sees the moves in
the audit log.

## Checks
Tenant isolation on every new table (RLS), the locked footer on every page, POPIA (no learner data in pricing or
billing), web first load ≤ 170 KB, each language part ≤ 15 KB, mobile ≤ 3.6 MB.

# CP-4 report: Plan & seats

Part of the commercial plan in `sprint-cp.md`. The academy's "Licences & packages" page is now **Plan & seats**:
the same address (`/admin/licences`), with Plan & seats as the first tab.

## What was built
- **The plan at a glance:**
  - one renewal date for everything, and how many months anything added now is charged for;
  - bundle credits left;
  - unpaid plan invoices, each with a "Pay now" link.
- **Each centre:**
  - name, address and how long its centre plan is paid for;
  - each programme with seats, used and free.
  - Actions: **Add seats**, **Move seats**, **Add a programme**, and rename the centre.
- **Add a centre, add a programme or seats, add messages or ID checks:** every one is choose → see the price
  (pro-rated to the renewal date, with VAT, from the same pricing engine) → **Get invoice**. One plan order and one
  invoice; paying opens it (on account opens at once).
- **Move seats:** unused seats of a programme move to another centre and keep their price and end date. You can't
  move more than are free.
- **Centre management:** rename a centre and set its address (no centres page existed before). New centres come
  from "Add a centre", because each one carries a centre plan.
- Pools from before CP-1 (no centre) count at the academy's first centre.
- Wording now says "Plan & seats" everywhere: menu, enrolment messages, renewal reminders, assistant links, help.

API: `GET /plan`, `POST /plan/orders`, `POST /plan/move`, `PATCH /plan/centres/{id}` (permission `licences.manage`).

## Checks
- API 515 passed (4 new in `PlanSeatsTest`, including that another academy can't see or change a centre).
  PHPStan and Pint clean.
- Web 484 passed (1 new in `planSeats.test.tsx`), first load 160.1 KB.
- Mobile 71 passed, bundle 3.58 MB.

## What leaders do, and their weaknesses
- **TalentLMS and Docebo:** seats live on one subscription page, branches in another admin area, and moving seats
  between branches is a support ticket.
- **Moodle Workplace:** licences per tenant. A new site means a new contract, and there is no pro-rating.

## Gaps we fill and best recommendations
| Gap or recommendation | Status |
|---|---|
| Centres, programmes and seats on one page, with used and free per centre | In this sprint |
| Move unused seats between centres yourself | In this sprint |
| Any purchase pro-rated to one renewal date | In this sprint |
| Renew everything in one click, plus free trial, EFT default and self sign-up | CP-5 (next) |
| Retire the old per-package shop tab once every academy is on plans | CP-5 |
| Seat-use alerts ("Soweto has 2 free seats left") | Proposed for later |

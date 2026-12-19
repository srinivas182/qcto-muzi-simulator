# CP-1 report: seats belong to a training centre

Spec: `sprint-cp.md` (CP-1). Approved by Srini (19 Dec 2026).

## What we built
- **Seat pools carry a centre** (`licence_pools.centre_id`). Each existing pool moves to its provider's first centre.
  A pool with no centre (a provider that had none when it bought) serves every centre.
- **Enrolment uses the class's centre.** A class takes seats only from its own centre's pools, then from pools with no
  centre. The message names the centre: "Soweto has no seats for this programme. Buy seats for this centre…".
- **Buying seats:** when the academy has more than one centre, the shop asks "For training centre"; otherwise it uses
  the first centre. The invoice line names the centre. Each pool on the Licences page shows its centre.
- **The new-class form** knows the free seats per centre (`free_by_centre`).

Adding centres and moving seats between them come with Plan & seats (CP-4), because each new centre is a centre plan.

## Files
- API:
  - migration `2027_01_21_000001_licence_pools_per_centre`;
  - `LicencePool::centre()`;
  - `Enrolments::openPools(…, centreId)`;
  - `LicenceOrders::buy(…, centre)`;
  - `LicenceController` (`centre_id`), `BillingPresenter` (`centre`), `CohortController` (`free_by_centre`).
- Web: `Licences.tsx` (centre picker, centre on each pool), the `LicencePoolItem.centre` type, `lic.forCentre` in
  4 languages.
- Tests: `CohortTest` (a class uses only its centre's seats; seats with no centre serve all), `BillingTest` (bought for
  a centre), web `billing.test.tsx`.

## Gaps we fill and best recommendations
| Gap | What we do | When |
|---|---|---|
| Multi-centre providers share one pool loosely | Seats per centre and programme | This sprint |
| Not clear which centre is short | Messages and invoices name the centre | This sprint |
| Moving unused seats between centres | Move seats, free | CP-4 |
| Adding a centre | Add a centre with its centre plan | CP-4 |

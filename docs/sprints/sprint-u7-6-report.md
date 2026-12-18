# Sprint U7-6 report: apply-to-exit billing and add-ons

Spec: `sprint-u7-6.md`. Approved by Srini with the U7 plan (18 Dec 2026).

## What we built
- **The apply-to-exit package per provider.** HQ switches it on from the provider's page. The LMS package (per learner
  seat) is unchanged.
- **HQ sets the prices** in Billing settings, in rand excluding VAT; a blank price is not charged:
  - per training centre per month;
  - per active learner per month;
  - per Home Affairs check;
  - per SMS;
  - per WhatsApp message.
- **Monthly invoice for the month just ended.** It comes from the daily billing run, once per month, and is safe to
  run twice. Its lines:
  - each training centre that had an active learner in a project class (so a centre's billing starts with its
    first active learner);
  - the active learners;
  - the add-ons used.

  Learners who left before the month began, and ordinary LMS classes, are not counted.
- **Usage meter.** Each paid message is counted against the provider when it is sent: codes for signing, interviews
  and mentor confirmations, and reminders by SMS or WhatsApp. The Home Affairs check is counted the same way once
  HQ connects a provider. Providers not on the package are never metered.
- **Switches and caps (provider, Academy page).** The provider switches SMS and WhatsApp reminders on or off and sets
  a monthly cap per add-on. Codes always go, because signing and interviews depend on them. Reminders stop at the
  cap and fall back to email. The card shows this month's use against each cap and what the month costs so far.

## Files
- API:
  - migration `2027_01_19_000001_apply_exit_billing` (prices on `billing_settings`, the `usage_events` table with RLS);
  - `Models/UsageEvent`, `Billing/UsageMeter`, `Billing/ApplyExitBilling`, `BillingRun` (monthly invoice);
  - `OtpService` and `TextMessages` (metering, and caps on reminders);
  - `BillingSettingsController` (prices), `ProviderSettings::setApplyExit` with its route, `AddonController`
    (switches, caps, use, cost so far).
- Web:
  - `pages/hq/ApplyExitPrices.tsx` (Billing settings);
  - the package switch on `pages/hq/ProviderDetail.tsx`;
  - `components/billing/AddonsCard.tsx` (Academy page);
  - locale prefix `a2e` (flow part, 6.2 KB).
- Tests: `ApplyExitBillingTest`, web `billing.test.tsx` (prices) and `providers.test.tsx` (add-ons card).

## Checks
API full suite (495 tests), PHPStan, Pint; web 473 tests, first load 159.6 KB; mobile 71 tests, bundle 3.58 MB.

## Gaps we fill and best recommendations
| Gap against leaders | What we do | When |
|---|---|---|
| Paying for idle centres | Centre fee starts with its first active learner | This sprint |
| Messaging bundles that run out or go unused | Live meter, cap and switch per channel | This sprint |
| Codes failing when a bundle runs out | Codes never blocked; only reminders stop at the cap | This sprint |
| Prices fixed in code | HQ sets every price | This sprint |
| Annual SETA contracts | Price per project term | Proposed later |
| Negotiated prices for large providers | Price overrides per provider | Proposed later |

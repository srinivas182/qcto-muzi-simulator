# Sprint U7-6: apply-to-exit billing and add-ons

Part of U7 "Apply to exit" (recap: `sprint-u7-recap.md`). Approved by Srini with all 11 U7 PRs (18 Dec 2026):
SMS and WhatsApp go through HQ Integrations; HQ sets every price; Home Affairs is an add-on, off until HQ chooses a
provider and adds its key.

## What we build
- **The apply-to-exit package, switched on per provider by HQ.** The LMS package is unchanged (per learner seat).
- **Monthly invoice for the month just ended** (one per month, from the daily billing run), with these lines:
  - a fixed fee for each training centre that had at least one active learner in a project class that month, so a
    centre's billing starts with its first active learner;
  - a fee per active learner in project classes;
  - the metered add-ons: Home Affairs checks, SMS and WhatsApp messages.

  Only lines HQ has priced appear. Prices come from HQ's billing settings; nothing is hard-coded.
- **Usage meter.** Each paid message or check is counted against the provider at the moment it is sent:
  - codes for signing, interviews and mentor confirmations;
  - reminders and links sent by text.
- **Switches and caps (provider).** The provider switches SMS and WhatsApp reminders on or off and sets a monthly
  cap per add-on. Codes always go out, because signing and interviews depend on them. Reminders stop at the cap and
  fall back to email. The page shows this month's use against the cap.
- **HQ** sets the prices and sees each provider's monthly use (counts only).

## What leaders do
Per-seat LMS pricing, with SMS bundles bought up front or messaging that is not billed at all.
**Their weaknesses:** bundles run out mid-intake or go unused; providers can't see use as it happens; nothing
links cost to the centres that actually run learners.

## Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| Paying for idle centres | Centre fee starts with its first active learner | This sprint |
| Messaging surprises | Live meter, monthly cap, switch per channel | This sprint |
| Codes failing because a bundle ran out | Codes never blocked; only reminders stop at the cap | This sprint |
| Prices fixed in code | HQ sets every price in billing settings | This sprint |
| Annual SETA contracts priced per project term | Price per project term | Proposed later |
| Per-provider negotiated prices | Price overrides per provider | Proposed later |

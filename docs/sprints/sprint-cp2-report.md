# CP-2 report: price list and pricing engine

Part of the commercial plan in `sprint-cp.md` (approved by Srini). CP-2 gives HQ one page for every price and
gives the platform one engine that prices any cart a provider builds. CP-3 (onboarding) and CP-4 (Plan & seats)
will use this engine to take payment and open access.

## What was built

**Price list (HQ → Business → Price list, `/hq/prices`)**
- Centre plan: a price per centre per year, plus an optional monthly price (blank means not sold).
- A collapsible list of what every centre plan includes, the same list providers will see before paying.
- Bundles: SMS, WhatsApp and Home Affairs ID checks, each with a size and a price. A blank price stops sales.
- A switch that lets providers sign up from the website (HQ approves each one; CP-3 uses it).
- Seat prices per programme: shows the bands. "Change price" edits the fewest seats and the bands, then
  "Publish new price" publishes a new package and retires the old one. Published packages stay frozen, so
  every past purchase keeps its price.
- Programmes with no seat price are flagged: "providers cannot buy this programme".

**Pricing engine (`App\Billing\PlanPricing`, `POST /api/v1/plan/quote`)**
- A cart can mix new centres, seats per programme per centre (existing or new), and bundles.
- One renewal date per provider (`tenants.renews_on`). The first purchase runs 12 months. Anything bought later
  runs to the same date and pays only the whole months left; a part month counts as a full month.
- Seat bands are counted across all the provider's centres: seats already held plus seats in the cart.
- Bundles are a quantity, so they are not pro-rated.
- Clear errors: no centre price set yet, a programme not tied to a centre, below the programme's fewest seats,
  a bundle not on sale.
- Returns lines, subtotal, VAT, total, months, renewal date and the "includes" list. Nothing is bought.

**Data**
- `billing_settings`: `centre_year_cents`, `centre_month_cents`, `bundle_prices`, `public_signup`.
- `tenants`: `renews_on`, `plan_billing`. `centres`: `plan_until`.
- The HQ language strings sit in the `hqcode` part (loaded with HQ), so the `hq` part stays under 15 KB.
  Mobile strips them.

## Checks
- API 507 passed (5 new in `PriceListTest`), PHPStan clean, Pint clean.
- Web 481 passed (1 new: `priceList.test.tsx`), types clean, first load 160.0 KB (limit 170).
- Mobile 71 passed, bundle 3.58 MB (limit 3.6).

## What leaders do, and their weaknesses
- **Moodle Workplace and Totara** are sold through partners. Prices are quoted per user on request, with no
  public price list, and adding a site mid-term means a new quote.
- **TalentLMS and Docebo** publish per-user tiers, but they bill monthly or yearly per active user, which makes
  learnership cohorts unpredictable, and charge again for each "branch" or portal.
- **SA SDP tools** (e.g. Skills Development system vendors) quote per module and per learner, with separate
  invoices for SMS and verification.

## Gaps we fill and best recommendations
| Gap or recommendation | Status |
|---|---|
| One public price list HQ controls on one page, instead of quote-only pricing | In this sprint |
| Pro-rate to one renewal date, so a mid-year centre doesn't start a second contract | In this sprint (engine); invoices in CP-3/CP-4 |
| Bands across centres, so a provider growing to 3 centres gets the bigger-provider price | In this sprint |
| Bundles priced up front, not surprise usage bills | In this sprint (prices); metering switch in CP-5 |
| Show "what you get" before anyone pays | In this sprint (list); shown to providers in CP-3 |
| Monthly centre plan option for small providers | Price stored in this sprint; checkout in CP-3 |
| Live price preview in HQ ("a 2-centre, 60-seat provider pays …") | Proposed for later |
| Discount codes for SETA-funded or launch providers | Proposed for later |

## Next
CP-3: the onboarding wizard (HQ link or public sign-up with approval), one checkout using this engine, and
automatic access: academy, centres, seat pools and admin invitation.

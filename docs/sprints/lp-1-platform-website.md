# LP-1: the platform website (julocodesimulators.com)

Srini, 21 Dec 2026: the bare-domain page is "very plain, box design". It should present us as the SaaS leader that
solves the day-to-day problems of training providers and centres, so that the QCTO, SETAs, SAQA and other bodies
see an innovator, and learners see better learning. One page may be about the learning tools; the website as a whole
is about the platform. Approved direction: the v4 previews (home, For Training Providers, For Quality Bodies,
For Learners, Pricing), title-case menu, relevant photos, charts and diagrams (not a phone mock-up in every section),
every page mobile responsive.

## What market leaders do

| Leader | What they do well | Weakness for our market |
|---|---|---|
| Docebo, 360Learning, TalentLMS | Clear audience pages, product tours, pricing calculators, trust centres | Corporate L&D language; nothing about SETAs, QCTO, EISA, tranches or learnerships |
| Canvas, D2L Brightspace | Strong institution stories, accessibility and security pages | Built for universities; no workplace or occupational journey |
| SA learnership platforms and LMS resellers | Mention SETA compliance | Plain brochure sites, "contact us for pricing", no product shown, no proof of how evidence is kept |
| Labster, Transfr | Beautiful simulator showcases | Simulator-only story; no admin, compliance or funding side |

## What we build

**LP-1a: the five pages (this sub-sprint)**
- `/` Home: a dark hero with the academy command centre (sample data, labelled as sample), audience doors (provider,
  quality body, employer, learner), "Live in a day", the five things every provider must get right (Grow, Deliver,
  Prove, Get Paid, Stay Compliant) with a picture or chart each, what changes on day one, one record for everyone,
  a centre manager's Tuesday before and after, host employers, what's new, security and POPIA, questions, and the
  demo form.
- `/training-providers`: the ten-stage provider journey, then each challenge with what it costs, how the platform
  handles it, what changes, and a visual.
- `/quality-bodies`: the quality journey and the problems of monitoring and verification, with how evidence is traced
  and each academy's data is kept apart.
- `/learners`: from application to certificate; no laptop, data, language, nerves on the first day, practice,
  remembering, tracking.
- `/pricing`: per programme, per learner seat; what's included; questions.
- Shared: title-case menu, a phone menu, a "Book a Demo" form on every page (the existing `/demo` form, POPIA consent,
  bot timing), "Start a Free Trial" only when HQ allows sign-up (with HQ's trial length), Sign In, and the locked
  footer. Real programme names and the live count come from the platform; nothing is invented.
- Server-rendered Blade, no JavaScript, self-hosted fonts (Bricolage Grotesque and Instrument Sans, OFL) and the
  free Pexels photos already used for academy websites, plus a picture of our own 3D workbench.

**LP-1b: tools a visitor uses (next)**
- **Site-visit self-check**: ten yes/no questions, a score and the list of what to fix, on the server (a plain form).
- **Your own numbers**: learners, centres and admin hours a week the visitor types in; the estimate shows its formula
  and is labelled an estimate. We never fill in numbers.
- **See my price**: programmes and seats priced from HQ's real price list (the sign-up quote), with VAT.

**LP-1c: guides and the quality bodies summary (after)**
- Three guides (preparing for a QCTO site visit, running a learnership, POPIA for providers) and a two-page PDF summary
  for QCTO, SETA and SAQA officials.

## Rules

- No invented testimonials, academies, results or percentages. Sample figures are marked "Sample data"; the
  testimonial space stays empty until an academy agrees to be quoted.
- Public pages: no `<script src`, each page under 60 KB of HTML, fonts and photos cached for a year.
- 360 px and 390 px with no sideways scrolling; visible keyboard focus; reduced motion respected.

## Gaps we fill and best recommendations

| Gap against the leaders | Recommendation | When |
|---|---|---|
| Leaders talk L&D; SA providers need SETA, QCTO, EISA and tranche language | Pages written around the provider's real week and the quality body's real checks | LP-1a |
| Brochure sites show no product | The command centre, application inbox, tranche table and register shown with sample data | LP-1a |
| "Contact us for pricing" | Pricing explained per programme and seat; exact price from HQ's list | LP-1a (explained), LP-1b (calculator) |
| Quality bodies are never addressed | A page and a PDF summary for the QCTO, SETAs and SAQA | LP-1a (page), LP-1c (PDF) |
| Visitors leave without a next step | Demo form on every page; trial button when sign-up is open | LP-1a |
| No self-service value before a sale | Site-visit self-check and own-numbers estimate | LP-1b |
| Questions go unanswered after hours | "Ask Julo", answering only from the website's own words | LP-2 |
| Proof from real academies | Space for a quote and result, shown only with the academy's permission | Later, when an academy agrees |

## LP-1a report (22 Dec 2026)

- Five pages live on the bare domain: `/`, `/training-providers`, `/quality-bodies`, `/learners`, `/pricing`, built
  from the approved v4 previews as Blade views (`resources/views/platform/`), with a shared layout, title-case menu,
  a phone menu that works without JavaScript, the demo form on every page and the locked footer.
- The "five things" on the home page and "Your screen, your day" (by role) on the provider page are real tabs, made
  with CSS only: each tab now has its own content and picture (the previews showed only the first).
- Home lists the real programmes (with their simulator count and a "Try it" link where an academy offers the taster).
- Removed until their sprint: the self-check and own-numbers tools (LP-1b), guides and the PDF summary (LP-1c),
  "Ask Julo" (LP-2), and the empty testimonial space. No invented figures: every sample screen says "Sample data".
- Facts corrected against the product: seats are for 12 months (not "the length of the programme"); payment is by EFT
  or online (not "monthly or per term"); the trial line uses HQ's trial length and only shows when sign-up is open;
  the programme count is live; "fifteen struggles" is ten.
- **Fixed on the way:** "Book a Demo" on the live site posted to the web app instead of the API (Caddy did not send
  `/demo` to PHP). Caddy now routes `/demo` and the new pages; the stack check posts to `/demo` to prove it.
- Checked at 1440, 390 and 360 px: no sideways scrolling on any page; HTML 20–48 KB a page; no JavaScript.

| Gap | In this sprint |
|---|---|
| SA-specific language for providers and quality bodies | Done |
| Product shown, with sample data marked | Done |
| Demo form on every page, trial when open | Done |
| Pricing calculator, self-check, own numbers | LP-1b |
| Guides and quality bodies PDF | LP-1c |
| Website assistant | LP-2 |

## LP-1b report (22 Dec 2026)

- **Site-visit self-check** (home and `/site-visit-check`): ten yes/no questions, a score out of ten and a numbered list
  of what to fix. The advice is good practice whatever system a provider uses. Plain form, worked out on the server;
  answers are not saved or cached.
- **Your own numbers** (home and `/your-numbers`): learners, centres and admin hours a week; shows hours a year,
  working weeks and hours per learner, with the formula written out. No saving is claimed: how much time comes back is
  for the demo, with the provider's own numbers.
- **See my price** (`/pricing`): centres and seats per programme, priced by the same quote as sign-up (HQ's price list,
  seat bands, VAT), with HQ's own message when a programme is below its minimum or not on sale. Shown only when HQ
  has published prices.
- Checked at 1440, 390 and 360 px with no sideways scrolling; still no JavaScript.

| Gap | In this sprint |
|---|---|
| Self-service value before a sale | Done: self-check and own numbers |
| "Contact us for pricing" | Done: exact price from HQ's list |
| Emailing the checklist to the visitor | Proposed later (needs consent and a sender) |

## LP-1c report (22 Dec 2026)

- **Guides** at `/guides`: preparing for a QCTO site visit, running a learnership step by step, and POPIA for training
  providers. Plain language, with the official sources linked (QCTO criteria and guides, a SETA grant policy, the
  POPIA Act, the Information Regulator), and a note that it is general guidance, not legal advice. Shown on the home
  page and in the footer.
- **Summary for quality bodies** at `/quality-bodies/summary` and as a two-page A4 PDF
  (`/platform-files/quality-bodies-summary.pdf`): who did what and when, attendance, identity, one evidence structure,
  following one learner, data kept apart (row-level security), POPIA measures, and what the platform does not do.
  Only what the product does today; no hosting or backup claims. The PDF is printed from the page with
  `tools/platform-summary-pdf.mjs` (steps in the file).
- Sitemap lists the guides; Caddy serves `/guides`, `/guides/*`, `/quality-bodies/summary` and `/platform-files/*`.

| Gap | In this sprint |
|---|---|
| Quality bodies have nothing to file | Done: two-page summary, online and PDF |
| Providers get no help before buying | Done: three guides with official sources |
| More guides (EISA readiness, workplace logbooks, RPL) | Proposed later |

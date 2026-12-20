# OB-2: onboarding design, address lookup, automatic unit standards (Srini's retest, 20 Dec 2026)

## What leaders do, and their weaknesses
Polished SaaS sign-ups (Stripe, Notion, Teachable) use a split brand panel with the steps, sectioned forms, inline
validation that names what is missing, address autocomplete, and a "you're in" page that gets the person signed in at
once. Their weakness for SA training providers: no SA formats, and the new tenant's address shows a login page.

## What changed
| Srini's observation | Change |
|---|---|
| Send codes and Next stayed grey ("72 294 7896") | Mobile accepted with or without the leading 0 / +27; messages under the fields; "Still needed: …" beside Next; in test mode 123456 works without sending |
| /start still a plain box | Split layout: navy brand panel (platform mark, title, the 4 steps with a gold marker, why start); the form in sections; sticky Next bar; mobile progress bar |
| Book a demo: plain blue, broken checkbox, not centred | Two columns on the brand navy: why it helps providers, centres and learners (benefit statements, not invented quotes) and the form; proper checkbox |
| Thank-you page plain | Brand panel with all steps ticked; confirmation; the academy address with Copy and **Sign in to your academy**; trial end; first four steps; help |
| Academy address opens the login page | A starter website is published when the academy is created (and on deploy for academies that never touched theirs), with its contact details; a site switched off shows the branded "coming soon" page with Sign in |
| Address typing | South African suggestions while typing (Photon/OpenStreetMap free by default; Geoapify and LocationIQ keys optional in HQ → Integrations → Address lookup); typing by hand always works. Nominatim is not used (its policy forbids search-as-you-type) |
| Unit standards by hand | Filled from the imported curriculum for every programme (on publish and on deploy); a missing level or credits stays empty and is flagged on the programme and the class |
| HQ Providers "Something went wrong" | After a deploy, a tab on the old version reloads once instead of showing the error page |

## Gaps we fill and best recommendations
| Recommendation | When |
|---|---|
| Inline validation that names the missing fields | this sprint |
| Address autocomplete with free OpenStreetMap, paid providers optional | this sprint |
| Live starter website from day one | this sprint |
| Real customer quotes on the demo section once pilots agree to be quoted | proposed for later |
| Book a demo straight into a calendar slot | proposed for later |

## Report
- API: `SignupController::saMobile()`, test-code acceptance; `App\Platform\AddressLookup`, `GET /signup/address`, `GET|PUT /platform/settings/address`;
  `UnitStandards::fromCurriculum()/autoFill()/gaps()`, nullable level/credits, migrations 2027_02_06_*; `ProviderSite::publishStarter()`; home page for an
  academy without a site.
- Web: StartAcademy (Shell, steps, sections, Finished), AddressInput, HQ AddressCard, UnitStandardsCard (curriculum), routes reload-once.
- Tests: TrialRenewalTest, AddressLookupTest, RouteAutoTest, ProviderSiteTest, onboarding.test, trialRenewal.test.

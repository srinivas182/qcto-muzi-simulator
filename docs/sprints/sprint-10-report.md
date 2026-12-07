# Sprint 10 report: provider websites and online enrolment

**Commitment C2 is done.** Each academy now has a public website on its own address, in its brand, with an online application. The provider works through the applications in an inbox, and **one click accepts an applicant into a class**: the learner record, the enrolment and the invitation are all done in that click.

## What was built

| # | What | Where |
|---|---|---|
| 10.1 | **Public site, rendered on the server:**<ul><li>home, programme pages, apply and thank-you;</li><li>3 layouts;</li><li>4 languages (`?lang=`, otherwise the browser's language, otherwise the provider's default);</li><li>JSON-LD (EducationalOrganization, Course, FAQPage), Open Graph, `sitemap.xml`, `robots.txt`, canonical and hreflang links;</li><li>a strict Content-Security-Policy;</li><li>the locked MCS footer on every page</li></ul> | `app/Sites/*`, `resources/views/site/*`, `routes/site.php`, `lang/*/site.php` |
| 10.1 | **Applications:**<ul><li>ID numbers stored encrypted (hash and last 4 only for display);</li><li>applying again for the same programme updates the open application;</li><li>a hidden honeypot field, a signed time trap and rate limits;</li><li>the applicant gets an email in their language, and admins are told;</li><li>everything audited;</li><li>deleted 12 months after the last change if the applicant never enrolled (`applications:purge`, daily)</li></ul> | `Applications`, migration `2026_12_19_000001` |
| 10.1 | **Caddy and Vite routes:** `/`, `/programmes/*`, `/apply*`, `/sitemap.xml` and `/robots.txt` go to PHP. Without a published site, `/` goes to sign-in as before | `deploy/Caddyfile`, `web/vite.config.ts` |
| 10.2 | **Website builder** (Account → Website):<ul><li>on/off switch and layout picker (Bold, Clean, Warm);</li><li>hero headline and picture upload (300 KB, real type checked);</li><li>programmes with pitch, cost, intake and requirements;</li><li>why us; FAQs; contact;</li><li>show or hide the numbers and simulators</li></ul>The draft autosaves, and a **live preview** (Home, Programme or Apply; phone or computer) shows the server's own HTML before **Publish**, which is audited | `web/src/pages/admin/Website.tsx` |
| 10.3 | **Applications inbox** (People → Applications):<ul><li>status tabs with counts and search;</li><li>a "Waiting N days" flag;</li><li>a drawer with Call, WhatsApp (pre-filled greeting), move status and note;</li><li>**Accept into a class** (only classes for that programme), then **Send the invitation on WhatsApp**;</li><li>CSV export with formula-injection guard and no full ID</li></ul> | `web/src/pages/admin/Applications.tsx` |
| 10.4 | **Demo:** Ubuntu's site is published (Durban contact details, funded places, March 2027 intake) with 3 applications waiting. A browser journey covers visitor → application → admin accepts → invitation | `DemoSeeder::demoWebsite`, `e2e/journey.spec.ts` |

## Checks
- **API:** 350 tests pass, including 10 new ones:
  - the footer on every page;
  - tenant isolation;
  - escaping;
  - spam;
  - accept;
  - purge.
- PHPStan and Pint are clean.
- **Web:** 195 tests pass.
  - First load is 163.7 KB of 170.
  - The builder and inbox words are in the provider-staff "qa" part (≈5.6 KB of 15). The staff part stays at 13.2 KB.
- **Mobile:** 62 tests pass. The new words are stripped from the app bundle.
- **Browser:** 5 of 5 journeys pass, including the new website journey.
- **Page weight:** the public home page is about 25 KB of HTML and CSS, with no JavaScript. Tests assert the page stays under 40 KB.

## Gaps we fill and best recommendations

| Gap against Wix, Thinkific or Google Forms | What we did | Status |
|---|---|---|
| The site doesn't know the programme | Outcomes, jobs and simulators come straight from the platform | Done |
| Applications get lost in email or WhatsApp | Inbox with a pipeline and one-click accept into a class | Done |
| Heavy sites on cheap phones | Server-rendered, about 25 KB, no JavaScript | Done |
| Hard to find on Google or AI answers | JSON-LD Course and FAQ data, sitemap, hreflang | Done |
| ID numbers kept in spreadsheets | Encrypted, deleted on a timer, audited, never in CSV or email | Done |
| English only | 4 languages, including the application email | Done (first-language review in Sprint 12) |
| Slow follow-up loses applicants | "Waiting N days" flag, WhatsApp with a pre-filled greeting, admin email | Done |
| A 2-minute public simulator taster | "Try a simulator" without signing up | Proposed for W6 |
| Self-funded learners paying online | Paystack checkout on Accept | Later |
| Real testimonials with consent | Testimonial block filled from learners who opt in | Later |
| Where applicants come from | "How did you hear about us" chart in Reports | Later |

## Honest limits
- Translations of the site words are ours. A first-language reviewer checks them in Sprint 12.
- The applicant email and admin notice need the mail settings on the server.
- A custom domain uses the Sprint 7 domain flow. Until a domain is set, the site lives at `<academy>.<platform domain>`.

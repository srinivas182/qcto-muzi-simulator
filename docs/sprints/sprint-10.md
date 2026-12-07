# Sprint 10: provider websites and online enrolment

Roadmap commitment **C2 (M20)**: each academy gets a public website on its own domain, in its brand, with an online application. The locked footer "Developed and Maintained by Mayura Consultancy Services" appears on every page.

The site's job is to turn a visitor on a cheap phone into an application in under two minutes, and to give the provider a tidy inbox to accept applicants into a class.

## Requirements
1. **The public site**, at the academy's domain root, rendered on the server: fast, readable by search engines, and working without JavaScript.
   - **Home**:
     - a hero section with a headline, subline, picture and an "Apply now" button;
     - the programmes offered;
     - **"Practise on real-job simulators"** with simulator previews from the gallery;
     - why choose us;
     - live numbers (learners trained, simulator runs, attendance);
     - FAQs;
     - contact (phone, email, WhatsApp click-to-chat, address with a map link, hours).
   - **Programme page:**
     - what you will be able to do (outcomes in plain words);
     - the jobs it leads to;
     - the simulators you will practise on;
     - duration, cost or "funded", entry requirements and next intake;
     - Apply.
   - **Apply:** a short form (2 minutes on a phone) with:
     - the programme;
     - first names and surname;
     - SA ID or passport number;
     - phone and email;
     - preferred centre and start;
     - highest grade;
     - how they heard of us;
     - **POPIA consent** (what is kept, why, and for how long).

     It is protected against spam (a hidden honeypot field, a time trap and rate limits) and ends with a "thank you" page with next steps.
   - **SEO and AEO:**
     - titles and descriptions;
     - Open Graph tags;
     - JSON-LD (EducationalOrganization, Course, FAQPage);
     - `sitemap.xml` and `robots.txt`;
     - clean URLs (`/programmes/technical-support`).
   - **Languages:** the site's own words in English, Afrikaans, isiZulu and isiXhosa. The provider's text is written once.
   - **Speed:** about 25 KB of HTML and CSS, no JavaScript framework, and pictures under 200 KB.
   - The **locked MCS footer** is on every page, and tests cover it.
2. **Website builder** (Branding & website):
   - turn the site on or off;
   - choose one of **3 layouts** (Bold, Clean, Warm);
   - edit each section, choose which programmes to show and add a short pitch for each (cost or "funded", next intake, requirements);
   - upload a hero picture (checked and limited in size);
   - FAQs;
   - a **live preview** of the draft;
   - **publish** (audited).

   Brand colours and the logo come from Branding.
3. **Applications inbox** (provider):
   - a pipeline: New → Contacted → Accepted / Waitlist / Declined;
   - search, filter, and the details of each applicant;
   - a note on each applicant;
   - **"Accept into a class"**: creates the learner record, sends the invite to set up their account, enrols them in the chosen class, uses a seat and is audited;
   - a WhatsApp or call shortcut;
   - CSV export.
   - The applicant gets an email confirmation, and the admins are notified of each new application.
4. **POPIA:**
   - applications are kept in the provider's tenant (RLS) and audited;
   - ID numbers are stored encrypted, like learners' ID numbers;
   - declined and stale applications are deleted after 12 months (a daily job).

## What market leaders do

| Leader | What they do | Weaknesses for SA training providers |
|---|---|---|
| **Wix, WordPress, Squarespace** | Beautiful generic sites, many templates | Know nothing about programmes, outcomes, simulators or intakes. Forms land in email. Extra cost and upkeep. Slow on cheap phones |
| **Thinkific, Teachable, Kajabi** | Course sales pages, checkout, funnels | Built for selling self-paced courses with card payments. No SETA/QCTO fields, no intake or centre, no funded learners, US-hosted |
| **Moodle, Canvas** | Strong learning tools | No public marketing site or application funnel |
| **What many SA providers do today** | A Facebook page, WhatsApp, and Google Forms or paper | Applications get lost in chats. IDs sit in spreadsheets (POPIA risk). Nothing links the applicant to enrolment |

## Gaps we fill and best recommendations

| Gap | What we build | When |
|---|---|---|
| Generic sites don't know the programme | The site fills itself from the platform: programmes, outcomes, jobs, simulators and live numbers | **10.1** |
| Applications lost in email or WhatsApp | An applications inbox with a pipeline; "Accept into a class" creates the learner and enrolment in one step | **10.1, 10.3** |
| Slow, heavy sites on cheap phones | Server-rendered pages of about 25 KB, with no framework | **10.1** |
| Not found by Google or AI answers | JSON-LD Course and FAQ data, a sitemap, Open Graph tags | **10.1** |
| ID numbers in spreadsheets | Encrypted, deleted on a timer, audited | **10.1** |
| English-only sites | Site words in 4 languages | **10.1** |
| Designing a site is hard | 3 layouts that look good immediately with the brand colours | **10.2** |
| No proof the training is real | Live numbers and simulator previews, an honest showcase drawn from real activity | **10.1** |
| Can't reach applicants fast | WhatsApp click-to-chat from the inbox and the site | **10.3** |
| A public 2-minute simulator taster without signing up | A "try it" page | W6 (after the pilot) |
| Online payment of fees for self-funded learners | Paystack checkout on Accept | Later (most learners are funded) |
| Real testimonials | The provider enters real quotes with the learner's consent (never invented) | Later |

## Sub-sprints

| # | What | Done when |
|---|---|---|
| **10.1** | **API and public pages:**<ul><li>site settings, draft and publish;</li><li>server-rendered home, programme, apply and thank-you pages (3 layouts, 4 languages, SEO, locked footer);</li><li>sitemap and robots;</li><li>applications: table, spam protection, encrypted ID, email confirmation and admin notice;</li><li>Caddy routes;</li><li>the retention job</li></ul> | Tests, including the footer on every page |
| **10.2** | **Web website builder:** sections, programmes, hero upload, FAQs, layout picker, live preview, publish | Tests |
| **10.3** | **Web applications inbox:** pipeline, details, note, accept into a class (learner, invite, enrolment), WhatsApp or call, CSV | Tests |
| **10.4** | Demo site for Ubuntu (published, with 3 applications); a browser journey from visitor to application to accept to invite; report | Report merged |

## Honest limits
- Learners' photos and testimonials are not invented. The provider adds real ones with consent later.
- A custom domain uses the existing domain flow (Sprint 7). Until it is set, the site is on the academy's subdomain.

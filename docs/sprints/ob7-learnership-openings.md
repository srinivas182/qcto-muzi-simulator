# OB-7: SETA learnership openings with their own apply links

Srini asked how learners apply for a SETA project or a partner company's learnership. Until now, an academy could only take applications per programme from its website. Applicants weren't linked to a project, and nothing controlled whether a host company could see an applicant's CV.

## What market leaders do

| Product | Strength | Weak spots for South African academies |
|---|---|---|
| SAYouth.mobi and Harambee | National reach; zero-rated on mobile data | The academy can't brand it; applicants aren't linked to the academy's SETA project or its classes; there's no interview or contract flow afterwards |
| Indeed, PNet and LinkedIn job posts | Wide audience; Google for Jobs listing | Paid; built for jobs, not learnerships; the academy re-types every applicant into its own system |
| Google Forms and WhatsApp groups | Free and quick | No ID check, no consent record, CVs passed around freely (a POPIA risk), nothing tags the applicant to a project |
| LMS admissions add-ons (Moodle enrolment and others) | Tied to the course | No SETA project, no host company, no CV-sharing consent |

## What we built

### For the academy (Applications → **Learnership openings**)
- Create an opening with these details:
  - a title
  - the SETA project (optional), which limits the programme to that project's programmes
  - the host company (one of the project's companies)
  - the centre, the number of places and the closing date
  - what it is, and who can apply
- Save it as a draft, then **Open for applications**. Each opening shows:
  - its own **apply link**, ready to copy for WhatsApp or social media
  - **View page**, to see it on the website
  - "n applicants · n new · n shared their CV"
- Tap the applicants line to see only that opening's applicants. The Applications list also has a "Show applicants for…" filter. Each applicant shows a badge with the opening's name, and a "CV shared with company" badge when they agreed.
- **Close** an opening: its page stays up and says it has closed, and the link stops taking applications.
- Every change is audited (`openings.created`, `openings.updated`).

### On the academy's website
- **/openings** lists the learnerships open now. The home page shows them under "Learnerships open now" (up to four, with a link to all).
- **/openings/{name}** is each opening's own page:
  - the funder (for example, "MICT SETA learnership"), workplace, centre, places, monthly allowance and closing date
  - who can apply, and how it works (apply → interview → start)
  - a big Apply button
- It carries a JobPosting listing, so Google for Jobs can show it, and it is in the sitemap. Draft pages are not public.
- The apply link (`/apply?opening=…`):
  - fixes the programme to the opening's programme (whatever is sent)
  - shows "You are applying for: …"
  - carries the opening through the ID-photo step and the passport route
  - shows the opening's name on the thank-you page
- The application is tagged with the opening and its SETA project. The same person applying twice still updates one application.

### Sharing a CV with the host company only with consent
- The form for an opening with a host company asks: "Share my CV and application with {company} for this learnership". It is unticked by default.
- The company's interview board shows a **CV** link only for applicants who ticked it, and only for that opening's company (or, if the opening names no company, the project's companies).
  - Opening it is audited (`applications.cv_viewed_by_company`).
  - Without consent the CV is refused (404), even if the address is guessed.
- The academy's own staff still see every CV, as before (with the ID-viewing permission).

## Gaps we fill and best recommendations

| Gap | What we do | When |
|---|---|---|
| Applicants not linked to the SETA project | Applications tagged with the opening and the project; filter and badges | This sprint |
| No branded page per learnership | Its own page on the academy's website, with the funder, workplace, allowance and closing date | This sprint |
| Hard to share on WhatsApp | One apply link per opening, copied in one tap | This sprint |
| CVs passed to companies without consent (POPIA) | An explicit, unticked consent per opening; the company sees only consented CVs; every view audited | This sprint |
| Not found by job searches | JobPosting listing and sitemap | This sprint |
| Applying after the closing date | The closing date is enforced; the page says it has closed | This sprint |
| Screening questions per opening (not only per project) | Reuse the project's screening test for now | Proposed |
| Posting to SAYouth or Harambee automatically | Share the apply link there by hand for now | Proposed (needs their partner access) |
| A WhatsApp message to applicants when a new opening opens | Use the applicant list and broadcast tools | Proposed |

## Files

**API**
- New:
  - migration `2027_02_13_000000_create_openings` (an `openings` table with RLS; `applications.opening_id`, `project_id` and `cv_share_consent_at`)
  - `App\Models\Opening`, `App\Sites\Openings`, `OpeningController`
  - views `site/openings`, `site/opening`, `site/_opening`
- Changed:
  - `Applications` (opening tag, consent, filter, list fields)
  - `SiteController` (pages, carrying the opening through the apply steps, sitemap)
  - the apply and home views, and the site CSS
  - `InterviewController` (company CV link and route)
  - site text in four languages
- Routes:
  - staff: `GET` and `POST /openings`, `PATCH /openings/{opening}` (`learners.manage`)
  - company: `GET /company/projects/{p}/interviews/{i}/cv`
  - site: `/openings`, `/openings/{slug}`
- Test: `ProviderSiteTest::test_ob7_…` covers the whole flow: create, the programme rule, draft, open, page, home, sitemap, apply with and without consent, tagging, the company CV with and without consent, and closing.

**Web**
- New: `components/applications/OpeningsDrawer.tsx`, `test/openings.test.tsx`.
- Changed: `pages/admin/Applications.tsx` (Openings button, filter, badges) and `pages/admin/InterviewBoard.tsx` (the company's CV link).
- Locales: `opn.*` keys in four languages (QA part; web only).

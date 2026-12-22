# WT: academy website themes (21 Dec 2026)

Srini, 21 Dec 2026: "templates each academy gets by purchasing package … very very poor … box design … can we have
unique designs that TP can choose for their landing page … wow website template … prefilled content … easy to use
… preview while purchasing … we need to make sure we don't alter anything". Later: "landing pages and other pages
should reflect why TP, their brand as leader in training, why employer should choose them. It should grab both
learner and employer … cannot be box design, modern, images, graphs". Approved: five generic designs (Jacaranda,
Editorial, Vivid, Corporate, Night), the seven recommendations below, and a design step in sign-up with a preview.
Sector designs (construction, health, hospitality …) come after the generic five.

## What market leaders do

| Leader | What they do well | Weakness for our academies |
|---|---|---|
| Squarespace, Wix | Polished templates, section editors | Not built for training providers: no programmes, intakes, learnerships, SETA or B-BBEE; drag-anywhere editors break on phones |
| Kajabi, Thinkific, Teachable | Course-selling templates, section builder | Built for online course creators, not accredited occupational training; no employer story; US-centric |
| WeThinkCode_, Le Wagon | Strong brand, learner photos, outcomes, partner videos | Hand-built by agencies; nothing an ordinary SA training provider can afford |
| Typical SA training-provider sites | Accreditation info, contact forms | Mostly dated WordPress themes; no employer story, no outcomes, slow on phones |

## What we build

1. **Each academy's own site.** Name, logo and two brand colours repaint whichever design it picks.
2. **Section-based, not drag-anywhere.** Staff reorder, hide and show sections and edit text in place. Public
   pages stay server-rendered, light and fast on cheap phones, and the Mayura footer stays locked.
3. **Real pictures.** Each design ships with default photos (free Pexels licence: free for commercial use, no
   attribution required; credits kept in `api/public/site-defaults/CREDITS.md`). The academy can upload its own.
4. **Centre pages.** Every centre gets a page; centre staff with permission edit only their own centre's page.
5. **Choose while buying.** Sign-up step 4 "Your website": the five designs with the academy's own name and
   programmes, a recommended one pre-selected, a full preview on computer and phone, change any time later.
6. **No made-up proof.** Results show only the academy's real numbers (learners, practice runs, attendance) and
   hide when there are none. Learner stories and employer logos stay hidden until the academy adds real ones.
7. **Who edits.** Academy admins and staff with website access edit the whole site; centre staff edit their centre
   page; HQ can see and fix any academy's site.

Every page answers two audiences: **learners** (a career, funding, how you learn) and **employers** (learnerships,
SETA grants and reports, B-BBEE evidence, live progress). The learning platform (LMS, simulators, quizzes, progress,
AI coach) is one "Why us" section, not the whole site.

## Sub-sprints

| Sub-sprint | Scope |
|---|---|
| **WT-1a** | Theme engine and the **Jacaranda** design for the home page: self-hosted fonts (OFL), default photos, programme photos by family, trust strip, learner and employer doors, real results (hidden when empty), programmes with "leads to", why us, employers, funding, path, questions, apply band. Programme, apply and legal pages take the theme's colours, type and header/footer. Existing designs (bold, clean, warm) keep working unchanged. |
| WT-1b | Editorial, Vivid, Corporate and Night designs on the same engine. |
| WT-2 | Sign-up step 4 "Your website" with preview (computer and phone, home/programme/employers), recommendation from the chosen programmes; colours from the logo. |
| WT-3 | Admin → Website: the same picker, section editor (order, hide, edit text, photos), employer page, about page. |
| WT-4 | Centre pages, editable by centre staff; HQ view of every academy's site. |

## Non-negotiables kept

- **Phone first** (Srini, 21 Dec 2026: "all designs should be mobile friendly"): every design and the sign-up step are
  checked at 360 px and 390 px wide before each PR; nothing scrolls sideways (tested); tap targets at least 44 px;
  on phones the sign-up stepper becomes one line "Step 4 of 5" with a progress bar, designs stack one per row and the
  bottom bar puts the button full width under the chosen design.

- Locked footer "Developed and Maintained by Mayura Consultancy Services" on every page of every design (tested).
- No JavaScript on the public site; HTML of the home page stays under 40 KB; fonts and photos self-hosted (CSP).
- Four languages: every new text has English, Afrikaans, isiZulu and isiXhosa.
- Nothing invented: facts only the academy knows show as their own fields; empty ones hide.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Academy sites looked like a boxed template | Five photo-led designs with their own type and colour | WT-1a/1b |
| Employers, the main income for SA providers, had no story | Employer door and section on every design; employer page | WT-1a, WT-3 |
| Results were absent or invented elsewhere | Only real numbers, hidden when empty | WT-1a |
| Choosing a look was not part of buying | Sign-up step with full preview | WT-2 |
| Editing meant one long form | Section editor with live preview | WT-3 |
| Multi-centre academies had one generic page | Centre pages | WT-4 |
| Graduate employment is not tracked yet | Add "working within 6 months" tracking, then show it | Proposed later |
| Sector looks for specialist academies | Construction, health, hospitality, engineering designs | Proposed later |

## WT-1a report (21 Dec 2026)

Built:
- **Theme engine.** `ProviderSite::THEMES`; `SitePages` uses `site/themes/<design>/<page>` when it exists, else the
  standard page in the design's styles. The design's CSS loads after the shared CSS; on a themed home page the older
  designs' home styles are left out (`$lean`), so the page stays under 40 KB (26 KB with one programme, 10 KB gzip).
- **Jacaranda home page.** Full-photo hero with the academy's headline, "Apply in two minutes" (a plain form to
  `/apply?programme=`, no JavaScript), a trust strip, learner and employer doors, live results (learners, practice runs,
  attendance, and a learners-by-programme bar chart, all hidden until there are real learners), programmes with a
  photo, "leads to" (the programme's occupations) and their guided taster, openings, why us (the academy's own points),
  employers, funding, a graduation band, the five steps from application to certificate, and questions.
- **Academy facts** (`trust`: accreditation number, SETAs, B-BBEE level) in Admin → Website; each shows only once filled.
- **New academies start on Jacaranda** with academy-voice starter text; older sites keep their design.
- **Self-hosted fonts** (`/site-fonts`, SIL OFL, licences in `LICENSES.txt`) and **default photos**
  (`/site-defaults/photos`, Pexels licence, `CREDITS.md`); Caddy serves both with a 30-day cache; CSP gains `font-src 'self'`.
- Four languages for every new text (37 site strings, 6 admin strings).

Checked: desktop 1440, phone 390 and 360: no sideways scrolling on home, programme and apply pages. Tests: Jacaranda
by default, real facts only, locked footer on every page, under 40 KB, no `<script src`, isiZulu text, older design still works.

| Gap | Recommendation | When |
|---|---|---|
| The programme finder needs JavaScript to match answers | Kept a no-JS "Apply in two minutes" form; a matching quiz can come as a small optional script later | Proposed later |
| Default photos are the same for every academy on a design | Academies upload their own in WT-3 (hero, doors, why, employers) | WT-3 |
| Results show platform numbers only | Graduate employment tracking, then "working within 6 months" | Proposed later |

## WT-1b report (21 Dec 2026)

Built:
- **Shared design structure.** The Jacaranda home page became the shared themed home (`site/themes/home.blade.php`) with a
  shared base style (`themes/_base`); each design adds only its type and look (`themes/<design>/_css`, about 2–4 KB).
- **Editorial:** white pages, Gelasio serif headings and Source Sans 3, the photo beside the words, hairline rules.
- **Vivid:** the academy's colour as the hero, Poppins, rounded cards and a tilted photo frame.
- **Corporate:** Montserrat, white header, square corners; the employer section comes straight after the two doors
  (CSS order, no extra markup).
- **Night:** dark from top to bottom, Bitter and Fira Sans, the academy's colour as a glow. Its programme, apply and legal
  pages keep light content so forms stay easy to read.
- Admin → Website lists all eight designs (the five photo-led ones first); four languages for the names.

Checked: every design at 1440, 390 and 360 px with no sideways scrolling; each home page 28–29 KB with one programme;
tests cover each design's class, its own font, the locked footer, no JavaScript and the 40 KB limit.

| Gap | Recommendation | When |
|---|---|---|
| Designs differ in style but share one section order (Corporate excepted) | Section order per academy in the section editor | WT-3 |
| Default photos are shared by all designs | Each design gets its own default photo set; academies upload their own | WT-3 |

## WT-2 report (21 Dec 2026)

Built:
- **Sign-up step 4 of 5 "Your website"**, between programmes and the price. Five design cards with a picture of each
  design, one pre-selected as **"Recommended for you"** from the programmes chosen (coding and security: Night; business:
  Corporate; repair, drones and robotics: Vivid; otherwise Jacaranda). Choosing is one tap; the price step follows.
- **Colours:** six main colours (all keep white text readable, as Branding requires) and six highlight colours.
- **Preview:** "Preview" opens the real page full screen: the academy's own name, colours and chosen programmes in the
  design, on a computer or phone width, home or programme page, with "Next design" and "Use this design". It is rendered
  by the same server pages as the live site (`POST /api/v1/signup/website-preview`); nothing is saved.
- **On day one:** the academy's starter site is published in the chosen design and its colours become the academy's
  branding.
- Phone first: one card per row on phones, tap targets of at least 44 px, the preview fills the screen with the two
  buttons full width at the bottom. Checked at 390 and 1440 px with no sideways scrolling.
- New texts use their own prefix (`wd`) in the website language part, in four languages; web-only for the app.

| Gap | Recommendation | When |
|---|---|---|
| The design cards are pictures of a sample academy | Fine for choosing; the preview shows the academy's own | Done |
| A logo uploaded at sign-up could set the colours automatically | Add a logo upload to step 1 and suggest colours from it | Proposed later |

## WT-3 report (21 Dec 2026)

Built:
- **Admin → Website, design picker:** the five photo-led designs shown with their pictures (as at sign-up), then the three
  older designs; two per row on phones.
- **Home page sections:** reorder with up and down buttons and hide any of ten sections (the top banner always leads);
  "Back to the design's order" undoes it. Stored as `sections`; the page uses CSS order, so no extra markup or script.
- **Your photos:** six slots (learner door, employer door, why us, employers, graduates, about), uploaded like the hero
  picture (300 KB, checked type, stored per academy); an empty slot keeps the design's default photo.
- **For employers:** the academy's own heading, short text and up to six points, used on the home page and on a new
  **/employers** page (what we do, four steps of a learnership, programmes and the jobs they lead to, accreditation facts,
  contact buttons).
- **About us:** the academy's story on a new **/about** page with its centres, programmes and address from the platform.
- Navigation and footer link both pages; the sitemap lists them; the builder's preview can open them; Caddy and the dev
  server route them to the website.
- Four languages for every new text (site and admin).

Checked: home, employers, about and programme pages at 1440, 390 and 360 px with no sideways scrolling. Tests: order and
hiding on the live page, the academy's words on both pages, isiZulu, the locked footer, and pictures from outside refused.

| Gap | Recommendation | When |
|---|---|---|
| Sections move with buttons, not drag | Buttons work on phones and with keyboards; drag can be added for computers | Proposed later |
| Pictures of people need permission | The photo card says so; a consent tick on upload would record it | Proposed later |

## WT-4 report (21 Dec 2026)

Built:
- **Centre pages** at `/centres/<centre-name>`: the centre's own words, opening hours, WhatsApp and photo, with the
  address (and a map link), phone and the programmes this centre has seats for added by the platform. "Apply to study
  here" opens the application with the centre chosen. Linked from the about page and listed in the sitemap.
- **Admin → Centre web pages** (new permission `centres.page`, given to academy admins and centre managers): a centre
  manager sees and edits only the centres on their role; an admin edits every centre and can hide a centre's page.
  Edits are audited (`centre.page.updated`); photos are checked and stored per academy.
- **HQ → Academy websites:** every academy's address, design, whether it is live and whether changes are waiting, with
  a link to open it.
- Four languages for every new text; the app does not carry the web-only texts.

Checked: the centre page at 1440, 390 and 360 px with no sideways scrolling; tests for the manager's scope, refused
pictures, the public page, the chosen centre on Apply, hiding a page, and HQ's list (HQ only).

| Gap | Recommendation | When |
|---|---|---|
| Centre pages show no learner numbers | Add real per-centre numbers (learners, attendance) once each centre has learners | Proposed later |
| Facilitators can't add their own profile | Optional staff profiles on centre pages, with each person's consent | Proposed later |

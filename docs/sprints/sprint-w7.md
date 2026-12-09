# Sprint W7: professional public websites and the platform landing page

Srini's feedback, 9 Dec 2026, on the first live deploy:
- The academy website looked like "very poor box designs, not professionally aligned".
- It should represent the academy's brand.
- The bare domain (`julocodesimulators.com`) had no landing page and went straight to sign-in.

## Requirements
1. **Academy website, redesigned:**
   - **Same data, more professional.** It still has no JavaScript, is rendered on the server, is fast on cheap phones, uses the academy's brand colours and logo, and keeps the locked MCS footer.
   - **Hero:** the headline and line under it, Apply and Try a simulator, and on the right a **stack of job cards** made from the academy's real simulators. The provider's own photo is used when one is uploaded.
   - **Facts strip** of 3–4 honest facts:
     - learners and simulator runs, only when above zero;
     - the number of programmes;
     - 4 languages.
     - Never a lone number.
   - **Programmes as rows:** title and pitch, then intake, cost and requirements, then a button.
   - **"How you learn here":** a real 3-step sequence (Learn, Practise, Prove it), so the numbering carries meaning.
   - **Simulators** as job cards.
   - **Why us** in two columns.
   - **FAQ** next to a help column with WhatsApp and phone.
   - **"Applications are open"** band.
   - **Footer** with academy, links, contact and visit columns, the language switcher, and the locked MCS line.
   - **Layouts:** the three layouts become three real moods. Bold has a deep brand hero. Clean is white and airy. Warm has a soft brand tint and rounder shapes.
2. **Platform landing page** on the bare domain and `www.`:
   - **For:** training providers.
   - **Contents:**
     - what the platform does;
     - the live list of programmes with their simulator counts;
     - how an academy starts (4 steps);
     - what an academy gets;
     - privacy (POPIA);
     - **Try a simulator now**, through the showcase academy's taster;
     - **Book a demo** by email or WhatsApp.
   - **Routing:** `admin.` still goes to HQ sign-in.
   - **Settings:** `PLATFORM_CONTACT_EMAIL`, `PLATFORM_WHATSAPP`, `PLATFORM_SHOWCASE` (the academy's sub-domain name; otherwise the first academy with a published site and taster).

## Design plan
- **Idea: the job card.** Every simulator is a job, so the memorable element is a stack of realistic job cards (code, title, what to do, minutes, kind of work). This is the subject's own artefact, built from real data. Everything around it stays quiet.
- **Colour:**
  - ink `#1A2532`, second ink `#4A5868`, paper `#FFFFFF`, cool mist `#EEF2F6` (no cream), line `#D6DDE5`;
  - brand primary, accent and nav from Branding. The platform uses the product defaults `#4B45D6`, `#C9A24B` and `#0D1230`.
- **Type:**
  - **Headings:** a DIN-style workplace-signage face from the system (Bahnschrift on Windows, DIN Alternate on Apple, the condensed sans on Android), with no downloads.
  - **Body:** the system UI font.
  - **Scale:** 1.25 ratio, body 17 px, hero 52 px.
  - **No** all-caps labels and **no** eyebrow labels.
- **Layout:** left-aligned, 1120 px container, 88 px section rhythm. Programmes are rows, not cards. The FAQ has two columns. The footer has four columns.
- **Avoided on purpose:**
  - identical card grids for everything;
  - middle-dot meta strings;
  - arrows on links;
  - gradient washes;
  - a single stat on its own.

## Gaps we fill and best recommendations

| Gap | What we build | When |
|---|---|---|
| Generic, boxy academy pages | Job-card identity from real simulators, row layout for programmes | **W7** |
| Bare domain had no story | A product landing page for providers, with a live taster | **W7** |
| Brand only in colours | The logo in the header and footer; the provider's photo in the hero | **W7** |
| A plain "Try" page with a generic "Well done!" even at 25% | The Try page wears the academy header; the result is a score ring, a heading based on the score, and each step marked done, done with help, or not reached | **W7** |
| Testimonials | Real quotes with consent | Later |
| A gallery of the academy's photos | Upload up to 6 photos | Later |

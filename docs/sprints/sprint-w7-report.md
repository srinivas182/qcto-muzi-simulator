# Sprint W7 report: a professional academy website, a platform landing page and a proper Try page

## What shipped
- **Academy website, redesigned.** It uses the academy's brand colours and logo. The hero is a carousel with one job card per programme, changing every 5 seconds. It needs no JavaScript, pauses on hover, and stays still for visitors who prefer reduced motion. It is followed by:
  - a strip of facts, padded so no number stands alone;
  - programme rows with intake, cost and simulators;
  - "How you learn here";
  - a simulator showcase;
  - "Why us";
  - FAQ with WhatsApp and phone;
  - an "Applications are open" band;
  - a 4-column footer.
  The programme, apply and thanks pages use the same system. Three layouts are available: bold, clean and warm.
- **Platform landing page.** The bare domain and `www.` now show what the platform does instead of redirecting to sign-in. The page covers the programmes and their simulator counts, "Try a simulator now" (the showcase academy's taster), how it works, what an academy runs on, POPIA, and "Book a demo". `admin.` still signs in. `APP_NAME`, `PLATFORM_CONTACT_EMAIL`, `PLATFORM_WHATSAPP` and `PLATFORM_SHOWCASE` set the name, contact details and showcase academy.
- **Try page, redesigned.**
  - The academy header leads back to the website and keeps Apply one tap away.
  - The hero shows the job card (customer brief, time, pass mark), the time, the step count and "no sign-up".
  - A short section explains how the taster works.
  - The result screen shows a score ring and a heading that depends on the score: "Great work", "A good start", "Keep practising" or "Not finished yet". It no longer says "Well done!" at 25%.
  - Each step is marked done first time, done with help, or not reached.
  - A panel offers Apply, Try again and Back to the website.
- All four languages are updated (en, af, zu, xh).
- The locked MCS footer is on every page, and the tests check it.

## Checks
- API: 356 tests pass. Pint and PHPStan are clean.
- Web: unit tests, types, lint and build pass. Size budgets are kept: the academy home page is about 27 KB raw, and the landing page is about 6.5 KB gzipped.
- e2e: all journeys pass, including the new platform landing page test, and the taster now finishes "Start the job".
- The stack smoke test now checks that `www.` serves the landing page.

## Gaps we fill and best recommendations
| Gap | Done | When |
|---|---|---|
| Boxy, generic academy pages | A job-card identity and a row layout | W7 |
| No landing page on the bare domain | A product page with a live taster | W7 |
| A plain Try page with misleading praise | A branded taster, an honest result and a step breakdown | W7 |
| Testimonials with consent | Proposed | Later |
| A photo gallery for the academy (up to 6) | Proposed | Later |
| Share a taster score on WhatsApp ("I scored 80% on…") to bring friends to the site | Proposed | Later |

## Next
Deploy: `ssh julo "cd simuwork && ./deploy.sh update"`. Then edit the hero subline in Account → Website and Publish.

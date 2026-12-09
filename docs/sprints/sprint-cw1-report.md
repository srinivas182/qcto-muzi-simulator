# Sprint CW1 report: content wave 1

## Where the two programmes stand now (HQ, Programmes, Production)
| | Outcomes | With a lesson | With a simulator | With questions | Fully ready | Coverage ring |
|---|---|---|---|---|---|---|
| Technical Support | 24 | 24 | 24 | 24 (drafts) | 0 | 100% |
| Cellphone Repair | 27 | 27 | 27 | 27 (drafts) | 0 | 100% |

"Fully ready" stays at 0 on purpose. It moves outcome by outcome as the subject experts review each lesson and simulator, publish the question banks, and the translations are reviewed. The platform records nobody's review that didn't happen.

## What shipped
- **The importer:** `php artisan content:wave1 [programme]`. It is idempotent and leaves anything HQ already has alone. The demo seeder runs it, and `./deploy.sh update` runs it on a demo (staging) server. On a production server: `./deploy.sh artisan content:wave1`.
- **Technical Support:**
  - 7 lessons (TS-L04 to TS-L10);
  - 6 simulators (TS-S04 to TS-S09): a branch VPN outage, a locked account, a phishing email, a failing laptop drive, a PC with no network address, and a new starter's first morning;
  - 6 draft knowledge tests (96 questions).
- **Cellphone Repair:**
  - 7 lessons (CPR-L01 to CPR-L07);
  - 3 simulators: a phone that fell in the bath (liquid damage, board cleaning, reseal), "can you unlock it?" (proof of ownership, blacklisted IMEI, backup with consent), and closing the shop (a warranty return, batteries, tools, records);
  - 7 draft knowledge tests (81 questions).
- **Skill families and difficulty** on every simulator of both programmes, including the earlier ones, so W9's rotation has real families to work with.
- **A fix found while writing content:** answers in simulator choice steps and lesson checks are now shown in a different order each run. Before, the right answer was always first, so a learner could pass by always picking the top option. Knowledge tests already shuffled.

## Checks
- API: 359 tests pass. A new test seeds the demo, checks full coverage for both programmes with nothing marked as reviewed and the question banks still drafts, and checks a second run changes nothing. Pint and PHPStan are clean.
- Web: 216 unit tests pass, including the new answer-order test. Types, lint and build pass.
- e2e: 9 journeys pass.

## Gaps we fill and best recommendations
| Gap | Status |
|---|---|
| Two programmes at full coverage | Done |
| Expert review and publishing of the question banks | Needs Muzi's SMEs, in HQ Studio |
| Translations of the new content | Needs the AI key in HQ Settings for drafts, then a reviewer per language |
| Pictures and presenter videos for the new lessons | Needs the avatar and image keys |
| The next programmes (Laptop and PC Repair, Systems Support) | Proposed: wave 2 in the same format |

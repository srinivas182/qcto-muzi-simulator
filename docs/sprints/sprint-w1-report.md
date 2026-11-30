# Sprint W1 report: Detailed 3D, with Cellphone Repair as the flagship

Status: **built, 30 Nov 2026**, waiting for the real-phone numbers (W1.5) · PRs #68 to #74 · Owner: Mayura Consultancy Services

Every 3D scene now looks realistic and moves like real work, with no extra download, on budget phones too. Cellphone Repair is the flagship: a phone you open layer by layer, a full repair day in five simulators, and mistakes that leave marks in 3D.

## What was delivered

| # | What | Proven by |
|---|---|---|
| W1.1 | **Three looks:**<ul><li>**Simple**, unchanged;</li><li>**Standard**: realistic materials, studio lighting from code, soft shadows, antialiasing; no download;</li><li>**Detailed**: Standard plus models.</li></ul>**Auto quality** times the opening move and steps down on a slow phone. Data saver, on by default, holds back only Detailed. The app's offline 3D view gets the same | Unit tests for the quality rules; screenshots of every scene in both looks; in the app on a software renderer, it stepped down by itself |
| W1.2 | **Movement:** parts slide, pop in and shrink away; camera fly-in; **Look closer** zooms to any part; outline on the held tool; spark and static particles. Reduce motion makes changes instant | Tests for the motion maths and the controls; frame-by-frame renders |
| W1.3 | **Model pipeline:**<ul><li>`npm run models` compresses with meshopt, and the output is byte-for-byte reproducible;</li><li>a licence record for every model;</li><li>CI enforces 300 KB per scene, the real download size on the button, compressed models, and WebP or JPEG textures only.</li></ul>The first four tool models are built in code: 44 KB for the phone bench | `models.test.ts` and a CI step checking the committed models match their sources |
| W1.4a | **The phone you can open:**<ul><li>the screen hinges up;</li><li>inside, the board, a shield with one short and one long screw, connectors, and a battery with pull tabs;</li><li>screws go to their own wells;</li><li>the display shows cracked, lines, black, logo or home screen.</li></ul>**Mistakes leave marks:** a wrong screw scorches the board, a punctured battery smokes (new effect) | Engine and API tests; renders of every state |
| W1.4b | **The repair day:** booking in (POPIA consent), diagnosis with the USB meter (two faults), screen replacement (15 steps), swollen battery (two starts), and handover. **Two practical tasks.** The demo learner is in a Cellphone Repair class | An expert passes every cause with 100%; every step is on a real CPR outcome; the browser journey plays the screen replacement in 3D on the production stack |
| W1.5 | **Phone check page** (`/phone-check`): public; measures every scene in every look plus the model download; result to copy or share on WhatsApp | Tests; a run in Chrome; [instructions](../phone-check.md) |

## Speed

| Check | Result |
|---|---|
| First load (shell) | 155.5 of 170 KB, unchanged by W1 |
| 3D engine | 137.9 of 150 KB, unchanged: all W1 code is in the simulator's own lazy files |
| App's offline 3D view | 140.1 of 160 KB (+6 KB for W1) |
| Detailed models, phone bench | 44 of 300 KB |
| **Build machine, software renderer with no graphics chip** | Simple 60 fps everywhere; Standard 17–25 fps; Detailed 10 fps, with models in 2.1 s. **This is the worst case:** a phone's graphics chip is far faster than software rendering |
| **Reference phone (Galaxy A05s / A15 class)** | **Pending.** Someone needs to run `/phone-check` on one over mobile data; I'll add the numbers here and tune if needed |

## Changes from the plan
- **Reduce motion makes changes instant, rather than fades.** Instant is the usual accessibility expectation and the simplest to trust.
- **The first models are built in code, not taken from CC0 libraries.** Poly Haven, Kenney and Quaternius can't be reached from the build workspace. The pipeline takes their models, or an artist's, as soon as someone drops them in.
- **Data saver holds back only Detailed.** The spec said Simple. Data saver is on by default and Standard downloads nothing, so the spec's rule would have hidden the new look from everyone.
- **W1.4 was split into two PRs** (the phone, then the scenarios), to keep each one reviewable.
- **A new effect (smoke)** and **wrong moves that leave marks** were added. Both are needed for the consequences in the spec.

## Gaps we fill and best recommendations

### Gaps against the leaders, filled in this sprint
| Leader's weakness | What we did |
|---|---|
| Interplay and Labster say their simulations don't run on phones | Realistic 3D with auto quality on budget phones, and a page that proves it per phone |
| Labster loads can take minutes | Standard downloads nothing; Detailed adds 44 KB, cached |
| Repair videos (iFixit) show the right way, never the consequence | A wrong screw scorches the board; heat or metal on a swollen battery makes it smoke; the mark stays as evidence |
| Isolated tasks, not a job | A full repair day: booking in, diagnosis, repair, battery safety, handover, each step on a QCTO outcome |
| Hand-made 3D is slow and expensive | A pipeline with licence and size checks, so artist or AI models drop in safely |

### Recommendations for interactivity and ease of use
| Recommendation | Why | When |
|---|---|---|
| Sound: heat pad hum, connector click, screwdriver, a smoke hiss | Half of "feels real" is sound | **W2 (next)** |
| Exploded view of the phone, labelled in four languages | Learn the parts before the repair | W3 |
| Replay against the expert, side by side in 3D | Learners see exactly where they went wrong | W3 |
| An artist's hero phone (glTF) replacing the code-built one | Photographic realism for the demo and marketing | When the artist delivers; no code change needed |
| Drag to pry, twist to unscrew (tap stays) | The real hand motion | W6, after testing with learners |
| Phone check linked from the provider's Academy page | Providers check learners' phones before class | W6 |
| The same depth for the PC, laptop, drone and robot scenes | Every programme gets the flagship treatment | With each programme's content batch |

## Open items for Srini
1. **The reference-phone check:** someone with a Galaxy A05s/A15-class phone opens `/phone-check` on mobile data and sends the result. It takes 10 minutes; see `docs/phone-check.md`.
2. **Muzi's Cellphone Repair expert** to review the five scenarios in HQ → Review queue. Until then they're demo-only.
3. **Optional:** a 3D artist for the hero phone model, following `docs/models.md`.
4. **Still open:** deploying with `./deploy.sh install`, saving the Anthropic key, and the Azure Speech and ReadSpeaker trials for W2.

## Proposed next: W2, sound and voice
Workshop sounds for every scene, voiced customers in the call and counter simulators (English, Afrikaans and isiZulu with Azure Speech; isiXhosa with ReadSpeaker), and read-aloud lessons in a natural voice. The spec comes first for approval.

# Sprint W1: Detailed 3D, with Cellphone Repair as the flagship

Status: **approved 29 Nov 2026** (reference phone: Samsung Galaxy A05s / A15 class) · Owner: Mayura Consultancy Services

## Goal
When Muzi opens a simulator, the first reaction should be "wow, that looks real", **on a budget Android phone**, not only on a laptop.

Two outcomes:
1. **Every 3D scene looks better** at no extra download:
   - realistic materials and lighting, and soft shadows;
   - smooth movement instead of things snapping into place;
   - a camera that flies in and zooms to small parts;
   - effects for heat, sparks and power.
2. **Cellphone Repair becomes the flagship programme**, with a realistic phone you can open and a full repair day across its duty areas: intake, diagnosis, the screen, the battery, quality control and handover.

Decisions already made (Srini, 29 Nov 2026):
- keep the web three.js engine, not Unity;
- CC0 libraries for generic props, AI generators (Meshy, Tripo) for specific items, and a 3D artist for the hero models;
- about **300 KB of models per scene**.

## Where we start
- **Engine** (`web/src/sim/view.ts`, `kit.ts`): scenes are built from boxes, cylinders and spheres, with flat (Lambert) materials and no shadows. State changes snap. Antialiasing is off to protect budget phones. The camera is fixed.
- **A "Detailed" switch already exists.** It swaps shapes for GLB models when a scene has them, but no scene has models yet, so the switch is hidden everywhere.
- **Cellphone Repair** (`phone-bench`): one bench with 11 objects (heat pad, suction cup, spudger, screws, USB meter and so on). The programme has 7 duty areas but **no playable scenario yet**; only Technical Support has them.
- **Every object is also a big button.** This is the 2D view, the accessible alternative to tapping in 3D, and a way for the browser test to play a 3D scene.
- **Size today:** the 3D engine (three.js) is a separate download of about 140 KB compressed, loaded only on simulator pages. The shell stays within its 170 KB budget.

## What market leaders do, and where they fall short
| Leader | What they do well | Weakness for our learners |
|---|---|---|
| **Interplay Learning** (trades, 3D and VR) | Detailed, realistic 3D equipment; training, challenge and assessment modes | Its help pages say simulations won't play on phones, need at least 4 GB of RAM and about 15 Mbps, and Pentium, Atom and Celeron laptops may be too weak |
| **Labster** (science labs in 3D) | Polished scenes and story, with an LMS link | Phones aren't supported, and loading can take up to five minutes |
| **Transfr** (VR job training) | Immersive VR with a guided coach | Needs headsets per learner, and the venue's hardware |
| **Repair tutorials** (iFixit and videos) | Very detailed real-device step-by-step guides | Not a simulation: no consequences, no assessment, no evidence for QCTO |

Most SA learners have a budget Android phone and pay for data, so a leader's realism doesn't reach them.

**Our approach:** desktop-class realism scaled to the device:
- the same scene in three quality levels;
- models capped at 300 KB per scene;
- works offline, with the 2D view always there.

## Gaps we fill and best recommendations
| Gap | Our answer | When |
|---|---|---|
| Realistic 3D doesn't run on phones (Interplay, Labster) | Auto quality: the scene measures the frame rate in its first seconds and picks **Simple**, **Standard** or **Detailed**. The learner can switch. Data saver (on by default) holds back only Detailed, the one that downloads | **In this sprint** |
| Big downloads before you can start (Labster) | Standard needs no download (materials and lighting are code). Detailed adds about 300 KB at most per scene, compressed and cached for offline | **In this sprint** |
| Things snap; it doesn't feel physical | Every state change animates: the screen lifts on the suction cup, the plug pops up, the battery peels out, screws travel to the tray | **In this sprint** |
| Small parts are hard to see and tap on a phone | Zoom to a part: the camera flies to the connector or screw with one tap, and a "back to the bench" button returns. An outline shows what you're holding | **In this sprint** |
| Tutorials show the right way but never the consequence | Real consequences, shown in 3D: a long screw in the wrong hole marks the board; prying without heat cracks the new screen; a swollen battery smokes if punctured | **In this sprint** |
| No end-to-end job, only isolated tasks | A full Cellphone Repair day: job card → diagnosis → repair → quality control → handover, with every step scored against the duty areas | **In this sprint** |
| Hand-made 3D content is expensive and slow | A model pipeline: one command compresses a model and checks its size and licence. CI rejects a scene over budget or a model without a recorded licence | **In this sprint** |
| Hero-quality phone model | **In this sprint:** a detailed phone built in code (rounded body, layered internals, flex cables, screws, board details, live screen), so we don't wait for the artist. **Later:** the artist's model replaces it with no change to scenarios | In this sprint (code-built); artist model when delivered |
| Exploded view to learn the parts | Before the repair, the phone separates into its layers, labelled in four languages | Proposed for W3 (learn mode) |
| Hands and tools that follow your finger (drag to pry, twist to unscrew) | Feels like the real motion; tap stays as the accessible option | Proposed for W6, after testing with real learners |
| AR: put the phone on your own table | Wow for demos and practice at home | W5 (as agreed) |
| Sound: heat pad hum, click of the connector, screwdriver | Part of the feel | W2 (sound and voice) |

## Sub-sprints
| # | What | Done when |
|---|---|---|
| **W1.1** | **Look, for every scene, with no download.**<ul><li>Realistic (PBR) materials: metal, plastic, glass, rubber.</li><li>Studio lighting from a built-in environment, so no image download.</li><li>Soft contact shadows, filmic colour and antialiasing on capable devices.</li><li>**Auto quality** (Simple, Standard, Detailed) from the measured frame rate, with a manual switch. Data saver holds back only Detailed, because Standard downloads nothing.</li><li>A frame-rate readout for testing (`?fps`).</li></ul> | All 6 scenes render in Standard; a budget phone holds about 30 fps or drops to Simple by itself; the 2D view is unchanged; the app's offline 3D view gets the same auto quality; the shell budget is unchanged |
| **W1.2** | **Movement and camera.**<ul><li>State changes animate, with the timing per object set in the scene data.</li><li>The camera flies in when a scenario starts.</li><li>**Zoom to a part**, with an outline on the held tool.</li><li>Effects: heat glow and shimmer, sparks, a puff of smoke, the phone screen booting.</li><li>Effects respect "reduce motion".</li></ul> | Scenario steps play the same as before (tests unchanged); "reduce motion" turns movement into fades |
| **W1.3** | **Model pipeline.**<ul><li>`npm run models` compresses models (meshopt geometry, WebP textures) from `models-src/` into the served folder.</li><li>A manifest records source, licence and author per model.</li><li>A CI check enforces 300 KB per scene and a licence for every model.</li><li>First CC0 models for the phone bench tools (screwdriver, spudger, suction cup, heat mat, tray).</li></ul> | Detailed shows models on the phone bench; a model over budget or without a licence fails CI |
| **W1.4** | **The flagship phone and the repair day.**<ul><li>A detailed, code-built phone: body, screen, frame, battery with pull tabs, flex cables, a board with chips, screws of three lengths.</li><li>The board shows marks for wrong screws.</li><li>The screen shows real states: cracked, lines, black, boot logo, home screen.</li></ul>Five new Cellphone Repair scenarios, data only, each in practice and real-job mode:<ol><li>Intake and job card (desk): record the fault, IMEI, condition, quote and customer consent (POPIA).</li><li>Diagnosis (bench): USB meter current draw, a visual check, decide screen or board.</li><li>Screen replacement (bench): ESD strap, heat, suction, pry, **battery disconnected first**, flex cables, screws back in their own holes, test before closing.</li><li>Swollen battery (bench): don't puncture or bend, adhesive release, a fire-safe bin, disposal record.</li><li>Quality control and handover (counter): test every function with the customer, warranty, payment.</li></ol>Demo-seeded, with two of them as practical assessment tasks | The five scenarios play end to end; consequences show in 3D; **the browser journey also plays the screen replacement**; the content is marked "awaiting SME review" |
| **W1.5** | **Check and report.**<ul><li>A real budget-phone check: frame rate and load time for each scene in each level, over mobile data.</li><li>Screenshots before and after.</li><li>The W1 report with gaps and recommendations.</li></ul> | The report has measured numbers from a real phone |

## Budgets and non-negotiables
- **Shell budget unchanged** (≤170 KB). All new 3D code stays in the simulator's own lazy download.
- **3D engine chunk:** at most +25 KB compressed for W1 (the animation, effects and meshopt decoder). No WebAssembly texture transcoder: KTX2/Basis is about 200 KB, so WebP is used inside the models instead.
- **Models:** ≤300 KB per scene (Detailed only), cached for offline.
- **Frame rate:** about 30 fps on the reference budget phone in Standard. Below that, the scene drops a level by itself.
- **Accessibility:**
  - the 2D object buttons stay for every scenario;
  - "reduce motion" is respected;
  - nothing depends on colour alone (outline plus label).
- **Locked footer**, RLS, POPIA and `/api/v1` are unaffected. The intake scenario teaches POPIA consent for the customer's phone data.
- **Content:** the five scenarios are written by MCS from the programme's duty areas. **They stay marked "awaiting SME review"** until Muzi's Cellphone Repair SME signs them off, the same gate as the AI drafts.

## What Srini needs to provide
1. **The reference budget phone:** agreed, a Samsung Galaxy A05s or A15 class phone. Someone with that phone needs to open the test link and send the readout, about 10 minutes in W1.5.
2. **The 3D artist** (optional for W1): a brief for the hero phone model comes in W1.4, and their model can replace the code-built one later without changing anything else.
3. **Muzi's Cellphone Repair SME** to review the five scenarios: names and email.
4. **Optional:** Meshy or Tripo accounts if you want AI-generated props. CC0 libraries cover W1 without them.

## Honest limits
- **The models.** I can't create artist-quality scanned models here. The flagship phone is built in code: clean and convincing, but stylised rather than photographic. A photoreal phone needs the artist, and the pipeline is ready for it.
- **Phone testing.** I can't test on a physical phone. Auto quality protects slow phones, but the real numbers need the reference phone in W1.5.
- **The new scenarios** follow the programme's duty areas and common repair practice. They still need the SME's sign-off before real learners are assessed on them.

## Proposed order inside W1
W1.1 → W1.2 → W1.3 → W1.4 → W1.5, each as its own PR merged on green CI, with an update after each. W1.1 alone already changes how every scene looks in a demo.

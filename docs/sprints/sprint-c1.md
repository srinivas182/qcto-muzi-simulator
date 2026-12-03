# Sprint C1: a "wow" simulator for every programme

**Why now:** Muzi will judge SimuWork on the simulators. Today only two of the 13 programmes have published simulators in the demo: Technical Support (3 scenarios) and Cellphone Repair (5, the W1 flagship). If Muzi opens any of the other 11, he finds nothing to play. This sprint fixes that before W3. Srini's instruction (3 Dec 2026): simulator content comes first, it must make Muzi say "wow", and I am to continue sprint after sprint without waiting, with a status update at the end of each.

**Decision on Unity (3 Dec 2026):** we do not add a second Unity engine. It would double the authoring for every scenario, and Unity's web builds are 15–40 MB, which is slow or crashes on an A05s/A15. Instead, learners choose how the simulator looks for their connection: **No 3D, Simple, Standard, Detailed or Cinematic**, with a preview and the download size before they switch.

## What market leaders do

| Leader | What they do well | Weaknesses for our learners and providers |
|---|---|---|
| **Transfr** (US, VR) | Over 330 VR simulations in 8 sectors, built with subject experts and mapped to US standards (OSHA, NCCER, ASE, FAA). "Day in the life" simulations for career exploration. Curriculum plans for teachers. | It needs a **managed VR headset**, and its simulations can't be opened through an LMS. It is US-only, with no IT, cellphone or contact-centre trades and no South African languages. |
| **Interplay Learning SkillMill** (US, 3D and VR) | Field-like 3D troubleshooting simulations, expert videos, knowledge checks and LMS integration, for HVAC, electrical and plumbing. | Its own FAQ says the **simulations will not play on phones**. It is US trades only, with no QCTO mapping and no offline mode. |
| **Labster** (science labs) | Polished 3D labs, a story and a guide character, and a quiz in the flow. | Laptop-first and data-heavy. It covers science, not occupations. |
| **Immersive Labs / TryHackMe** (cyber) | Real terminals, hands-on SOC and incident labs. | Cyber only. They need a laptop and a good connection, and are priced in dollars per seat. |
| **Mursion / Bodyswaps** (soft skills) | Voiced characters and practice of difficult conversations. | No technical tasks. They need a headset or a good connection, and use English or US voices. |

**Common gaps we fill:**
- One platform for all 13 Services SETA programmes, mapped to QCTO outcomes.
- It runs on a budget Android phone, works offline, and has four South African languages with natural voices.
- Mistakes have visible consequences, and every run is scored against outcomes, with the assessor seeing every move.

## Gaps we fill and best recommendations

| Gap against the leaders | What we add | When |
|---|---|---|
| Leaders show nothing for most of our 13 programmes | **At least two published simulators for every programme**: one hands-on scenario (3D bench or desktop) and one voiced conversation, each mapped to real outcomes, with variants so runs differ | **In this sprint** |
| Heavy downloads, no choice | **Choose your look with a preview**: No 3D (step cards, works on anything), Simple, Standard, Detailed and a new **Cinematic** look for Wi-Fi (more lights, depth of field, richer materials). Each shows a thumbnail and the extra download size | **In this sprint** |
| Evaluators must enrol to see anything | **Simulator gallery**: every programme's simulators in one place, playable in practice mode by HQ, provider admins and the prospect demo account, with no enrolment | **In this sprint** |
| Bench scenes from Sprint 6 are plain next to the phone bench | **Laptop bench, robot cell and drone bench rebuilt to W1 quality**: layered parts you open in order, tools that show in the hand, consequences that leave marks (sparks, smoke, alarms) | **In this sprint** |
| Systems Support has no hands-on scene | **New 3D server room**: rack, server with hot-swap disks, switch, patch panel, UPS, labelled cables and status lights | **In this sprint** |
| Data Analytics and Systems Development have no workplace scene | **New analyst desk** (clean a data set, pick the right chart, catch a POPIA leak) and **developer desk** (read a failing test, fix the bug, review a pull request). Both are light 2D desks | **In this sprint** (a full code editor stays in Sprint 11) |
| Drone flight is not simulated | Pre-flight planning on a map card (airspace, weather, people) as a desk step. Real stick flying | Planning **in this sprint**; flying proposed for Sprint 11 |
| Physics (cables that hang, parts that drop) | Animated motion only, no physics engine | Proposed for W6 polish |
| Expert-quality content needs SME sign-off | Every new scenario is written by MCS from the programme's duty areas and published for the demo **without** an expert review on record, like the Cellphone Repair flagship. Muzi's SMEs sign off in HQ | Sign-off by 🧑 Muzi's SMEs |

## Sub-sprints

| # | What | Done when |
|---|---|---|
| **C1.1** | **Looks and gallery:**<ul><li>the look switch gains No 3D and Cinematic;</li><li>preview thumbnails with download sizes;</li><li>the Simulator gallery (HQ, provider admin, demo) lists all 13 programmes and plays any published simulator in practice.</li></ul> | All five looks work and are tested; the gallery opens every published simulator; the shell budget holds |
| **C1.2** | **Systems Support:**<ul><li>the new 3D **server room**;</li><li>SS-S01: replace a failed RAID disk under a change request, verify the rebuild, update the asset register;</li><li>SS-S02: a voiced outage call, where you triage, keep the user informed and escalate.</li></ul> | Both published in the demo; an expert run scores 100; the dangerous steps are critical |
| **C1.3** | **Laptop and PC Repair:**<ul><li>laptop bench rebuilt (layers, battery disconnect, thermal paste, fan);</li><li>LPR-S01: an overheating laptop, where you clean the fan and replace the paste, with a variant for a failed fan;</li><li>LPR-S02: upgrade to an SSD with the customer's data backed up first;</li><li>LPR-S03: intake at the counter, voiced.</li></ul> | As above |
| **C1.4** | **Robotics:**<ul><li>robot cell rebuilt (light curtain, LOTO station, teach pendant, sensor);</li><li>ROB-S01: lock out, tag out and replace the worn gripper, with a variant for a misaligned sensor;</li><li>ROB-S02: a near miss reported to the supervisor, voiced.</li></ul> | As above |
| **C1.5** | **Drone Piloting and Repairs:**<ul><li>drone bench rebuilt (props, motors, gimbal, LiPo in a fire-safe bag, compass);</li><li>DRN-S01: pre-flight inspection, finding a swollen LiPo and a chipped prop;</li><li>DRN-S02: a planning call with a farm client about airspace, permission and privacy, voiced.</li></ul> | As above |
| **C1.6** | **The desk programmes:**<ul><li>Data Analytics (new analyst desk);</li><li>Systems Development (new developer desk);</li><li>Cybersecurity Defender (SOC desk: phishing and brute force, with evidence kept);</li><li>BPO and Contact Centre (agent desk and an angry caller);</li><li>End User Computing Intermediate and Advanced (office desk: mail merge, formulas, sharing permissions);</li><li>Technopreneur (pricing and break-even on a desk, then a voiced pitch to a funder).</li></ul> | Two or more published per programme; each expert run scores 100 |
| **C1.7** | **Check and report:**<ul><li>the browser journey plays one simulator per programme from the gallery;</li><li>the per-programme table of what is published;</li><li>the C1 report with gaps and recommendations.</li></ul> | Report merged; demo docs updated |

## Budgets and non-negotiables
- **First load stays under 170 KB gzip.** Scenes, looks and the gallery's player are lazy-loaded.
- **Each scene's 3D models stay under 300 KB.** Cinematic only reuses them with heavier lighting, so it adds no models.
- **The No 3D look downloads nothing extra**, so it is the safe choice on a weak signal.
- **Content honesty:** scenarios say plainly in HQ that they await SME sign-off. Nothing is marked "expert reviewed" unless a named SME did it.
- Locked footer, RLS, POPIA and `/api/v1` are unchanged. The gallery uses the existing preview permission and never shows learner data.

## Honest limits
- **I write the scenarios from the programme guide and common workplace practice. I am not a subject expert.** Muzi's SMEs must review them before real learners are assessed.
- **The 3D models are procedural**, built in code like the phone bench's tools. A 3D artist would make them richer, and the model pipeline is ready for that.
- **I can't watch them on a real phone.** I measure frame times in a software renderer. The A05s/A15 check on the phone check page is still needed from Srini.

## Order
C1.1 → C1.2 → C1.3 → C1.4 → C1.5 → C1.6 → C1.7. Each is its own PR, merged on green CI, with a status update at the end of the sprint. Then W3, Sprint 8, Sprint 9, W4, Sprint 10, Sprint 11, W5, W6, and Sprint 12 (iPhone last).

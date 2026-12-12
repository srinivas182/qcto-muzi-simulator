# Sprint B2: Rebuild a programme from a unit-standard curriculum (start fresh, videos when ready)

**Asked for (Srini, 12 Dec 2026):** "Let's pick the first programme, Technical Support: erase all programme content and make sure we add content fully as per the QCTO curriculum."

## The problems found
1. **Publishing a new version carried all old content over** and linked it by outcome code. TS-1.1 in the new curriculum would have picked up the old TS-1.1 lesson, which means something else.
2. **The import capped a curriculum at 12 modules and 20 outcomes per module.** SAQA 78964 has 14 core units plus a 30-credit specialisation (18 units with the PC hardware one), and each unit standard should be its own module.
3. **Generating made a presenter video for every lesson at once.** For about 70 lessons that's about 50 minutes of paid video, before an expert has checked a single script.

## What market leaders do
- **Moodle and TalentLMS:** copy a course and delete what you don't want, by hand. There's no link to the curriculum, and old learner records are easy to lose.
- **Articulate Rise, iSpring:** build course by course; a qualification is up to you to assemble.
- **SAQA/QCTO-focused LMSs (e.g. SkillsMapper, Lumina):** map unit standards to content, but don't generate it.

## What we build
- **"Start fresh"** on the import, a tick-box shown before publishing. The new version starts **empty**. Today's lessons, simulators and assessments stay on the retired old version, with the cohorts and learner records that use it (nothing is deleted, so QCTO and SETA audits keep their evidence). Without the tick, the import works as before (content carries over by code).
- **Unit-standard curricula:**
  - up to **30 modules** and **25 outcomes** each;
  - the AI is told to make **one module per unit standard**, titled "US 14919: Resolve computer user's problems", with its specific outcomes as outcomes;
  - a longer answer allowed for big curricula.
- **"Make presenter videos now"** on Generate, **off by default**. Lessons are drafted with their scripts; the expert reviews the script, then you make each video in Studio, so you never pay for a video whose script then changes. Ticked, it shows about how many minutes of video it will make.

## Gaps we fill and best recommendations
| Gap | Status |
|---|---|
| Rebuild a programme cleanly without losing learner records | **Done (B2)** |
| Unit-standard qualifications, one module per unit | **Done (B2)** |
| Pay for videos only after the script is reviewed | **Done (B2)** |
| "Make videos for all reviewed lessons" in one click | Proposed |
| Show credits per module and the total against the qualification's 163 | Proposed |

## Checks
- `test_b2_a_fresh_import_of_a_unit_standard_curriculum_starts_empty_and_videos_wait_until_asked` covers:
  - 18 modules, and the prompt asks for one module per unit standard;
  - after publishing, the new version has no content and the old version still has its content;
  - every outcome shows as missing;
  - Generate with videos off.
- API: 373 tests passed; PHPStan and Pint clean. Web: 218 tests passed; lint, typecheck and build clean. First load is 163.3 KB.

# Sprint C6c — curriculum crosswalk: content comes across, links are confirmed

Part of `programme-technical-support.md` (C6). Raised on 13 Dec 2026, when production showed Technical Support's published
version (the imported 18-module, 60-outcome QCTO curriculum) holding **no simulators or lessons**. Srini approved the
recommended fix and asked that the next programme's import be "streamlined correctly".

## What went wrong

1. **The same codes meant two things.** The curriculum import numbered outcomes `{prefix}-{module}.{n}` (`TS-1.1`). That is
   the scheme the Workplace Practical Expectations guide's 24 outcomes already use, and the simulators are tagged with it.
   Coverage is kept per programme and code, so the old "TS-1.1 linked" rows showed against the curriculum's different
   TS-1.1: readiness was overstated.
2. **"Start fresh" (B2) left everything behind.**
   - To avoid matching by code, a fresh import published an empty version. The content stayed on the retired version.
   - There was no step to bring it across, and nothing warned that the live programme was now empty.
   - The website Try pages, the HQ gallery and any new class got nothing.
   - Learners already enrolled were unaffected; they stay on their version.

## Leaders, and their weaknesses

- **LMS outcome mapping (Moodle competencies, Canvas outcomes):**
  - Strengths: links between frameworks exist.
  - Weaknesses: the links are typed in by hand, one at a time. Nothing proposes them, and a framework change silently
    breaks the old links.
- **Curriculum-mapping tools (e.g. Coursetune, curriculum maps in SMS products):**
  - Strengths: good matrices.
  - Weaknesses: separate from the content, so a map can say "covered" while learners see nothing.

## What we build

1. **Distinct codes.** A curriculum import numbers its outcomes by module: `TS-M1.1`, `TS-M2.3`. They never collide with
   the workplace-outcome codes (`TS-1.1`).
2. **Content always comes across.** Publishing any new version copies every simulator, lesson and assessment task that is
   not already there.
   - Links to outcomes that exist in the new version are kept.
   - The others are kept as **source outcomes** on the copy: the codes it was tagged with before. Nothing is lost.
   - The "Start fresh" tick is removed. Anything that no longer fits is retired from the Content tab, one by one, as before.
3. **The crosswalk (HQ → Programme → Coverage).**
   - For each earlier outcome the content carries, the AI proposes which curriculum outcomes it serves, with a one-line
     reason. Only outcome statements are sent, never learner data.
   - An expert (`content.review`) confirms or rejects each link, or adds one by hand. Nothing counts until an expert's own
     click confirms it.
   - Confirming links every simulator and lesson carrying that earlier outcome to the curriculum outcome, and the coverage
     map updates. Rejecting removes only the links that came from it.
4. **Content waves follow the crosswalk.** `content:wave1` loads into a curriculum version too: links come through
   confirmed crosswalk entries, and the original codes are kept as source outcomes. Before, it stopped with "Link only
   outcomes of this programme version".
5. **Repair for production.** `programmes:carry-across technical-support`:
   - renumbers the imported curriculum's outcomes to `TS-M…`, only while nothing links to them yet;
   - copies the content across from the last version that had it;
   - shows what it did.
   It is idempotent. Then `content:wave1` adds TS-S28 to TS-S33.

## Tests

- API:
  - an import numbers by module;
  - publishing carries content and source outcomes across;
  - the AI proposal is stored as proposed (with the AI faked);
  - only an expert confirms, and confirming links activities and coverage;
  - rejecting removes only its own links;
  - the content wave loads into a curriculum version;
  - the repair command renumbers, carries across and is idempotent.
- Web: the crosswalk panel (propose, confirm, reject, add).

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| A new curriculum version can go live empty | Content always comes across; links wait for an expert | **This sprint** |
| One code, two meanings | Curriculum outcomes numbered by module (`M`) | **This sprint** |
| Mapping typed by hand | AI proposes, expert confirms, with the reason shown | **This sprint** |
| Map says covered, learners see nothing | Coverage comes from the actual links of live content | **This sprint** |
| Publishing without seeing what changes | A "what learners will see" check before publishing a version | Later |
| Gaps found but not filled | From an uncovered outcome, draft a lesson or simulator in the studio | Later |

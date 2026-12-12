# Sprint C6 — close-out of Technical Support

Part of `programme-technical-support.md` (approved 12 Dec 2026). Built as four small PRs:

| Part | What | Depends on |
|---|---|---|
| **C6a** | Website preview levels: HQ picks validated simulators per family; no-sign-up previews on the academy's Try page; locked cards for the rest | V1 (validation) |
| **C6b** | Free sign-up level: 2 more per family, saved progress, the sign-up is a lead for the academy | C6a |
| **C6c** | Curriculum coverage (18 modules, 60 outcomes) in the coverage map; the final practical assessment from the five families | — |
| **C6d** | A presenter intro per module, a full run-through (budget phone and web), and a demo account for Muzi | C6a–c |

## Leaders, and their weaknesses

- **TestOut and CompTIA CertMaster:**
  - Strengths: a free demo lab per course.
  - Weaknesses: the demo is one fixed lab, desktop-only, and needs an account before anything plays.
- **Coursera and Udemy previews:**
  - Strengths: a free first lesson, with a clear "enrol to continue".
  - Weaknesses: the previews are videos, not practice, and they are chosen by marketing, not checked by an expert.
- **Contact-centre simulator vendors:**
  - Strengths: realistic calls.
  - Weaknesses: demos only by booking a sales call.

## C6a — website preview levels (this PR)

1. **HQ chooses, per simulator, its website level** in the simulator gallery (on the simulator's page):
   - **No sign-up:** anyone can play it in practice mode. Nothing is saved.
   - **Free sign-up:** shown on the website now as "Free with sign-up". It becomes playable in C6b.
   - **Enrolled only** (the default).
   - Only a simulator an expert has **validated** (V1) can be offered.
   - Per skill family, at most **1** no-sign-up and **2** free sign-up simulators. That keeps the paid programme
     worth enrolling for.
   - Every change is audited (`simulators.preview`).
2. **The choice is kept per programme by simulator code**, so it survives new programme versions. If a simulator
   changes after it was validated, it drops off the website by itself until it is validated again.
3. **The academy's Try page** (`/try/<programme>`), under the guided taster:
   - "More jobs to try", grouped by skill family.
   - No-sign-up jobs have **Try it** and play in the same page.
   - Others show a short preview (title, one line, minutes) with **Free with sign-up** or **Enrol to unlock**, which
     leads to the programme's application.
   - Nothing about the visitor is stored, as before.
4. **The platform landing page** (julocodesimulators.com) shows how many jobs can be tried free for each programme.

### Tests

- API:
  - only validated simulators can be offered;
  - the per-family limits hold;
  - the level is kept across a new content version, but hidden from the public once the simulator is no longer
    validated;
  - the public catalogue never includes an "enrolled only" job's steps;
  - playing a job that is not offered without sign-up is refused;
  - the change is audited.
- Web: the HQ level picker, and the Try page catalogue (play an open job; locked cards link to apply).

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Demos need an account or a sales call | One job per family playable with no sign-up, on a phone | **C6a** |
| Previews picked by marketing | Only expert-validated simulators can be offered | **C6a** |
| One fixed demo | A preview per skill family, so a visitor sees the range | **C6a** |
| Previews give nothing back to the provider | A free sign-up with saved progress, as a lead for the academy | C6b |
| No proof the course covers the curriculum | Coverage of all 60 imported outcomes in the coverage map | C6c |
| A cold start to each module | A short presenter intro per module | C6d |
| Sales demos show a different product from the real one | A demo account on the live platform for Muzi | C6d |

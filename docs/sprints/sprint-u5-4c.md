# Sprint U5-4c: Expert reviewer: review mode (preview R1)

## Spec and report

**What leaders do.**
- Articulate Review 360 and Rise "Review" let stakeholders comment on a published course in place.
- 360Learning has reactions on each section.

**Their weaknesses for QCTO experts:**
- Comments float free: they are not tied to the topic, the step and its outcome.
- There is no sign-off by the subject matter expert (SME) per topic.
- Reviewers can't see whether their earlier notes were fixed.

**Built:**
- **Review mode** is a switch on Me, or a link with `?review=1`, kept on this device. Trainers and experts test the live course as learners.
- **On every lesson, simulator and quiz step:**
  - A banner: "Review mode: you see exactly what learners see. Your comments go to HQ, not to learners", plus "n of m topics reviewed".
  - **Give feedback on this step:** one tap (Looks right, Needs a change, Wrong / unsafe). Words highlighted on the page come along as the quote; a comment can be added; Send to HQ.
  - **Earlier on this topic:** your notes, each marked Fixed or With HQ.
  - **Sign off topic n:** which steps you gave feedback on, and "I've reviewed this topic". It is signed off by the expert themselves, never on their behalf.
  - **Layout:** on wide screens the panel sits beside the step and the page makes room for it. On smaller screens it opens with one tap, as a sheet.
- **API:** `GET /learn/enrolments/{e}/feedback` returns my notes (with fixed or not) and the topics I signed off. A sign-off is the expert's own note on the step `topic:n`.

**Not in this sprint:** photo and voice notes (proposed).

**Screen:** `assets/U5-4c-R1-preview-vs-built.png`.

## Gaps we fill and best recommendations

| Gap against the leaders | What we do | When |
|---|---|---|
| Free-floating comments | Feedback on the exact step, with the quote | In this sprint |
| No sign-off per topic | The expert signs off each topic | In this sprint |
| Reviewers can't see what was fixed | Fixed / With HQ on each earlier note | In this sprint |
| Photo or voice note | Attach a photo or a short voice note | Proposed |
| Sign-offs on HQ readiness | Show the expert sign-offs in the Reviewed column | Proposed |

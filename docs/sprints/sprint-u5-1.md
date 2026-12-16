# Sprint U5-1: Learner home matches approved preview L1

**Why:** On 16 Dec 2026 Srini reported that the live screens did not match the approved v3 previews. We had added the new features to the old layouts instead of rebuilding the screens. U5 rebuilds each screen to its preview and checks it against the preview before merging.

## Spec and report

**What leaders do.** Duolingo, Coursera, Udemy and LinkedIn Learning put one big "Continue" button above everything else and show a daily goal next to it. Duolingo and Khan Academy also show progress by skill.

**Their weaknesses for our learners:**
- Progress is shown as a percentage of the course, not by the work outcome.
- Nothing points to the next assessment.
- A practical job looks the same as a video.

**Built (preview L1):**
- **Continue card.** On the left: the programme panel, class, facilitator and % done. On the right: "Topic n · title", the next step with its time, and the topic's step pills (Lesson, Guided, Practice, Real job, Quiz; done ✓, current ●). It has one Continue button and a Course outline button.
- **New challenge** sits next to **Coming up**. Coming up shows the mid-course or final assessment once it is open, then the next steps, with locked steps marked. When there is no challenge, Coming up takes the full width.
- **My courses** shows each course as a ring with its class and the days left.
- **Today's goal** is counted in minutes against a 15-minute goal. It shows a streak message and Monday-to-Sunday day pills. The API now returns `today.minutes`, `goal_minutes` and `week`.
- **My skills** groups outcomes as Can do, Practise and Needs help, shows "n of m outcomes", and has a "Practise my weakest skill" button.
- **Skills passport** shows the badges as a strip.

**Side by side (preview on the left, built on the right):** `docs/sprints/assets/U5-1-L1-preview-vs-built.png`

## Gaps we fill and best recommendations

| Gap against the leaders | What we do | When |
|---|---|---|
| Progress shown only as a course percentage | Skills by outcome, plus a weakest-skill practice button | In this sprint |
| No signpost to the assessment | Mid-course and final assessments appear in Coming up when they open | In this sprint |
| Daily goal counts lessons, not time | A minutes goal with week day pills | In this sprint |
| Facilitator messages are separate from the learner home | Show the latest facilitator message in Coming up | Proposed (U5-2, needs the message feed) |
| Top bar | Streak chip and bell in the top bar; "My courses" and "My skills" labels | Proposed (U5-1b, together with phone L2) |

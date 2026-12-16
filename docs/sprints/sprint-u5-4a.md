# Sprint U5-4a: Learner report: simulator attempts and assessments (previews T2, T3)

## Spec and report

**What leaders do.**
- Moodle and Canvas gradebooks show the attempts of a quiz.
- SimuLab-style simulators export a CSV of runs.
- TalentLMS shows course progress.

**Their weaknesses for QCTO practicals:**
- No single view of every practical try: the job, the time against its limit, the marks per criterion, and replay.
- The assessment report hides which questions were on each fresh paper and what the learner answered.

**Built:**
- **Learner report page** with three tabs (Simulators, Assessments, Progress), breadcrumbs, filters (mode, topic), PDF and Excel.
- **Simulators (T2):**
  - Six totals: attempts, scenarios seen, real jobs passed, best and average, time in simulators, consolidated mark.
  - Every try: date, topic, mode and level, job, time against the limit (with "auto" when it ran out), right first time per outcome, total, result (Pass, Practice, Not yet, Critical), and replay for assessors.
  - Consolidated by topic: tries, best, average, trend (first → best), level reached.
  - Weak criteria across all tries.
- **Assessments (T3):**
  - Mid-course and final side by side, with every try: paper reference (MID-7F2A), questions right, real job and its mark, time against the limit, score.
  - A badge with the best score and the try it passed on, or when the next try opens.
  - Open a try to see each question, its topic or outcome, the answer, right or wrong (and the right answer), the score by topic, Part B, and the consolidated verdict.
- **API:**
  - Part A answers are now kept (`course_assessments.answers`, new column).
  - New endpoint `GET /enrolments/{e}/course-assessments/{a}` for staff with the reports permission.
  - Attempt reports gain `weak`, per-topic `avg_job`, `first_job` and `level`, and `critical` per try.
  - The summary gains `paper` and `question_count`.

**Not in this sprint:**
- PoE pack export: the review pack covers it today; a per-learner PoE download is proposed.
- Per-question time: not recorded yet.
- The "guided" count: guided runs are not stored as attempts.

**Screens:**
- `assets/U5-4a-T2-preview-vs-built.png`
- `assets/U5-4a-T3-preview-vs-built.png`

## Gaps we fill and best recommendations

| Gap against the leaders | What we do | When |
|---|---|---|
| Practical tries scattered | Every try with job, time, marks by outcome and replay | In this sprint |
| Fresh papers are opaque | Each try's paper, answers and score by topic | In this sprint |
| Consolidation by hand | Best real job per topic averaged, with trend and level | In this sprint |
| PoE pack per learner | One-click PoE zip for SETA/QCTO | Proposed |
| Time per question | Record the time per question in Part A | Proposed |

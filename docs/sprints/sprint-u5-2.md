# Sprint U5-2: Training provider home matches preview T1, plus the short top bar

## Spec and report

**What leaders do.**
- Docebo, TalentLMS and Moodle Workplace open on a manager dashboard: headline numbers, then charts and lists.
- Canvas shows a to-do list of items to grade.

**Their weaknesses for our providers:**
- Numbers sit apart from actions. You see "12 at risk", then hunt for who those learners are and what to do about them.
- Nothing shows who is in a practical right now, or whether a safety step was failed.
- The menus are long, with 20+ items in a sidebar.

**Built (preview T1):**
- **Short top bar** for staff and HQ: the five everyday pages (a provider sees Home, Classes, Learners, Reports, Seats). Everything else sits under **All menus**, grouped as before. People with six pages or fewer see them all. The old sidebar is gone.
- **Header:** greeting, **+ Add learners** (opens the add form), and **Build a report**.
- **Headline numbers:** active this week out of all learners, real jobs passed (and this week), average mid-course mark against the 70% pass mark, ready for the final, seats used.
- **Needs you today, per learner, most urgent first.** Each row has a one-click fix:
  - **Safety:** a real job failed on a critical step. **Replay** opens the run (assessors) or the learner report.
  - **Stuck:** 4+ practice tries this week, best still under 50. **Assign help** sends a short message to the learner's bell and Coming up.
  - **Retake:** a failed mid-course or final, with the date the retake opens. **View** opens the learner's tries and marks.
  - **Inactive:** quiet learners. **Nudge** sends the reminder.
  - Registers, judgements, workplace days and seats show as before.
- **Live now:** learner, what they are doing, time left (real job or assessment), and status (on track, almost out of time, in exam, practising, reading).
- **My classes table:** progress, real jobs passed, mid-course average, finals passed, and an Open button.
- **API:** `GET /staff/today` gains `board` (new `App\Staff\ProviderBoard`). Live names are now shown as "Sipho M.". Data is scoped to the person's classes (or the whole academy for managers) and to the academy (RLS), and nothing is sent to AI.

**Screen:** `assets/U5-2-T1-preview-vs-built.png` (preview on the left, built on the right).

## Gaps we fill and best recommendations

| Gap against the leaders | What we do | When |
|---|---|---|
| Numbers without the people behind them | Needs you today names each learner, with a one-click fix | In this sprint |
| No view of practicals in progress | Live now, with time left and status | In this sprint |
| Long sidebars | Five-item top bar, the rest under All menus | In this sprint |
| Expert feedback on content (preview row "Feedback") | Comes from HQ reviews; show reviewer notes to providers once reviews start | Proposed (after U5-4) |
| "Hints used" status in Live now | Needs the simulator to report hints while a run is in progress | Proposed |

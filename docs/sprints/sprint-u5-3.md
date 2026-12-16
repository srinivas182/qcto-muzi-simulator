# Sprint U5-3: HQ Programmes = readiness table (preview H1)

## Spec and report

**What leaders do.**
- Articulate Rise, Docebo and 360Learning list courses as cards, with a separate analytics page.
- Coursera's partner portal shows content health per course.

**Their weaknesses for HQ:**
- None shows, per topic, which parts a practical course is still missing (lesson, video, simulators at every level, quiz, review).
- Generating the missing content is a manual job per item.
- Costs are not shown before AI runs.

**Built (preview H1):**
- **Programmes page = the readiness table.** Each programme shows:
  - its status: Live, Building, In review, Paused or Needs curriculum
  - topics ready, with a bar
  - lessons, videos, simulators in all three modes
  - pools of 6+ scenarios, quizzes
  - the assessment bank (30 questions per topic)
  - open reviews
  - **Generate missing (n)**, or Open
- **Topic grid** for the chosen programme: lesson, video, guided, practice and real-job pool sizes, quiz, and reviewed (validated, or the number of comments). Any square opens that topic's editor (`?tab=topics&topic=n`).
- **Generate missing panel:** what will be made, how many items, the cost in rand, and this month's AI spend against the budget (the budget is edited here). Videos stay a per-lesson button, with the HeyGen balance checked first.
- **+ New programme:** name and short code (`POST /platform/programmes`, audited), then straight to import. Example: Cyber Security Analyst.
- **Import curriculum** button.
- The **Readiness** menu item is gone: `/hq/readiness` now opens Programmes.
- **HQ top bar:** Programmes, Providers, Packages, Reviews, Integrations, and All menus. Staff and HQ pages are now up to 1440 px wide.
- **API:** `GET /platform/readiness` gains a status and totals per programme, and videos, guided, practice, job, bank, validated and comments per topic.

**Screen:** `assets/U5-3-H1-preview-vs-built.png`.

## Gaps we fill and best recommendations

| Gap against the leaders | What we do | When |
|---|---|---|
| Content gaps hidden per course | Per-topic grid of every content type and its review | In this sprint |
| Manual production | Generate missing for a programme or a topic, with the cost first | In this sprint |
| No budget guard | Monthly AI budget beside the button | In this sprint |
| Count of open reviews in the top bar ("Reviews 4") | Add a badge from the review queue | Proposed (U5-4) |
| HeyGen balance in the panel | Shown on "Make video" for each lesson; add a summary here | Proposed |

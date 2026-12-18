# Sprint U6-4: One plan with the full cost (report)

Part of U6 (`sprint-u6.md`). Srini: "if I pay xyz fee for AI, and ABC for videos (when you select presenter video)".

## What leaders do, and their weaknesses
- **AI course tools (Synthesia, HeyGen, Rise AI):** they charge per seat or per credit.
  - **Weakness:** none of them shows, before you start, what a whole programme will cost in AI and in video minutes, side by side, against a monthly budget.

## Built
- **The plan and its cost card** on Build a programme, right after the Pack check.
  - **What the build makes:** lessons, about how many simulator jobs (two per outcome when the programme has its own material), about how many questions, and the mid and final drawn from them.
  - **Where it comes from:** the programme's own material, or its QCTO outcomes when it has no pack.
  - **The AI cost in rand,** with what is left of this month's AI budget.
  - **Presenter videos, separately and only when ticked:** the minutes, the cost in rand (once `HEYGEN_USD_PER_MINUTE` is set in `.env`; otherwise minutes only), and the HeyGen balance.
  - **When items go live:** "as each item is made, with the experts reviewing afterwards" or "after the experts' review". This is the programme's go-live setting, HQ admins only.
  - **One button:** "Build all · ≈ R…", the AI and video total. It follows the same budget check, and the build can be paused or stopped (U6-0).
- **API:** `GET /platform/programmes/{p}/plan`.
- **Prices:** the AI prices, the rand rate and the video price per minute are set in `deploy/env.production.example`. They are estimates; the real charges come from the providers.
- **Tests:** API `test_u6_4_…`; web `packImport.test` (U6-4).

## Gaps we fill and best recommendations

| Gap | What we do | When |
|---|---|---|
| Unknown total cost before a build | AI and video costs shown apart, then the total | In this sprint |
| Videos bought by surprise | Videos are off unless ticked; the balance is shown | In this sprint |
| Go-live choice hidden in settings | Chosen on the plan | In this sprint |
| Estimate against actual | A report of each programme's estimate against what it actually cost | Proposed |

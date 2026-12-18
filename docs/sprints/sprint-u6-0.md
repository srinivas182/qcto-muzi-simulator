# Sprint U6-0: Builds you can trust (report)

Part of U6 ("Import to course, the best it can be", `sprint-u6.md`). On 16 Dec, HQ could not tell whether a build was
running. A deploy broke the build partway, there was no way to stop it, and a failure left no trace.

## What leaders do, and their weaknesses
- **Rise AI, Coursebox and Mindsmith:** generate in one go, in the browser.
  - **Weaknesses:** if you close the tab or the job fails, you start again. There is no running cost.
- **Cloud batch tools (AWS Batch and similar):** pause, retry and show the reasons.
  - **Weakness:** they are built for engineers, not for a training manager.

## Built
- **One runner per programme instead of a fixed chain of jobs.** It makes the next item, then queues itself again.
  - A lock means only one runner works on a programme at a time.
  - An item that a restart interrupted is taken again.
- **Pause, Resume and Stop:** `POST /platform/programmes/{p}/build/{pause|resume|stop}` (content.author, audited).
  - Pause lets the item being made finish, then waits.
  - Stop skips what is not made yet. Everything already made stays.
- **Survives a deploy:** a watchdog runs every minute (`ReviveProgrammeBuilds`). A running build that has not moved for
  3 minutes, and whose runner lock has expired, is started again.
- **Retries with reasons:**
  - A failed item is tried once more, at the end of the list.
  - Then it is recorded with a reason HQ can act on, such as "The AI service did not answer (HTTP 529)" or "The AI
    service was busy". The AI's text and learner data never appear in a reason.
- **Budget before every item:** when the monthly AI budget is used up, the build pauses itself and says so. Raise the
  budget, then Resume.
- **Live counter:** "39 of 102 · R39.80 spent of about R106.40". It appears on the Generate panel, on the Launch card and
  on Build a programme; all three read the same data, so they always agree.
- **Tests:** API `test_u6_0_*` (pause, resume, stop, retry, reasons, budget, watchdog, permission, audit); web
  `readiness.test` (U6-0).

Screen: `assets/U6-0-build-controls.png`.

## Gaps we fill and best recommendations

| Gap | What we do | When |
|---|---|---|
| A deploy or crash broke the build | Runner lock plus watchdog: the build picks up where it stopped | In this sprint |
| No way to stop spending | Pause, Resume and Stop, with what has been spent so far | In this sprint |
| Silent failures | Retried once, then the reason is shown | In this sprint |
| Running past the budget | Budget checked before every item; the build pauses itself | In this sprint |
| Several programmes at once | One worker takes turns between them; a second worker for builds | Proposed |
| An email when a build finishes or pauses | Notify the HQ person who started it | Proposed |

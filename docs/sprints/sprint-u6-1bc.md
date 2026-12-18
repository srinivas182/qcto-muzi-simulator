# Sprint U6-1b and U6-1c: Network, Windows and coding practicals become real engine and workbench jobs (report)

Part of U6 (`sprint-u6.md`), after U6-1a. Muzi is most interested in Technical Support: computers, networking and IT,
with many detailed simulators, from fixing issues to debugging to building a network.

## What leaders do, and their weaknesses
- **Cisco Packet Tracer and NetAcad labs:** good network practice.
  - **Weaknesses:** the labs are fixed and the same for every learner; there is no link to the provider's workbook; the
    author has to set up each lab.
- **CodeHS, Replit Teams and HackerRank:** auto-checked coding.
  - **Weakness:** the tasks are a generic bank, not the class's own exercises.

## Built
- **U6-1b, engine jobs from practicals.** A class task of kind network, windows or network-build becomes a job in its
  engine: the command prompt (`net-cli`), the Windows desk (`win-desk`) or the network builder (`net-build`).
  - **The AI does two things only:** it picks the 2–4 faults the practical trains, and it writes the user's ticket in the
    class's words.
  - **The server draws 8 cases with fresh random seeds.** Every case is a different office or PC: names, addresses,
    devices.
  - **Each fault's answers come from `database/data/engine-answers.json`.** The new CI test `engine-answers.test.ts`
    proves, for 40 seeds per fault (and every level for network building), that the answers depend only on the fault,
    and keeps the table in step with the engines.
  - **The job names its page** ("From class").
  - **The AI cannot invent faults.** A fault that is not in the engine's list is dropped.
- **U6-1c, workbench jobs from coding practicals.** A class task of kind code becomes a workbench job in the language of
  the programme's published coding job.
  - **The code runner proves it**, the same way as AI fresh practice: the solution's results become the expected values,
    the solution passes every check, and the starting code fails one.
  - **Every attempt can be different:** fresh practice jobs (PracticeJobs) give each learner new jobs aimed at their own
    mistakes.
  - **Fallback:** without a coding job to copy the language from, or without a runner, the task is made as a desk job.
- **Scenario drafts keep the engine data** (`net`, `win`, `netbuild`, `soc`, `biz`, `safety`, `shift`) when they are
  saved in the studio. Before, they were dropped.
- **Tests:** API `test_u6_1b_…` and `test_u6_1c_…`; web `engine-answers.test.ts`.

## Gaps we fill and best recommendations

| Gap | What we do | When |
|---|---|---|
| Fixed labs that repeat | 8 random offices or PCs per job; answers proven per fault | In this sprint |
| Labs not tied to class | Faults chosen from the class practical, ticket written in the class's words, page named | In this sprint |
| Coding tasks from a generic bank | Jobs from the workbook's own exercises, proven by the runner | In this sprint |
| A new seed on every single attempt | The device draws a new seed each run (answers do not change with the seed) | Proposed |
| Log investigation (SOC) and Windows Server practicals | The same approach for the SOC engine; a server engine | Proposed |

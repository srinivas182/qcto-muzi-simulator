# P3: classroom lessons and question banks

From the "100% confident" plan: every knowledge topic gets a classroom lesson with explanation, demo, common mistakes,
tips and recap. Each topic also gets a large question bank, used for practice and later for mastery quizzes (P5).

## What the leaders do
- **Khan Academy and Brilliant:** short explanation, worked example, then many practice items per skill. Mastery
  comes from the practice, not the video.
- **Udemy and Coursera:** long videos and a few end-of-section quizzes. Common mistakes are rarely taught
  explicitly.
- **Duolingo:** a bank of items per skill, served adaptively. Lessons stay short because practice lives elsewhere.

## Their weaknesses for us
- Long videos cost data and lose second-language readers.
- "Common mistakes" is the most useful part of a workplace lesson, and most platforms leave it to the facilitator.
- A few quiz questions per topic can't show mastery, and long quizzes inside the lesson make it tedious.

## Our design
- **New lesson block, "Common mistakes":** each mistake, the right way and why. It is shown on web and phone, read
  aloud, translated like other blocks, and editable in Course Studio.
- **Question bank inside the lesson's own content:** any check can be marked "Question bank". Bank questions are
  not shown in the lesson (it stays 6–10 minutes) or read aloud, but they feed the unit's practice tests, recaps,
  the offline pack and flashcards. P5 builds the 80% mastery quizzes from them. A lesson can now hold up to 60
  blocks.
- **AI drafts follow the classroom structure:** presenter intro, demo (animated explainer), explanation, common
  mistakes, tips, two quick checks, recap cards, a simulator to try, and a 10-question bank spread across the
  outcomes and difficulty levels. Since SS-2, drafts are based on the provider's own guides. Nothing is drafted
  automatically; "Generate drafts" stays Srini's call.
- **Mobile bundle limit raised to 3.6 MB** (Srini, 14 Dec 2026).

## Sub-sprints
- **P3-1 (this PR):** the classroom lesson format, the question bank, and the AI draft structure.
- **P3-2:** the received coding programmes (JavaScript, Python and C++). A coverage view shows every knowledge
  topic with its lesson, bank size and simulators, and lists topics with no lesson or fewer than 10 bank questions.
  "Draft missing lessons" drafts only those topics, on Srini's go.
- **P3-3:** the other programmes, plus a mock summative built from the bank with the structure of the real
  summative.

## Gaps we fill and best recommendations
| Gap against the leaders | Recommendation | Status |
|---|---|---|
| Common mistakes left to the facilitator | "Common mistakes" block with the right way and why | P3-1 |
| Few questions per topic | Question bank per lesson, practised in unit tests and recaps | P3-1 |
| Long lessons | Bank kept out of the lesson; lesson 6–10 minutes | P3-1 |
| Lessons drift from the provider's material | Drafts based on the guides (SS-2) in the classroom structure | P3-1 |
| No view of which topics lack lessons or questions | Coverage view with bank size per topic | P3-2 |
| No rehearsal of the real summative | Mock summative from the bank | P3-3 |

## P3-1 report
**Built:** the "Common mistakes" block on the API, web, phone, read-aloud, translation and Course Studio; the bank
flag on checks, with bank questions hidden from the learner lesson and voices but kept in practice tests, recaps,
the offline pack and flashcards; the classroom structure in the AI draft prompt (more output room for the bank); and
the 3.6 MB mobile limit.

**Checks:**
- API: 428 tests passed. A new test covers a lesson with mistakes and a bank: the learner sees mistakes and one
  check, and the practice test has all four questions.
- Web: 348 tests passed, including the mistakes view, the hidden bank and read-aloud order.
- Mobile: 71 Jest tests passed; bundle 3.50 MB of 3.6 MB.
- First load: 168.5 KB.

## P3-2 report: teaching coverage
**Built**
- `TeachingCoverage` counts each outcome's coverage from the content itself (`GET /platform/programmes/{p}/teaching`):
  - its lessons, published or in draft;
  - its questions: every check counts for the outcome it names, or else for each of its lesson's outcomes. The newest
    text counts, so drafts count;
  - its simulators.
- Summary: outcomes with a lesson, outcomes with a full bank (10 or more questions, ready for P5 mastery quizzes),
  and outcomes with a simulator.
- The Coverage tab gains "Lessons and question banks". It opens on the gaps (no lesson, or fewer than 10 questions)
  and has "Show all". Text in four languages.
- For the received coding programmes (JavaScript, Python and C++), this shows which knowledge topics still need a
  lesson or more bank questions. Drafting them stays Srini's call ("Generate drafts").

**Checks:** a feature test (lessons, questions by outcome including the bank, summary) and a web test (gaps first,
"3/10", "No lesson yet", "Show all").

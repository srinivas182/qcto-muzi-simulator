# Sprint U6-3: Quizzes, question bank and the final from the summative assessments and memos (report)

Part of U6 (`sprint-u6.md`). Srini, 18 Dec 2026: "all simulators or workbench tasks should be completely based on the
curriculum they are learning, same for topic quizzes".

## What leaders do, and their weaknesses
- **Rise AI, Quizlet and Coursebox:** generate quizzes from documents.
  - **Weaknesses:**
    - They don't start from the provider's own summative assessment and memo.
    - Questions don't say which page they test.
    - Learners can't go back to the page in their workbook.

## Built
- **Topic quizzes (the outcome's test):**
  - The AI gets the outcome's summative assessment and memo (labelled as such), then the guides and workbook, up to
    about 3,000 words.
  - It is told to start with the summative's own questions, using the memo's answers.
  - **Every question names its page** (`source` {file, where}). A question that names no page of the material is not
    kept.
  - If none can be kept, the build says why: "add the guide or memo in the Pack check".
- **The lesson's question bank:** the bank questions follow the same rule (memo and summative included in the
  material). A bank question with no page is left out. The lesson's own two checks stay, because they teach.
- **Learners see where a question comes from:** "From class: TS Workbook · Activity 3.1" appears after answering, in the
  lesson and in practice, recap and mock tests.
- **Mid and final assessments:**
  - Part A draws from these sourced bank questions: a new paper every attempt, with the same weighting per unit, as
    before.
  - Part B now **prefers jobs built from the class practicals** (U6-1), so the final tests what was practised in class.
- Without material (no module pack), drafting works as before.
- **Tests:** API `AssessmentPlanTest::test_u6_3_…` and `LessonStudioTest::test_u6_3_…`.

## Gaps we fill and best recommendations

| Gap | What we do | When |
|---|---|---|
| Quizzes that ignore the provider's own assessment | Memo and summative questions first | In this sprint |
| No page reference | Every question names its page; learners see it | In this sprint |
| Invented questions | A question with no page is not kept | In this sprint |
| A final that tests something other than the class | Part B prefers jobs built from the class practicals | In this sprint |
| Short answers marked by hand only | AI suggests a mark against the memo; the assessor confirms | Proposed |
| A page link that opens the workbook | Open the page itself (PDF viewer at the page) | Proposed |

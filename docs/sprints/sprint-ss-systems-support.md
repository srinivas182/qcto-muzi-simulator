# SS: Systems Support (SAQA 48573), from Muzi's current training material

Srini (14 Dec 2026): "Muzi told us to build with this, as it's the current material." Import the material we have now.
Newer material can be added later. Technical Support material will come later and is imported the same way.

## What the leaders do
- **Generic LMSs (Moodle, TalentLMS):** they upload PDFs as files. Nothing knows that a module is made of unit
  standards with credits and learning outcomes.
- **SETA / QCTO-focused platforms (Skills Portal style):** they track unit standards by hand: an administrator types
  each ID, title and credit value.
- **Content vendors:** they sell their own material mapped to unit standards. A provider's own material stays
  outside the system.

## Their weaknesses for us
- Typing 25 unit standards and 100 learning outcomes by hand is slow and error-prone. A wrong credit value shows up
  at verification.
- Two-column tables in guides wrap. Copy-paste mixes the learning outcome text with the section column.
- No one flags gaps in the material itself, such as a missing assessor guide or outcomes copied between unit
  standards.

## Our design
1. **Same upload as a QCTO module pack** (HQ → Build programme). A pack whose learner guides open with a
   "Unit Standards" table and an "Alignment Matrix" is recognised as a unit-standard pack.
2. **Unit standards** are read from the guide's text: ID (including double IDs like 120379/10135), title (put back
   together when it wraps above and below the ID), NQF level and credits.
3. **Learning outcomes** are read from the PDF's word positions. The matrix header gives each column's position, so
   a wrapped cell never mixes in the section column.
4. **Version structure:** modules become duty areas (M01–M08, with credits). Each learning outcome becomes an outcome
   coded `SS-M05-114075-LO2`, with its unit standard, NQF level and credits in the statement. The qualification is
   recorded as a National Certificate (SAQA ID, NQF level, total credits).
5. **Documents are kept as HQ source material by kind:** learner guide, moderation guide, assessor guide, POE, and
   observation checklists and summative templates. The module comes from the file's own name first, so a copy
   filed in the wrong folder still lands in the right module. Nested zips and other unreadable files are skipped.
6. **To confirm:** a module with no learner guide, assessor guide or POE; outcomes copied word for word between
   unit standards; unreadable files; the legacy qualification's enrolment dates. Nothing is launched and nothing is
   marked SME-reviewed.

## Gaps we fill and best recommendations
| Gap against the leaders | Recommendation | Status |
|---|---|---|
| Unit standards typed by hand | Read word for word from the provider's own learner guides | SS-1 |
| Wrapped tables mix columns | Matrix read by word position | SS-1 |
| Gaps in the material found late | "To confirm" list: missing guides, copied outcomes, legacy dates | SS-1 |
| Provider material outside the system | Every guide kept as source for lessons, questions and simulators | SS-1 |
| Lessons and questions from the material | Drafts per unit standard from the guides (not marked reviewed) | SS-2 |
| Practical evidence | Observation checklists linked to simulators and the logbook | SS-2 |

## SS-1 report
**Built**
- `UnitStandardParser` and `UnitStandardPack`. `ModulePack` sends unit-standard packs to them. The HQ import report
  shows unit standards and learning outcomes and the SAQA ID, in four languages.
- Checked against Muzi's real pack:
  - 8 modules, 25 unit standards, 100 learning outcomes, 147 credits;
  - module credits 13, 7, 13, 15, 31, 19, 34 and 15;
  - 44 documents read;
  - the misfiled Module 4 checklist placed in Module 4.
- Flags found in the material:
  - Module 6 has no assessor guide;
  - US 114064's learning outcomes repeat US 114073's word for word (application software vs system software);
  - SAQA 48573's legacy dates need confirming.

**Checks**
- 3 new unit tests (wrapped titles and double IDs; matrix columns by position; qualification and credits).
- 1 new feature test (the upload, modules, outcome codes, document kinds and the misfiled checklist).

**Next (SS-2):** draft lessons and question banks per unit standard from the guides and assessor guides, and draft
simulators for the practical unit standards (LAN, server, multi-user OS, support). All are drafts for SME review.

## SS-2 spec and report: drafts that follow the provider's own material
**Leaders:** AI course builders (Coursebox, Mini Course Generator, LMS "AI assistants") write lessons from a title
or an outline. Some let you upload a document, but nothing ties a passage to the outcome it teaches.

**Their gaps for us:** generic AI lessons drift from the material learners are assessed on. Facts, terms and steps
differ from the provider's guide and assessor guide. Reviewers can't see where an outcome is taught.

**Built (works for every programme with a module pack, QCTO or unit standards)**
- `SourceExcerpts` finds the passages of the programme's own material that teach the given outcomes:
  - **Where to look:** the outcome's module (`SS-M05-114075-LO2` → M05; `PYP-KM03-KT01` → KM-03), cut into
    paragraphs with page headers, contents lines and fragments removed.
  - **What it skips:** tables of codes (the alignment matrix, the unit standards list).
  - **Ranking:** paragraphs are ranked by the outcome's own words (double weight), its unit standard's title, and
    whether they sit in that unit standard's or topic's section. Learner guides get a small preference, and the
    word budget is 1,800 for lessons and 2,200 for questions.
- **AI lesson drafts** (Course Studio) and **AI question drafts** (assessment plans) are given these passages. They
  are told to base facts, terms and examples on them, never contradict them, and write in their own words. Only
  programme content is sent.
- **Course Studio "From the provider's material"** (`GET /platform/activities/{a}/material`) shows HQ the same
  passages under each lesson. Text in four languages.
- Nothing is generated automatically: "Generate drafts" stays Srini's call.

**Checks:** 2 unit tests (outcome → module and anchor; paragraph cleaning); 1 feature test (material shown, other
topics and page headers left out, the passages in the AI prompt); 1 web test (the panel).

**Gaps we fill and best recommendations**
| Gap | Recommendation | Status |
|---|---|---|
| AI lessons drift from the provider's material | Drafts grounded in the outcome's passages | SS-2 |
| Reviewers can't see where an outcome is taught | "From the provider's material" panel per lesson | SS-2 |
| Questions not tied to the assessor guide | Question drafts given the guide and assessor guide | SS-2 |
| Simulators not tied to observation checklists | Checklist steps as simulator steps | P4 (with the practical content) |

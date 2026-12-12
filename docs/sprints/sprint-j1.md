# Sprint J1: The learning path (units, a fixed rhythm, practice tests, recaps, the coach everywhere)

**Asked for (Srini, 12 Dec 2026):** "The programme should be as detailed as possible, each topic or unit covered in sequence: video lesson, simulator, practice tests, recaps at regular intervals, learners can see progress, ask the AI coach questions. How is the current journey, how do you make the best and wow moment for learners?" Approved: "Agreed to all, complete all."

## The journey before J1
- One long list of lessons and simulators per programme, a progress bar, a flashcard recap card, and separate pages for assessments, attendance, the checklist, the report card and Rush.
- The AI coach only inside simulators.
- No units (with 18 unit standards, learners can't see where they are), no fixed rhythm, and no practice tests: learners only meet the real assessments, which have limited attempts.

## What market leaders do, and where they fall short
| Leader | Strength | Weakness for our learners |
|---|---|---|
| Duolingo | A path of units with short steps, streaks, checkpoints and spaced review | Built for languages; no workplace practice or SAQA credits |
| Coursera / Udemy | Modules with videos, quizzes and progress | Long videos; quizzes only at the end; no hands-on practice; an AI coach only on paid tiers |
| Khan Academy (Khanmigo) | Mastery practice and a tutor that won't give answers | US school content; data-heavy; no workplace simulators |
| Moodle / TalentLMS (SA providers) | Sections, quizzes, completion tracking | A flat list of files; no rhythm, no coach, no simulator; progress is just "% complete" |
| SA LMSs for QCTO (e.g. SkillsMapper) | Map unit standards to the portfolio of evidence | Compliance-first; learners get documents, not a journey |

## What we build
1. **Units from the curriculum.** Each module (duty area, e.g. "US 14919: Resolve computer user's problems") is a unit. Lessons and simulators join the unit of the outcome they're linked to; anything unlinked goes into "More practice" at the end. Units have **credits**: the curriculum import now reads each module's credits, and HQ can edit them later.
2. **The same rhythm in every unit:**
   - **Watch:** the unit's lessons, each with a presenter video and quick checks;
   - **Practise:** its simulators (guided with "Show me", then practice, then the real job);
   - **Check:** an **unlimited practice test** built from the unit's lesson questions, with instant explanations. It never counts towards competence. Best score ≥ 70% completes it;
   - **Unit done:** a celebration, "Ready for the real assessment", and a **share** button (WhatsApp text, no personal data beyond the name the learner chooses to share).
3. **Recap checkpoints** after every 3 units: 10 questions mixing the earlier units, putting questions the learner got wrong first (spaced repetition). Pass at 60%; retry any time.
4. **A path map.** Units as numbered stops with progress rings, the current unit open, and the next step highlighted. The order is suggested, not locked: an academy's learners can still open anything. Credits earned against the total are shown ("24 of 110 credits").
5. **A "Today" card** on the learner home: the next step with its minutes, recap cards due, and **this week** in numbers (lessons done, simulators passed, practice average). Counts only.
6. **The coach everywhere.** "Ask the coach" in lessons, practice tests and recaps:
   - answers questions about *this* unit's material, in the learner's language, in at most about 120 words;
   - won't do anything off-topic;
   - is **not** available in real assessments;
   - is limited to 30 questions per learner per day, with a clear message when the AI isn't available.
7. **Trainer view.** Each class shows how many learners are in each unit and how many have been **quiet for 7 days or more**, so a trainer can step in. Counts only.
8. **Phone app:** the same path (units, steps, credits, Today) and practice tests.

## Security and POPIA
- `practice_runs` (scores, and the question keys a learner got wrong) is per academy with row-level security; learners only see their own.
- Practice tests are graded on the server from the lesson's answer key. They never count towards competence or the portfolio of evidence.
- The coach sends only the unit's lesson text and the learner's question to the AI, never their name or ID. Questions aren't stored, only a daily count.
- The trainer view and the week story show counts only.

## Gaps we fill and best recommendations
| Gap | Status |
|---|---|
| Units with a fixed rhythm (watch, practise, check, done) | **Done (J1)** |
| Unlimited practice tests that don't count | **Done (J1)** |
| Spaced recap checkpoints from your own mistakes | **Done (J1)** |
| Credits towards the qualification on the path | **Done (J1)** |
| Coach in lessons, practice and recaps; never in assessments | **Done (J1)** |
| Today card and week story | **Done (J1)** |
| Trainer view of learners per unit, and who's quiet | **Done (J1)** |
| Unit badges shared to WhatsApp | **Done (J1)** |
| Voice questions to the coach (speech-to-text) | Proposed |
| Academy setting to lock the order (strict sequence) | Proposed |
| AI-written practice questions per unit at build time (beyond the lesson checks) | Proposed |
| Streak reminders by WhatsApp or SMS | Proposed |

## Report (12 Dec 2026)

**Built**
- API: `LearningPath` (units from curriculum modules, practice tests, recap checkpoints every 3 units with the
  learner's mistakes first, credits, Today, trainer view per unit), `LearnCoach` (30 questions a day per learner,
  lesson or unit material only, no learner name sent, never in assessments). `duty_areas.credits` and
  `practice_runs` (RLS). Credits now come through the curriculum import.
- Web: the programme page is a path (Up next, unit stops with progress rings, Watch → Practise → Check, recap
  stops, credits); a practice/recap screen with hints, instant feedback, a server-graded score and a unit-done
  celebration with a WhatsApp share; "Ask the coach" in lessons and practice; a Today card on the learner home;
  "Where learners are on the path" on the class page (counts only).
- Mobile: the same path (online; the offline list from the pack stays), practice and recap screen, the coach
  in lessons and practice. App bundle 3.49 MB (limit 3.5 MB): more web-only text is stripped from the app.

**Checks**: API 374 tests, PHPStan, Pint; web 221 tests, types, lint, build, first load 164.1 KB (limit 170 KB);
mobile 64 tests, types, bundle.

**Gaps we fill and best recommendations**

| Gap against the leaders | What we did | When |
|---|---|---|
| Paths built for a course, not a QCTO qualification | Units follow the unit standards with their credits | This sprint |
| Practice quizzes that count, so learners fear them | Unlimited practice, clearly "never counts towards competence" | This sprint |
| Generic AI tutors that can wander off the syllabus | The coach answers only from the lesson or unit in front of the learner | This sprint |
| Trainers see averages, not who is stuck where | Per-unit counts with quiet learners highlighted | This sprint |
| Recaps that repeat everything | Recaps start with the learner's own mistakes | This sprint |
| No offline practice tests | Ship practice questions in the offline pack, grade on sync | Proposed for later |
| Coach in Zulu, Xhosa and Afrikaans speech | Read the coach's answer aloud with the existing voices | Proposed for later |
| Badges that mean little | Unit badge cards that cite the unit standard and credits, verifiable by link | Proposed for later |

# Sprint: hands-free programmes (13 Dec 2026)

Srini, 13 Dec 2026: "why every time we should run commands, it should be automatic … they should import curriculum, click – it should run, all go live; if update new version should auto publish to every tenant". Approved: "yes".

## What leaders do, and their weaknesses

- **Moodle, Totara:**
  - A course version stays where it is; admins copy courses and re-enrol learners by hand.
  - Progress does not follow.
- **LearnWorlds, Thinkific:**
  - One live course; every change reaches every learner at once.
  - There is no version history, so a learner's record can silently describe content that has since changed.
- **TalentLMS:**
  - "Course versions" are separate copies; learners are moved by hand and lose completions.

## What we built

1. **Import is the only click.**
   - Importing a curriculum, for any programme, publishes it and launches it by itself: everything live (pilot), content linked to the curriculum by AI, gaps drafted, the final practical, presenter videos and website previews.
   - Previously this only happened for programmes already in pilot.
2. **Every class follows the newest version, at every provider.**
   - This runs automatically when a version is published and on every deploy (`deploy.sh update`); no provider action is needed.
   - Classes that have started move too, and their learners keep what they did. Each record moves to the same item in the new version, matched by code:
     - simulator and lesson runs;
     - ratings and role-play turns;
     - flashcards;
     - class sessions;
     - test sittings and assessor decisions.
   - Progress is then worked out again.
   - A run an assessor judged stays on the version it was played on, because the decision's evidence fingerprint includes it. The decision moves, so the learner stays competent.
   - Records of items the new version no longer has stay where they were. Every move is audited (`cohorts.moved_to_latest`).
   - `cohorts:move-to-latest [programme]` stays only as a repair tool.
3. **Voice search by accent.** Voice labels include the accent or locale from HeyGen, for example "English (South Africa)", so "South Africa" finds them. The cached library is read again once.

## Gaps we fill and best recommendations

| Gap against the leaders | Recommendation | When |
|---|---|---|
| Re-enrolling by hand after a new version | Classes follow the newest version automatically | This sprint |
| Progress lost on a new version | Records follow by item code; judged evidence stays intact | This sprint |
| Many steps to launch a programme | Import launches everything, videos included | This sprint |
| Changes reaching learners mid-test | Hold the move for a learner with an open test until it is submitted | Proposed for later |
| No notice to providers | "Version 3 is live: what changed" note to provider admins | Proposed for later |

## Checks

- `AttemptSyncTest`: a started class and a new class both move, the completed lesson counts in the new version, and progress is unchanged.
- `ProgrammeLaunchTest`: import launches by itself (videos on, pilot on).
- Full API suite: 395 passed.

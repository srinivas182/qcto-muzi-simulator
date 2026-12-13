# Sprint: Studio cards (13 Dec 2026)

Approved by Srini on 13 Dec 2026: "yes, continue and complete all". This is step 1 of four. The next steps are Write with AI for presenter scripts, auto-save on Make video, and presenter videos from Launch.

## Problem

Course Studio and Scenario Studio showed every lesson or simulator of every programme on one page. With one programme of 43 items that already meant a very long scroll. With 13 Services SETA programmes it becomes unusable. You could not see at a glance:

- how far a programme is,
- what is live, or
- what still needs a presenter video.

## What market leaders do

- **Articulate 360 / Rise:** a course library of cards (cover, title, lesson count, last edited). A card opens the course outline, where lessons are dragged into order.
- **TalentLMS, LearnWorlds:** course cards with a status badge (published or draft). Inside a course: a section/lesson list with drag-to-reorder and "Add" at the top.
- **Thinkific:** curriculum builder with drag-and-drop chapters and lessons, and bulk publish.

## Their weaknesses for our users

- Cards show counts, not curriculum coverage. A provider cannot see how many QCTO outcomes still have no learning.
- They have no "awaiting expert review" state between draft and live, which matters for our pilot go-live.
- Video presence is invisible. You open each lesson to find out whether it has a presenter video.
- They have no AI path from a coverage gap to a drafted lesson.

## What we built

- **Programme cards** (Course Studio and Scenario Studio), one per programme, each showing:
  - its prefix;
  - the lesson or simulator count;
  - a coverage bar ("42 of 60 outcomes have a lesson"; outcomes counted once, from non-retired items of that kind);
  - live, awaiting-review and draft counts;
  - for courses, "N of M with a presenter video".
  - There is a search box once there are more than 6 programmes. Describe-a-simulator stays above the cards for scenario authors.
- **A programme page with its own address**: `/hq/studio/courses/{code}` and `/hq/studio/scenarios/{code}`. It has:
  - a back link;
  - New lesson (the same dialog as the programme's Content tab);
  - "Draft missing lessons with AI", which goes to the programme's Production tab;
  - filter chips: All · Live · Awaiting review · Drafts · No video yet (courses);
  - search by title, code or outcome;
  - compact rows with a 🎥 mark for lessons that have a presenter video.
- **Ordering:** drag a row, or use the up and down arrows (keyboard and screen-reader friendly), to set the order learners meet items.
  - API: `PUT /api/v1/platform/programmes/{code}/activities/order {kind, ids}`, which needs content.author.
  - The new order is made from the positions those items already have, so items you did not name keep their places.
  - It refuses ids from another programme and is audited as `activities.reordered`.
  - Reordering is turned off while a filter or search is on, so a partial list cannot scramble the order.
- `GET /platform/activities` now also returns, for each programme: `prefix`, `outcomes` and `covered`, plus `has_video` for each item.
- HQ locale prefixes now include `cw`, `pilot`, `launch` and `st`, so these words load only for HQ and not for learners.

## Gaps we fill and best recommendations

| Gap against the leaders | Recommendation | When |
|---|---|---|
| No coverage on course cards | Coverage bar per programme from the curriculum outcomes | This sprint |
| No "awaiting expert review" state | Live / awaiting / draft counts and a filter chip | This sprint |
| Video presence hidden | 🎥 mark and "No video yet" filter | This sprint |
| Reorder by drag only (not accessible) | Drag plus arrow buttons with spoken names | This sprint |
| Gap to lesson takes many steps | "Draft missing lessons with AI" button on the programme page | This sprint (links to Production) |
| Writing a presenter script by hand | "Write with AI" in the presenter block | Next sub-sprint |
| "Save your changes first" before making a video | Make video saves for you | Next sub-sprint |
| Presenter videos one lesson at a time | "With presenter videos" on Launch, for every lesson at once | Sub-sprint after next |
| Module grouping on the programme page | Group rows by curriculum module (M1, M2…) with collapse | Proposed for later |
| Card thumbnails | A still from the first simulator or the presenter video on each card | Proposed for later |

## Checks

- API: `StudioCardsTest` (counts, coverage, has_video, reorder, refusing another programme's ids); full suite 391 passed.
- Web: card and programme-page tests for courses and scenarios; full suite 255 passed.
- Budget: first load 167.3 KB gzip (limit 170 KB).

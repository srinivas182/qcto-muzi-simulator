# Fix: classes on the newest version, and video shape (13 Dec 2026)

## What Srini saw

1. **A learner on the old version.** The Muzhi Academy learner's home page showed "TS · Version 1". Publishing versions 2 and 3 left every class on version 1, because classes kept the version they enrolled on. So that learner did not see:
   - the curriculum, the new lessons and the final practical;
   - the presenter videos made for version 3 lessons.
2. **Small presenter videos.** Thandi's video was small, with white bands above and below. Her HeyGen look is a landscape photo, but videos were always made portrait (9:16).

## What leaders do

- **Moodle, Totara:** a course stays on its version; an admin restores or upgrades by hand.
- **LearnWorlds, Thinkific:** a single live version; every change reaches every learner at once.

## What we do

- **Classes that have not started learning move to the newest version.**
  - This happens automatically when a version is published.
  - `cohorts:move-to-latest {programme}` does it now for existing classes.
  - "Started" means any learning record against the old version's content (a simulator or lesson run, a test, an assessor's decision, flashcards, a logbook…).
  - A class that has started stays on its version, so learners' records stay true. Each move is audited (`cohorts.moved_to_latest`).
- **The video takes the shape of the look's own picture.** Landscape (16:9) for landscape photos and as the default; portrait (9:16) only for portrait looks, such as a trainer filmed on a phone. Each picture is checked once and the result is cached for 30 days.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Classes stuck on an old version | Classes not yet started move automatically; started ones stay | This fix |
| Started classes need new content too | HQ "Offer the new version" with a per-learner record carry-over | Proposed for later |
| Fixed video shape | Shape from the presenter's picture | This fix |

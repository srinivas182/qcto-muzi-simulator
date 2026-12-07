# Sprint W6: polish before the demo and the pilot

The last pass before Muzi sees the platform:
- first-run guidance, so nobody is lost;
- small moments of delight;
- the deferred items with the most visible value.

The real-learner round (5–10 learners) follows the deployment. Its findings become W6b.

## Requirements
1. **Onboarding tour:**
   - a short, skippable tour on first sign-in for:
     - **learners** (home, today's quest, simulators, rewards);
     - **provider admins** (dashboard, learners, cohorts, website, applications, reports);
   - spotlight on the real element, Next / Back / Skip, keyboard and screen-reader friendly;
   - shown once and replayable from the help menu;
   - 4 languages.
2. **Micro-animations:**
   - a smooth fade between pages;
   - press feedback on buttons;
   - progress bars that grow on first view;
   - numbers that count up on reward cards.
   - Every one respects "reduce motion".
3. **"Try a simulator" on the academy website:** visitors play one short simulator in practice mode without signing up, then see "Apply to do the whole programme".
   - Nothing about the visitor is stored.
   - The provider chooses which simulator, or turns the taster off.
4. **"Most improved this week":** the class report and the learner home show the learner whose average score rose the most over the last 7 days (at least 2 runs). It is celebrated; names are shown only inside the class.
5. **Attendance badge:** "Always there", for checking in at 5 classes in a row. It joins the existing badges.
6. **Review cards from your own mistakes:** after a simulator, every step the learner got wrong becomes a review card in their Daily review: the question is the step, the answer is the right move plus why. Duplicates are skipped, at most 5 a day.
7. **Rush-hour class league:** the best rush-hour score per learner is saved on the server. The programme page shows the class top 5 (first name and surname initial, inside the class only).
8. **Selfie per register:** the facilitator can switch the selfie off for one register (for example, an outdoor session) without changing the provider setting.

## What market leaders do

| Leader | What they do | Weaknesses we avoid |
|---|---|---|
| **Duolingo** | Onboarding in one minute, constant small celebrations, leagues | Leagues can shame; we show the top 5 only, inside the class, plus "most improved", which rewards effort |
| **Appcues, Intercom tours** | Spotlight tours | Separate paid tools that add tens of KB; ours is about 2 KB and in 4 languages |
| **Coursera and LMS sites** | Free previews of courses | Video previews; ours lets a visitor *do* the job |
| **Khan Academy** | Mastery from your mistakes | Generic practice sets; ours turns *your own* wrong moves into cards |

## Gaps we fill and best recommendations

| Gap | What we build | When |
|---|---|---|
| First-time users get lost | Role-aware tour, replayable | **W6.1** |
| The app feels static | Micro-animations, motion-safe | **W6.1** |
| Website visitors can't feel the product | A playable simulator taster on the academy site | **W6.2** |
| Leaderboards reward the already strong | "Most improved this week" | **W6.3** |
| Attendance isn't celebrated | "Always there" badge | **W6.3** |
| Reviewing generic cards | Cards from your own mistakes | **W6.3** |
| Rush hour is solo | Class league, top 5 | **W6.3** |
| Selfie rules too blunt | Per-register switch | **W6.3** |
| Speaking replies in the Android app | Native speech module | After the pilot (app bundle at its limit) |
| Assessor photos from the staff app | Camera upload in the staff app | After the pilot |
| 240p avatar videos for data saving | Server video transcode (ffmpeg) | When HeyGen is switched on |
| "My report" in the app | App screen | After the pilot (app bundle at its limit) |

## Sub-sprints

| # | What |
|---|---|
| **W6.1** | Tour and micro-animations (web) |
| **W6.2** | Website taster (API: public scenario endpoint, rate-limited; site page; settings) |
| **W6.3** | Most improved, attendance badge, own-mistake cards, rush league, selfie per register |
| **W6.4** | Browser journey, report, deploy checklist for the Muzi demo |

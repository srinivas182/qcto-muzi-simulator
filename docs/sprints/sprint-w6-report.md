# Sprint W6 report: polish before the demo

The platform is ready to deploy and show Muzi. W6b (fixes from 5–10 real learners) follows the pilot.

## What was built

| # | What | Where |
|---|---|---|
| W6.1 | **First-run tour** for learners and provider admins:<ul><li>it spotlights the real menu items, with Next, Back and Skip, and the keyboard (arrow keys, Esc);</li><li>it is shown once per person on this device, and "Take the tour" in the profile menu replays it;</li><li>4 languages; the admin tour's words load with the staff part.</li></ul>**Micro-animations:** progress bars grow into place, and buttons respond to a press. "Reduce motion" turns them off | `components/shell/Tour.tsx`, `theme.css` |
| W6.2 | **"Try a simulator now (no sign-up)"** on the academy website:<ul><li>a visitor plays one simulator in practice mode, sees stars and a score, then gets **Apply for &lt;programme&gt;**;</li><li>nothing is saved;</li><li>the provider picks the simulator (or "the shortest one") or turns the taster off in the website builder;</li><li>the public API is rate-limited</li></ul> | `TasterController`, `ProviderSite::taster`, `pages/public/Try.tsx`, Website builder |
| W6.3 | **Most improved this week**: in the class report, and in the learner's league for those who joined.<br>**"Always there" badge**: 5 classes in a row.<br>**Review cards from your own mistakes**: every step a learner got wrong becomes a card, first in the Daily review, labelled "From your run of …".<br>**Rush-hour class league**: the best score per learner is kept on the server; the league card shows the top 5 (league members only).<br>**No selfie for this register**: a switch when opening a register; the provider setting stays unchanged | `Reports/MostImproved.php`, `Rewards::classRuns`, `Flashcards::mistakes`, `RushScore`, `Attendance::selfieRequired` |
| W6.4 | Browser journey for the taster; demo script updated with every new part | `e2e/journey.spec.ts`, `docs/demo-muzi.md` |

## Checks
- **API:** 354 tests, including:
  - mistake cards;
  - the rush league (best kept, capped, league privacy);
  - most improved;
  - "Always there";
  - the per-register selfie;
  - the taster on and off.
- **Web:** 211 tests, including the tour and the taster.
- **Mobile:** 62 tests. The app's JavaScript bundle is 3.47 MB of 3.5.
- **Browser:** 7 of 7 journeys pass.
- **Sizes:**
  - first load is 166.3 KB of 170;
  - the learner language part is 13.9 KB of 15;
  - the staff part is 13.5 KB of 15.

## Gaps we fill and best recommendations

| Gap | What we did | Status |
|---|---|---|
| New users get lost | A role-aware tour, replayable | Done |
| Leaderboards reward the already strong | "Most improved this week" | Done |
| Generic review cards | Cards from your own mistakes | Done |
| Visitors can't feel the product | A playable simulator on the academy site | Done |
| Selfie rule too blunt | Per-register switch | Done |
| Speaking replies, "My report" and assessor photos in the Android app | The app bundle is at its limit (3.47 of 3.5 MB) | **Recommended next:** raise the app budget to 4 MB or split the bundle, then add these three |
| 240p presenter videos | Server video transcode | When HeyGen is switched on |
| Real-learner fixes | W6b after 5–10 learners use it | After deploying |

## Budgets to watch
- **Web first load (166.3 of 170 KB):** next time, move the tour and the English staff words out of the first load.
- **App bundle (3.47 of 3.5 MB):** decide the new budget before more app features.

# Sprint A3: Presenter trial (HeyGen and Synthesia side by side)

**Asked for (Srini, 11 Dec 2026):** "Let's do a test run for a few topics; Muzi can decide."

## Goal
Muzi chooses the presenter service by **watching the same lessons from both services**, not by reading price lists.
He should not know which service made which video, so brand names can't sway the choice.

## What market leaders do
| Leader | How customers compare avatar quality | Weakness for us |
|---|---|---|
| HeyGen | Free plan: 3 videos a month with a watermark; the API is pay-as-you-go | Comparing it with another service means making videos in two tools and passing files around |
| Synthesia | Free plan: about 10 minutes a month in the web editor. **The v2 video API needs Pro or Enterprise** | No API access to test with until you pay for Pro |
| Colossyan, D-ID | Free trials in their own editors | Same problem: nothing shows the services side by side |
| Typical LMS (Moodle, TalentLMS) | Upload whatever video you made | No trial, no blind choice, no record of the decision |

## What we build
1. **HQ → Presenter trial** (`/hq/trial`, needs `settings.manage`):
   - Pick up to 5 lesson intros. The page suggests intros already written in Technical Support lessons, or you can write your own (at most 900 characters, about a minute).
   - Choose Thandi or Sipho, and see an estimate of the minutes each service will use.
   - Each topic is made at **every service that is set up** (a queued job per service). A service with no API key shows **Upload MP4**, so a free Synthesia plan still works: make the same script in Synthesia's editor and upload it.
   - Each topic shows both versions side by side (9:16 portrait), with the prospect's pick and comment.
2. **The prospect's blind review link** (`/presenter-trial/<token>`):
   - It needs no account and works for 14 days. Only a hash of the link is stored, and a new link replaces the old one.
   - Each topic shows video **A** and video **B**. Which service is A is random per topic, and service names never reach the page.
   - The prospect taps "Prefer A" or "Prefer B" and can say why.
3. **The decision:** HQ sees the tally (for example "HeyGen 3, Synthesia 1") and switches all lesson videos to the winner in one tap (the A2 setting).

## Security and POPIA
- Only the topic's script text goes to the service, as before.
- The reviewer's link is unguessable, expires, can't be reused once replaced, and is rate-limited. The choice is recorded as an HQ audit entry (`avatar.trial_chosen`), with no personal details.
- Keys stay in HQ Settings: encrypted, write-only.

## Gaps we fill and best recommendations
| Gap against the leaders | Status |
|---|---|
| Same script, both services, side by side, in one place | **Done (A3)** |
| A blind choice, so brand names don't sway it | **Done (A3)** |
| Works without Synthesia Pro (upload the MP4 from its free editor) | **Done (A3)** |
| A record of the decision and a one-tap switch to the winner | **Done (A3)** |
| Show each topic's cost in rand per service, from the real minutes | Proposed |
| Try the presenter speaking isiZulu or isiXhosa for the same topic | Proposed (after Muzi picks the service) |
| A monthly video budget cap in HQ | Proposed |

## Checks
- `test_a3_presenter_trial_makes_both_versions_and_the_prospect_picks_blind` covers:
  - no service set up, and a script that is too long;
  - HeyGen made through the API, and Synthesia uploaded;
  - the blind link: no service names, old links stop working, links expire;
  - the tally.
- PHPStan, Pint, web lint, typecheck, tests, build and size budgets.

## How to run the trial
1. Deploy: `ssh julo "cd simuwork && ./deploy.sh update"` (runs the new migration).
2. HQ → Settings → Presenter videos: add the HeyGen key and Thandi's look. Add Synthesia too if you have Pro.
3. HQ → Presenter trial: tick 3 topics and choose **Make 3 trial videos**. They take about 3–10 minutes.
4. Without Synthesia Pro: in Synthesia's free editor, paste each script, choose a similar presenter, export the MP4, and use **Upload MP4** on the Synthesia side.
5. Choose **Create review link** and send it to Muzi. Watch the tally, then choose **Use … for all lesson videos**.

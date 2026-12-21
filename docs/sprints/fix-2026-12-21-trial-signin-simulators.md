# Fixes, 21 Dec 2026: free-trial programmes, sign-in, password reset, stuck simulators, moving between topics

Srini reported these on 21 Dec 2026, after testing muzhi-academy and mayura-academy.

| # | What Srini saw | Cause | Fix |
|---|---|---|---|
| 1 | A free-trial academy had no programmes: none to make a class with, none on its website, while its back office listed every programme, even ones not live | An academy HQ adds by hand starts with no seats, and nothing let HQ give it trial seats. The academy's Programmes page listed every published programme. | **HQ → Academies → (academy) → Programmes and seats** shows the academy's seats. With none, HQ picks up to the trial's number of programmes ready for learners and starts the free trial: nothing to pay, seats at its first centre (a "Main centre" is made if it has none), audited. The academy's Programmes page now shows only programmes it holds ("In your plan") and ready ones it could add ("You can add this"), with a warning and a link to Plan & seats when it has none. |
| 2 | The sign-in page was squeezed: the number box was a sliver | The country-code box took the full width | One shared phone field (country, then the number) on sign-in |
| 3 | Sign-up has no country code but sign-in does, so the numbers don't match | Sign-up only took South African mobiles | Academy sign-up and the website's apply form now use the same country field. The server accepts other countries' mobiles, checked for each country's length. |
| 4 | A learner with an email got "use your phone code" instead of a reset link | Accounts with no password got a "how you sign in" email | Anyone with that email now gets the reset link; choosing a password lets them sign in by email too. The forgot-password page says that without an email you can always sign in with your mobile number and a code. |
| 5 | A guided simulator said to tap a two-factor control that wasn't on screen, and the learner was stuck | The step's control is missing from the screen. The control isn't in any simulator in the code, so it is content edited on the live site. | **No learner is trapped:** when a step's control is missing or hidden, the learner sees "This step can't be done on this screen" and **Go to the next step**, and HQ gets a feedback note naming the problem. **HQ → Programme → Topics → Check every simulator** plays every simulator's guided path for every variant (live content and drafts) and lists each step learners can't do, with a link to fix it in Scenario Studio. All 166 simulators in the code (including every Technical Support and JavaScript one) pass this check. |
| 6 | From inside a simulator, learners can't get to another topic | The full-screen run had no course outline | A **Course contents** button in the goal bar of every run and in guided mode opens the whole course; a real job asks first, because leaving loses it |

## Gaps we fill and best recommendations

| Recommendation | When |
|---|---|
| HQ can start a free trial for any academy with no seats; the academy sees only programmes it holds or can add | This fix |
| One phone field (country first) everywhere a phone number is typed | This fix (sign-in, sign-up, apply form); learner invites and mentors next |
| An automatic check of every simulator before content is published (blocking publish on a step learners can't do) | Proposed: run the same check when Scenario Studio publishes |
| A nightly check of every live simulator, emailed to HQ | Proposed |

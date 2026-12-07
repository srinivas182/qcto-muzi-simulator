# Demo script for Muzi (about 30 minutes)

This uses the demo academy on a demo server (see the [deploy guide](deploy.md), section 3). Every demo account uses the **private demo password** that `./deploy.sh install` printed; it is also `DEMO_PASSWORD` in `.env.production`. Use a phone for the learner part if you can: it shows the platform working on a budget device.

## Before you start (5 minutes, the day before)
- Start clean: `./deploy.sh artisan demo:reset --force`. This removes earlier practice runs, so the assessor's list shows only today's run.
- HQ → Settings → AI provider: save the Anthropic key and press **Test the key**.
- Provider admin (`admin@ubuntu.demo`) → Academy: turn on **AI customer roleplay**.
- Optional, for the content story: on HQ, open **Cellphone Repair → Production** and press **Draft the gaps with AI** for one duty area, so there are AI drafts in the review queue.


## 0. New since Sprint 10 (add these to the walk-through)
- **The academy website** (`https://ubuntu.<your domain>/`, no sign-in):
  - the programmes, the simulator showcase and the FAQs, in 4 languages (try `?lang=zu`);
  - **Try a simulator now**: play a real simulator without signing up;
  - **Apply**: send an application in 2 minutes.
- **Applications** (admin → People → Applications):
  - the application you just sent is waiting;
  - press **WhatsApp**, then **Accept into a class**: the learner is created and enrolled, and the invitation is ready to share.
  - **Website** (Account → Website): change the headline, watch the live preview, then **Publish**.
- **Welcome tour**: sign in as `admin@ubuntu.demo` on a fresh browser (or profile menu → **Take the tour**).
- **Systems Development: "Write the VAT calculator, test-first"**:
  - run the tests (2 of 4 pass);
  - fix the code, then **Submit**: hidden tests run too.
- **Drones: "Plan a roof inspection near an airfield"**:
  - tap waypoints around the school, keeping out of the airfield zone;
  - the checklist turns green; submit the plan.
- **Rush hour** (learner → programme page): three jobs, one clock, combos.
- **Say your reply** (learner, Chrome): on a call, press **Say your reply** and speak the answer.
- **AR** (Android phone with ARCore, Chrome): on a 3D simulator, **See it on your table**.
- **Daily review**: after making a mistake in a simulator, the step comes back as a review card.

## 1. The learner (10 minutes): `learner@ubuntu.demo` on `ubuntu.muzhi.co.za`
1. **Home.** Show the Technical Support programme, the progress, and the language switch (English, isiZulu, isiXhosa, Afrikaans).
2. **Lesson TS-L01.** Point out the short, plain text, the read-aloud button and the quick checks.
3. **3D simulator TS-S01, "A PC won't boot".**
   - Rotate the bench and tap the objects.
   - Make one mistake on purpose, such as opening the case without switching off at the wall. Show the consequence and the "why it matters".
   - Point out the Simple/2D switch and that it also runs offline in the app.
4. **Call simulator TS-S02, "A caller can't print".** Start it in **Real job** mode, because the assessor sees real-job runs.
   - Pick a rude reply and show the face changing mood.
   - Then **type your own reply**, and the AI customer answers.
   - Reset the password *before* checking identity, and show that this fails a real job.
   - The debrief lists the **moments of a good conversation**.
5. **Counter TS-S03, "Handing back a repaired PC".** Try handing it over without a job card, and selling without a receipt.

**Message for Muzi:** this is real-job practice on a phone, offline, in four languages, with QCTO outcomes behind every step.

## 1b. The flagship: Cellphone Repair in 3D (6 minutes), same learner
Open **Cellphone Repair** on the learner's home. It's a full repair day in five simulators: booking in, diagnosis, the screen, a swollen battery, and the handover.

1. **"Replacing a cracked screen" (CPR-S03), Real job.** Let Muzi watch the phone:
   - the screen **hinges open like a book** on the heat pad, showing the board, the shield and the battery;
   - each screw goes to **its own well** on the screw mat;
   - after the repair, the new screen boots to a **home screen**.
2. **Show a mistake on purpose, in Practice mode** (in Real job it is a critical mistake and fails the job, as it should). When it asks for the short screw over the board, tap the **long screw** first. It sparks and **leaves a scorch mark on the board**, and the mark stays: that is evidence for the assessor.
3. **"Look closer"** zooms right into the connectors. **Standard / Detailed** at the top switches to the realistic look, with real tool models in Detailed.
4. **"A swollen battery" (CPR-S04).** Try the heat pad: the battery **smokes**. That is the lesson a learner never forgets, learned without a fire.
5. Say plainly that these five were written by MCS from the programme's duty areas, and that they **wait for his Cellphone Repair expert's sign-off** before real learners are assessed on them.

## 2. The assessor (4 minutes): `assessor@ubuntu.demo`
1. **Assess → To review → Simulator runs.** Open the learner's real-job run of "Take a service-desk call" (TS-S02), from part 1, then "Replace a cracked screen" (CPR-S03) from part 1b.
2. Show every move with its time, right or wrong. For typed replies, show **the learner's own words and what the AI customer said**: that is evidence a moderator can trust.
3. Mention that the portfolio of evidence export takes all of it.

## 3. The training provider (3 minutes): `admin@ubuntu.demo`
1. **Academy** settings: the camera check and the **AI customer roleplay** switch, which is the provider's choice and off by default.
2. Learners, seats and licences, briefly.

## 4. HQ content production (8 minutes): `srini@hq.demo` on `admin.muzhi.co.za`
1. **Programmes** → any of the 13 → **Production**. Every QCTO outcome by duty area: lesson, simulator, questions, languages. **Red marks a gap.**
2. Show the **quality gates** under the table: "why it matters", reading level, SME sign-off and languages.
3. Press **Draft the gaps with AI** on a duty area, or show the one drafted the day before. It makes lessons, a simulator in the right scene (bench, desk or call) and questions.
4. **Review queue.** The AI drafts wait for **Muzi's SMEs**. Add a comment on a step and resolve it. Nothing reaches learners without an expert's sign-off.
5. Say this plainly: one command drafts **all of batch 1** (6 programmes, 42 duty areas). The SMEs' time is what decides how fast it goes live.

## What to ask Muzi for
- **The SMEs for each programme** (names and emails), so we can give them reviewer accounts.
- **Which programme to review first.** The recommendation is Cellphone Repair or BPO.
- **The pilot provider, cohort and dates.**
- **Voice calls:** whether they matter for BPO, which needs a TTS/STT provider choice.

## If something goes wrong
- **AI typing isn't offered:** the switch is off, the key isn't saved, or the device is offline. The scripted replies always work, so show those.
- **"Draft the gaps with AI" stays at "Drafting…":** the worker isn't running. Check with `./deploy.sh status` and `./deploy.sh logs worker`; the monitoring also emails you about this.
- **A page shows "Not found":** you're signed in on the wrong host. HQ is `admin.muzhi.co.za`; the provider is `ubuntu.muzhi.co.za`.

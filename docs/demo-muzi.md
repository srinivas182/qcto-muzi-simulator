# Demo script for Muzi (about 25 minutes)

This uses the demo academy on a demo server (see the [deploy guide](deploy.md), section 3). Every demo account uses the **private demo password** that `./deploy.sh install` printed; it is also `DEMO_PASSWORD` in `.env.production`. Use a phone for the learner part if you can: it shows the platform working on a budget device.

## Before you start (5 minutes, the day before)
- Start clean: `./deploy.sh artisan demo:reset --force`. This removes earlier practice runs, so the assessor's list shows only today's run.
- HQ → Settings → AI provider: save the Anthropic key and press **Test the key**.
- Provider admin (`admin@ubuntu.demo`) → Academy: turn on **AI customer roleplay**.
- Optional, for the content story: on HQ, open **Cellphone Repair → Production** and press **Draft the gaps with AI** for one duty area, so there are AI drafts in the review queue.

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

## 2. The assessor (4 minutes): `assessor@ubuntu.demo`
1. **Assess → To review → Simulator runs.** Open the learner's real-job run of "Take a service-desk call" (TS-S02), from part 1.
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

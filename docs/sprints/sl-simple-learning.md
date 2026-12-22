# SL: simple learning, for every programme (22 Dec 2026)

Srini, 22 Dec 2026, after playing Technical Support as a learner: "simulators is still confusing … guided simulator
itself is complicated, myself cannot understand … lesson also should be easy to understand … Most of learners who
attend these occupational or vocational training are drop outs … learners will never login and learn". Then: "this
should reflect for all program content built (tech support, java script and future programs we build)".

What he hit:

1. A guided step said **"Pick up the ticket work note."** It was an AI-built step that used a 3D bench action (pick up,
   put down) on a box you type into. Typing a note did nothing, so nobody could finish the job.
2. He typed `10.20.4.1` for **"Type ping 10.20.4.1"**. The simulator said only **"Not quite."**, and the command prompt
   said the address was "not recognised".
3. The lesson **"Explaining the fix"** showed four short headings and a quick check: no plan, no example, nothing that
   said whether to read, listen or tap.

The fix is in the screens and the engine, so it reaches every programme at once (Technical Support, JavaScript and
the rest), plus the rules every new programme built in HQ must pass. Previews: `docs/sprints/previews/sl-sim.png` and
`sl-lesson.png` (approved by Srini, 22 Dec 2026).

## What leaders do

- **Duolingo, Khan Academy:** one small task per screen, a tappable answer, a near miss says what is different
  ("You typed … — watch the spelling"), a short story frame ("Help Lily order a coffee").
- **TestOut / CompTIA CertMaster labs, Cisco Packet Tracer guided labs:** a scenario intro, a numbered task list,
  "Show me" per task. Weakness: the instructions are long, technical and English-only; a wrong command gets the real
  device's error, which teaches nothing to a beginner.
- **Immerse, Transfr VR (vocational):** a person with a problem first, then the job; a coach's voice. Weakness: a VR
  headset, and the feedback is the same whatever the mistake.

Their common weakness for our learners: reading level. Instructions are written for people who already know the
words.

## The four sprints

### SL-1: simulator screens (all simulators, web and app)

- **The job story first:** who needs help, "Your job", the number of steps and the time, and (guided) the list of steps
  in one sentence each; how help works; "Start the job".
- **Plain guide lines for the kind of thing on screen:** a box you type into is never "picked up" or "tapped":
  "Type in the ticket work note, then tap Enter." Typing in it does the step (the text stands for the move, so the
  server scores it exactly as before; no content has to be rebuilt).
- **"Type it" button:** in guided help, the exact text to type is a button that types it.
- **Mistakes that teach:** "Almost there." plus what to change. A nearly right typed answer is recognised: a missing
  command word ("Put ping in front, like this: ping 10.20.4.1"), a missing ending, extra words, a typo, words in the
  wrong order, nothing typed. The answer itself shows only when help is on, so a real job is still a test. Without a
  specific message: "Not right yet. Check what you typed and try again." / "That is not this step. Read the step
  again, or tap Show me." Never only "Not quite".
- **The desk command prompt helps:** an unknown command answers "Not a command. Did you mean: ping 10.20.4.1" (missing
  command word or a typo), else "'x' is not a command here. Start with the command word from the step."
- Shared rules live in `packages/core/src/simple.ts` (web and app use the same), with the list of boxes per desk
  checked against the screens by a test.

### SL-2: plain words everywhere, and rules for new programmes

- A reading check (`api/app/Learning/PlainWords.php`, the same in TypeScript) for every learner-facing line of a
  simulator: at most 18 words a sentence for a step, 25 for a lesson line; no unexplained job words from a list
  (each gets a one-line meaning: "ping — a quick test: does this computer answer?").
- **Job words with ⓘ:** a glossary per programme; a word in a step or lesson that is in the glossary shows a dotted
  underline and its meaning on tap.
- **HQ build rules:** the AI prompts that build lessons and simulators ask for short sentences, one action per step,
  a person with a problem, and only actions that fit the screen; the Studio and the publish check list any line that
  fails the reading check, any screen step that uses bench actions, and any guide line that names something not on
  screen.
- Technical Support and JavaScript content rewritten to pass the check (English first; the af/xh/zu translations of a
  changed line go back to review, which is shown, never silently reused).

### SL-3: lesson screens and content

- Every lesson opens with its plan: "Watch or listen · Learn N steps · Answer 1 question", each with minutes.
- New lesson blocks: **story** (a person and what happened), **say / don't say** (a bad and a good example, with why),
  and **steps with an example** (each key point has the sentence or action that shows it).
- One part on screen at a time, a big "Next" button, the question last with the reason for the right answer.
- Technical Support's lessons get stories and examples; "Explaining the fix" is the model (preview).

### SL-4: AI-built content on the server

- HQ → Simulator health lists, per programme version, every step a person cannot do (as well as every step the robot
  cannot do): bench actions on screens, guide lines naming things not on screen, lines that fail the reading check.
- HQ fixes or regenerates them with the new rules and republishes; the SC-3 publish check refuses a version that
  still has them.

## Gaps we fill and best recommendations

| Gap against the leaders, for our learners | Recommendation | When |
|---|---|---|
| Steps a person cannot do (bench actions on screens) | Typing does the step; guide lines fit the screen; the check refuses it in new content | SL-1, SL-4 |
| "Not quite" teaches nothing | Near-miss advice for typed answers; a plain line for every other mistake | SL-1 |
| Copying a command by hand | "Type it" button in guided help | SL-1 |
| No idea where the job ends | Job story card with the steps and the time | SL-1 |
| Hard words | Glossary ⓘ on job words; reading check | SL-2 |
| New programmes built hard again | AI build prompts and the publish check enforce the rules | SL-2, SL-4 |
| Lessons with headings and no examples | Plan, story, say / don't say, an example per step, one question | SL-3 |
| Translations of changed lines | Sent back to review and shown as needing review | SL-2 |
| Proof that it works for our learners | Three or four of Muzi's learners try one simulator and one lesson after SL-1; we watch where they stop | Proposed (Muzi) |
| Coding workbench (JavaScript) wording | The same reading check on its tasks, hints and test names | SL-2 |

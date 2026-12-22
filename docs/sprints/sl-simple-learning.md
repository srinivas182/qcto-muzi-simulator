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

- **Reading check** (`api/app/Learning/PlainWords.php`; the same limits in `packages/core/src/glossary.ts`): a step's
  instruction keeps each sentence to 18 words; its why, hints and mistake messages to 25. A pick-up / put-down step on a
  screen is refused (bench only). The Studio lists every failing line; a simulator cannot be published until it passes.
- **Job words with ⓘ:** a glossary per kind of job (IT support, coding), so "branch" is an office in IT support and a
  line of work in coding. The first job word in a step (web and app) and in a coding task has a dotted underline and
  ⓘ; tapping it shows the meaning in one line ("ping: A quick test: does that computer or router answer?").
- **HQ build rules:** every AI prompt that writes for learners (simulators, their fixes and class tasks, lessons,
  question banks) starts with the plain-words rules: Grade 6 reading, sentences of at most 15 words, one action per
  step, explain a job word the first time, start from a person with a problem. An AI draft for a screen is fixed to
  fit it before it is saved ("pick up the work note" becomes "type in the work note").
- **Content measured, 22 Dec 2026:** all 588 step instructions and "why" lines in the built-in simulators pass the
  check (the hard part was the job words, now explained, not the sentence length).

Report (22 Dec 2026): built as above. Glossary meanings are English for now; af/xh/zu meanings come with the
first-language review.

### SL-3: lesson screens and content

- Every lesson opens with its plan: "In this lesson (3 min): 1. Watch or listen · 2. Learn 4 points, each with an
  example · 3. Answer 1 question · 4. Try it in a job", worked out from the lesson's own parts.
- **One part on screen at a time** (web and app), "Part 2 of 4", a big "Next: the steps / a question / do and
  don't…" button and Back. "Read to me" turns the pages as it reads.
- **Every key point can carry an example** (the sentence to say, the thing to do), shown under the point in green,
  editable in the Course Studio and translated like the points.
- The existing "mistakes" block is the "say / don't say": the wrong way, the right way, and why.
- **Content:** "Explaining the fix" rebuilt as the preview (Thandi's story, don't say / say, four steps each with what
  to say, one question); "Logging a support request" and "Working safely inside a PC" and the seven Technical Support
  lessons got an example for every key point.
- **New programmes:** the AI that writes lessons now starts the intro from a real person with a problem and must give
  an example for every tip.

Report (22 Dec 2026): built as above; the separate "story" and "say / don't say" block types in the first draft of
this spec were not needed (narration and mistakes already do it).

### SL-4: AI-built content on the server

- HQ → Simulator health shows, for every live simulator, what a person would find hard to read or impossible to do
  (the reading check and the screen-action check), next to the robot's step check and learners' reports, with a total
  ("3 hard to read or do").
- Learners are not blocked meanwhile: since SL-1, typing in a note box does an AI-built "pick up the work note" step.
- To fix one: unlock editing, open it in the Scenario Studio, save (the Studio lists the same lines, and an AI rewrite
  now follows the plain-words rules and fits the screen), and publish; the publish check refuses it while any line
  remains.

Report (22 Dec 2026): built as above. Published content is not rewritten in place: changing a live simulator's steps
would change how attempts already in progress are scored.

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

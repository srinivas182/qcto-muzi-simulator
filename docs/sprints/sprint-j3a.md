# Sprint J3a: "Ask", one assistant on every screen (learners, trainers, and help for every role)

Status: **approved and built** (12 Dec 2026). J3b follows with the business helpers for providers and HQ,
assessor support and confirmed actions.

## Why
The coach from J1 lives only inside lessons and practice tests. Srini (12 Dec 2026): every role, whether in the back
office, a provider or a learner, needs somewhere to ask, by typing or speaking, and get their question sorted for their role.

## What market leaders do, and where they fall short
| Product | What it does | Weakness for our users |
|---|---|---|
| Coursera Coach | Learner Q&A on course material, quizzes | Learners only; English-first; no voice |
| Docebo AI / 360Learning AI | Course creation help, learner coach | Admin and learner tools are separate; no SA languages |
| Intercom Fin, Zendesk AI | "How do I…" answers from help articles | Doesn't know the user's own data or role |
| Microsoft Copilot in apps | Role-aware help over the user's data | Costly per seat; not built for QCTO workflows |

## What we build
**One "Ask" panel**: a button in the top bar of every app (HQ, provider, learner, web and mobile), plus Ctrl+J.
It opens a side panel on the web and a sheet on the phone.

- **Type or speak.** Hold the mic to talk; the words appear before sending, so the user can fix them.
  Speech-to-text uses the Azure Speech service we already have (en-ZA, af-ZA and zu-ZA are listed by Azure;
  Xhosa is not, so Xhosa speakers type and still get answers read aloud).
- **Read aloud**: answers can be played with the existing voices in en, af, zu and xh.
- **Knows the role**, from the signed-in session:
  - **Learner**: "what next?", "explain this", "make me a plan to finish unit 3 by Friday", "how many credits do I
    have?", progress and deadlines. It is switched off on assessment screens.
  - **Trainer / facilitator**: "who is stuck on unit 3?", "who has been quiet this week?", class summaries,
    a draft nudge message (copy or send through the existing messaging, after a click).
  - **Every role**: "how do I…" help from the platform's own guide pages, with a link that opens the right
    screen ("take me to Attendance").
- **Answers only from what that person may see.** The assistant calls a small set of read tools (my path, my
  class, guide pages, navigation); each tool runs as the signed-in user, with the same permission checks and
  row-level security as the API. It cannot read another provider's data.
- **No actions without a click.** It suggests; buttons do.
- **History** stays in the open panel only (not stored on the server). Each question is counted for limits
  and audit; the text of learner questions is not kept.

## Security, POPIA and cost
- Sent to the AI (Claude, using the key in HQ Settings): the question, the role, and only the facts the tools
  return for that question. Learner names are replaced with "Learner 1…" before sending and put back in the
  answer on our side.
- Voice audio goes to Azure for transcription only and is never stored.
- Daily limits: learners 30 (shared with the J1 coach), staff 60; a provider setting switches Ask off.
- Audit log entry per question for staff roles (who, when, which tools), not the answer text.

## Speed
- The panel is lazy-loaded: the web first load stays under 170 KB (now 164.4 KB).
- Answers stream in as they are written, so the first words show in about a second.
- Mobile: the panel reuses the J1 coach sheet; bundle stays under 3.5 MB.

## Gaps we fill and best recommendations
| Gap against the leaders | Our answer | When |
|---|---|---|
| One-role assistants | One panel, role-aware, same everywhere | This sprint |
| English-only, no voice | Speak in English, Afrikaans or Zulu; answers read aloud in four languages | This sprint |
| Answers from general knowledge | Answers from the user's own permitted data and our guide pages | This sprint |
| Help articles you have to find | "Take me to…" links straight to the screen | This sprint |
| AI that acts on its own | Suggests only; the user clicks to act | This sprint |
| Provider business questions (seats, invoices, renewals, applications) | Business read tools | J3b |
| HQ questions (provider health, content pipeline) | HQ read tools | J3b |
| Assessors checking evidence against criteria | Evidence summary and checklist (never the decision) | J3b |
| Confirmed actions (send nudge, book class) | Action cards with confirm | J3b |
| Xhosa speech | Revisit when a provider supports xh-ZA | Later |

## Report (12 Dec 2026)

**Built**
- API: `Assistant`, `AssistantContext` (menu, help notes from `config/help.php`, the learner's own path, a trainer's
  classes with quiet learners), `Pseudonyms` (names out of the facts and the question, back into the answer),
  `Transcriber` (Azure fast transcription, en-ZA, af-ZA, zu-ZA). Routes `/assistant`, `/assistant/ask`,
  `/assistant/listen`, `/assistant/speak` for providers and under `/platform` for HQ. The provider switch is in
  Academy details. Staff questions are audited (page and which facts were used, never the text).
- Web: "Ask" button in every top bar and Ctrl+J; the panel loads only when first opened; suggestions per role;
  links to the right screens; mic (tap to start, tap to stop, 30 s at most); read aloud.
- Mobile: "Ask" on the home screen for learners and staff; links open the app's own screens; answers read
  aloud by the phone's own voice (nothing sent).

**Changes from the spec**
- Answers arrive whole rather than word by word (typically 2–4 seconds); streaming is proposed for later.
- Learners have their own 30 Ask questions a day, separate from the J1 coach inside lessons.
- Speaking on the phone needs the microphone permission, which the app blocks on purpose. It is not switched on
  without Srini's decision (it means a new app release and an updated privacy declaration).

**Checks**: API tests, PHPStan, Pint; web 227 tests, lint, build, first load 165.4 KB; mobile 65 tests, bundle
3.49 MB (more web-only text stripped from the app).

## Gaps we fill and best recommendations (after the build)
| Item | Status |
|---|---|
| One role-aware assistant, web and app | Done |
| Speak in English, Afrikaans or Zulu (web); answers read aloud | Done |
| Names never sent to the AI | Done |
| Provider can switch it off | Done |
| Streaming answers | Proposed for later |
| Speaking in the app (microphone permission) | Waiting for Srini's decision |
| Provider business, HQ and assessor helpers, confirmed actions | J3b |
| The trainer's "My classes" page is still a placeholder | Recommend building it in J3b next to the trainer helpers |

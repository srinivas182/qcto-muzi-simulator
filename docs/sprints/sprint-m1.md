# Sprint M1 — say your reply in the phone app

Part of `programme-technical-support.md` (approved 12 Dec 2026; app microphone confirmed by Srini).

## Leaders, and their weaknesses

- **Language and call-practice apps (Duolingo, Rosetta Stone, call-centre roleplay apps):**
  - Strengths: speaking is the main way to answer, and the microphone works offline-first on the phone.
  - Weaknesses: they grade pronunciation, not what was said. A learner with a strong accent is marked wrong. Most
    keep recordings for "training", which puts African-language voices into someone else's dataset.
- **Contact-centre simulators (web):**
  - Strengths: realistic spoken replies.
  - Weaknesses: desktop browser only, with a headset; nothing for a learner whose only device is a phone on mobile data.

## What we build

1. **Say your reply in a talk step (app).**
   - A "Say your reply" button above the reply options in phone and conversation steps, shown only when online.
   - Records up to 20 seconds of speech: m4a, mono, 16 kHz, 32 kbps. That is about 80 KB, cheap on data.
   - The clip goes once to `POST /api/v1/learn/listen` (throttled to 20 a minute). It becomes text and is never stored.
   - The words are matched to the replies on screen with the same matcher as the web (`matchSpoken`). A confident
     match counts as choosing that reply. Otherwise the learner sees "You said: …" and taps the reply they meant.
   - Learners are graded on the choice, never on accent or pronunciation.
2. **Ask by voice (app).** A microphone button in Ask fills the question box from speech (`/assistant/listen`). The
   learner can correct the text before sending it.
3. **Permissions.**
   - Android `RECORD_AUDIO` is now allowed.
   - The iOS microphone text explains the use: "to hear the replies you say in simulators and your questions to
     Ask".
   - If the learner says no, the app says how to switch the microphone back on, and tapping still works.
4. **Bundle budget.**
   - The app stays under 3.5 MB of JavaScript (3,668,528 bytes).
   - Web-only words are left out of the app's language files, including 23 class set-up and export words.
   - A guard test (`mobile/test/strip.test.ts`) makes sure no word the app uses is ever left out.

## POPIA

- Speech is processed once and discarded. No audio is stored or logged, and nothing is used for voice biometrics.
- Learner names are never sent. Only the clip and the language go to the speech service.
- The endpoint is separate from Ask, so speaking replies works even when an academy has turned Ask off.

## Tests

- API: `LearnListenTest`. Covers the transcribed text, an unsupported language (isiXhosa), no speech service, no
  clip stored, and staff without learning access being refused.
- App: `sayit.test.tsx`. Covers a confident match picking the reply, a no-match showing what was heard, and a refused
  microphone. Also `strip.test.ts`.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Speaking practice only on a desktop with a headset | Say replies on the phone, on mobile data | **This sprint** |
| Accent marked as wrong | Grade the meaning (closest reply), never pronunciation | **This sprint** |
| Voices kept for training | Process once, store nothing | **This sprint** |
| Mishearing blocks the learner | Show what was heard; tapping always works | **This sprint** |
| No speech offline | Queue the choice offline, and offer on-device speech where the phone has it | Later |
| isiZulu and isiXhosa speech quality | Add a speech service that handles them well, then switch it on per language in HQ | Later |

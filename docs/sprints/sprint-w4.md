# Sprint W4: avatar intros, animated explainers, flashcards and recaps

The simulators teach by doing. W4 makes the **course side** something learners open on the taxi home:
- short animated explainers instead of walls of text;
- a friendly presenter who introduces each lesson;
- flashcards that come back just before you would forget them;
- a recap that tells you what to practise.

Everything works on a budget Android phone, offline, in four languages, and on little data.

## Requirements
1. **Animated explainer block**:
   - Up to 6 scenes. Each scene has a picture from a built-in icon library (tools, devices, people, safety, money, data…), a short caption and an optional highlight word.
   - Scenes animate in (motion, not video) and are read aloud by the natural voices from W2, or by the device voice.
   - It auto-advances with the narration, and learners can pause, step back or replay.
   - It costs a few kilobytes, not megabytes of video.
2. **Avatar intro block**:
   - The presenter introduces the lesson in about 30 seconds.
   - With an avatar provider key in HQ Settings (HeyGen first; the slot also fits Synthesia), HQ makes a real presenter video from the script with one click. The video is queued, stored as a content asset, and has a low-data version.
   - Until then, and for learners on data saver, an **animated narrator** speaks the script: an original illustrated character whose mouth moves with the voice, with captions.
   - The narrator costs no data beyond the voice clip.
3. **Flashcards**:
   - Cards come from lessons in two ways:
     - authored **cards blocks**, each card with a front and a back;
     - **automatically** from every check question: the question, with the answer and why on the back.
   - Spaced repetition (Leitner boxes) per learner: 0, 1, 3, 7, 14 and 30 days.
   - **Daily review:** cards due today plus up to 5 new ones. Flip a card, then "Again" or "Got it". Shown in the learner's language.
   - XP for reviewing (capped per day). A review day counts toward the streak.
   - Works offline in the app: reviews queue on the phone and sync later, and sending the same review twice is safe.
4. **Recap**, on the learner's home:
   - cards due;
   - "This week you learned": key points from the latest lessons;
   - **"Practise next"**: the weakest outcome, with its lesson and simulator.
   - Every lesson ends with a "You learned" summary of its key points.
5. **Course Studio:**
   - HQ can author all three new blocks.
   - AI drafting adds an explainer and a cards block to new drafts.
   - The new blocks are translated by the same flow as existing blocks.
6. **POPIA:**
   - only content text goes to the avatar and voice services;
   - review data stays in the provider's tenant (RLS).

## What market leaders do

| Leader | What they do | Weaknesses for our learners |
|---|---|---|
| **Duolingo** | Bite-size lessons, spaced repetition, streaks and characters | Language learning only; little job content; heavy app |
| **Quizlet** | Flashcards, Learn mode, AI-made sets | Generic cards, not tied to outcomes or practicals; ads and paywall; online-first |
| **Anki** | Strong spaced repetition | Hard to use; no guidance on what to study |
| **Synthesia, HeyGen** (avatar video courses) | Realistic presenters from a script | Video is heavy on data, passive, and costly per minute; mostly English |
| **Articulate Rise, iSpring** | Polished course blocks | Built for desktop; weak offline; quizzes don't drive revision |
| **Kahoot!** | Fun group quizzes | No personal revision schedule |

## Gaps we fill and best recommendations

| Gap | What we build | When |
|---|---|---|
| Video presenters cost data that learners don't have | An animated narrator with a mouth synced to the voice; a real avatar only where HQ chooses, with a low-data version | **W4.1–W4.3** |
| Explainer videos are heavy and English-only | Motion scenes drawn on the phone from text, in 4 languages | **W4.2** |
| Flashcards are generic and disconnected from skills | Cards come from the lesson's own checks and outcomes; "Practise next" links them to the simulator | **W4.1** |
| Revision depends on learner discipline | Daily review with XP and the streak, and cards come back before you forget | **W4.1–W4.3** |
| Offline breaks revision | Reviews queue on the phone and sync later | **W4.3** |
| Authors write cards by hand | Cards made from checks automatically, plus AI drafting of explainers and cards | **W4.1** |
| Long lessons leave nothing behind | A "You learned" summary and a weekly recap | **W4.2** |

**Game-like additions**
- **Card flip:** cards flip with a 3D animation and the learner swipes or taps to answer.
- **Combo counter:** "5 in a row!".
- **Celebration:** when the session ends, confetti and the XP gained.
- **Presenter reactions:** the narrator nods at the end of the intro.

## Sub-sprints

| # | What | Done when |
|---|---|---|
| **W4.1** | **API**<ul><li>new blocks (explainer, avatar, cards);</li><li>the flashcard deck, made automatically from checks and cards blocks;</li><li>Leitner reviews (offline-safe, XP, streak day);</li><li>the recap;</li><li>avatar provider settings and a queued HeyGen job;</li><li>AI drafting of the new blocks</li></ul> | Tests |
| **W4.2** | **Web**<ul><li>the explainer player;</li><li>the animated narrator and avatar video;</li><li>cards in lessons and the Daily review (flip, combo, XP);</li><li>the "You learned" summary;</li><li>the recap on home;</li><li>Studio editors and the avatar button</li></ul> | Tests; budgets |
| **W4.3** | **App**<ul><li>the same blocks;</li><li>the Daily review with an offline queue;</li><li>the recap on home</li></ul> | Tests; bundle budget |
| **W4.4** | Demo content (an explainer, an intro and cards in the flagship lessons); the browser journey runs a review; report | Report merged |

## Honest limits
- The real avatar video needs Srini's HeyGen (or Synthesia) account key in HQ Settings. Until then, every intro uses the animated narrator.
- The animated narrator is an original illustration. It is meant to be friendly, not photo-real.

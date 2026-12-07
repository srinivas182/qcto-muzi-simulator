# Sprint W4 report: avatar intros, animated explainers, flashcards and recaps

## What learners get
**A lesson now opens like a show, not a page of text**
- **A presenter intro:** Thandi or Sipho, two original illustrated presenters.
  - The presenter blinks, and their mouth moves while speaking. Captions show the words, and the voice is the natural voice from W2, or the phone's own voice.
  - It costs no data beyond the voice.
- **Real presenter videos:** once HQ adds a HeyGen key, one click in Course Studio turns the intro into a real presenter video. The video is queued, stored, and dropped into the lesson draft. Learners on data saver still get the narrator.
- **An animated explainer:** 2–6 scenes.
  - Each picture springs in with a pulse ring, and its key word is highlighted in the caption.
  - Each scene is read aloud. When the voice ends, the next scene follows.
  - Learners can go back, pause or replay.
  - Pictures are drawn on the phone from a 48-icon library, so a whole explainer is a few kilobytes.
- **Flashcards in the lesson:** cards that flip in 3D.
- **"You learned":** the lesson's key points again at the end.

**Daily review (web and app)**
- Cards due today come first, then up to 5 new ones from lessons the learner has finished.
- Every quick check becomes a card automatically, alongside authored cards.
- How to review: flip, then **Again** or **Got it**. Swiping right or left also works, and on the web, space and the 1 and 2 keys.
- A missed card comes back at the end of the session. Cards learners know come back rarely (1, 3, 7, 14, then 30 days).
- Rewards: a **combo counter** ("5 in a row!"), confetti at the end, and XP (1 per card, up to 20 a day). **Reviewing keeps the streak alive.**
- **Offline:** reviews wait on the phone and sync later. Sending the same review twice is safe.

**Recap on the class page (web and app)**
- Cards to review.
- **Practise next:** the weakest outcome, with its simulator and lesson.
- **This week you learned:** key points from the latest lessons.

**Course Studio (HQ)**
- Editors for the three new blocks: the presenter, explainer scenes (picture, caption and highlight) and cards.
- A "Make presenter video" button.
- Translation of the new blocks through the existing flow.
- **AI drafting** now writes a presenter intro, an explainer and a cards block into new lessons.

**HQ Settings → Presenter videos:** the HeyGen key (write-only), and each presenter's avatar and voice ids.

**Demo:** the two flagship Technical Support lessons now have a presenter, a 5-scene explainer and 4 cards each.

## Checks
| Check | Result |
|---|---|
| API | **340 tests pass.** They cover:<ul><li>cleaning the new blocks: unknown icons fall back and the presenter is checked;</li><li>cards made from checks and cards blocks, with new cards only from finished lessons;</li><li>Leitner timing: 1 day, then 3; "Again" goes back to box 0;</li><li>sending a review twice is ignored, and XP and the streak day are counted;</li><li>wrong card ids are refused, and another learner gets a 404;</li><li>the recap;</li><li>the explainer is read scene by scene;</li><li>the HeyGen video: no key gives a 422; the settings are write-only; the job is queued, starts, polls, downloads, stores the asset, updates the draft and is audited.</li></ul> |
| Web | **193 tests pass**:<ul><li>the narrator, explainer scenes and highlight, the card flip, and "You learned";</li><li>the Daily review: grading, the missed card coming back, the reviews sent, the offline queue;</li><li>the recap links.</li></ul> |
| App | **62 tests pass**:<ul><li>the lesson's presenter, explainer, cards and "You learned";</li><li>the Daily review with no signal, saved on the phone;</li><li>the footer on the new screen.</li></ul> |
| Browser journey | Thandiwe opens "Working safely inside a PC", sees Sipho and the explainer, answers the checks, finishes, then flips and answers a card in the Daily review. **4 of 4 journeys pass** |
| Budgets | First load 162.3 KB of 170. App bundle 3.45 MB of 3.5: more web-only text is now dropped from the app at build time |

## Gaps we fill and best recommendations
| Gap against the leaders | Done, or recommended next | When |
|---|---|---|
| Avatar video is heavy and costly (Synthesia, HeyGen courses) | The animated narrator at zero data; a real avatar only where HQ wants it | **Done** |
| Explainer videos are heavy and English-only | Motion scenes drawn on the phone, read aloud in 4 languages | **Done** |
| Generic flashcards (Quizlet, Anki) | Cards made from the lesson's checks and outcomes, tied to "Practise next" | **Done** |
| Revision depends on discipline | Daily review with combo, XP and the streak | **Done** |
| Offline breaks revision | A queue on the phone and a safe resend | **Done** |
| Long lessons leave nothing | "You learned" and the weekly recap | **Done** |
| The presenter looks the same in every language | A voice and look per language for the real avatar | When Srini sets up HeyGen |
| A low-data version of real avatar videos (the narrator is used today) | Transcode a 240p copy on the server (ffmpeg) | W6 |
| A "cards due" push reminder | Native push | Sprint 12 |
| Cards for scenario mistakes ("you picked X: the right move is Y") | Auto-cards from each learner's own wrong moves | W6 |

## Honest limits
- **A real presenter video needs the HeyGen key and avatar ids in HQ Settings.** Until then, every intro uses the animated narrator, by design.
- **The narrator's mouth moves while speaking. It is not phoneme lip-sync.**
- **On the phone, a real presenter video opens in the phone's video player** rather than inside the lesson. This keeps the app small.

## Next
Sprint 10: provider websites and online enrolment.

# Sprint: Presenter script with AI (13 Dec 2026)

This is step 2 of the plan Srini approved on 13 Dec 2026. Srini's feedback:

- an AI draft for the presenter intro instead of copy-pasting;
- the Save button sits at the top, away from the block being edited;
- "Make presenter video" said "Save your changes first."

## What market leaders do

- **Synthesia, HeyGen:** an "AI script writer" turns a prompt into a script inside the video editor. You then render the video.
- **Articulate Rise AI Assistant, Docebo Shape:** draft lesson text from a prompt or a document. Rise autosaves continuously.

## Their weaknesses for our users

- Script writers in avatar tools do not know the lesson. You paste the context in and copy the script back out to the LMS.
- None of them write for South African learners reading English as a second language, or keep to QCTO outcomes.
- LMS tools that do not autosave lose work, or block actions until you save.

## What we built

- **✨ Write with AI** in every presenter block (when AI is set up).
  - It writes the presenter's words from the lesson's title, aim, outcomes and teaching text: 60 to 90 words in plain South African English, in the chosen presenter's voice.
  - The script lands in the text box for the author to read and edit. Nothing is saved until they save.
  - It asks before replacing words already there.
  - API: `POST /api/v1/platform/activities/{id}/avatar-script {presenter}`, rate-limited to 20 a minute and audited. Only lesson content is sent; no learner data.
- **Make presenter video saves first.** If there are unsaved edits, it saves them and then starts the video. It is disabled while the script is empty.
- **A presenter intro goes to the top** of the lesson when added; other blocks still go to the end.
- **A save bar under the blocks**, "You have unsaved changes. · Save changes", stays in view while there are edits.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Avatar script writers don't know the lesson | Script written from the lesson's own outcomes and text | This sprint |
| Copy-paste between tools | Script lands in the block, ready to edit | This sprint |
| "Save first" errors | Make video saves for you; save bar beside the work | This sprint |
| Intro added at the bottom | Presenter intro inserted at the top | This sprint |
| One video at a time | Launch "with presenter videos" makes every lesson's intro and video in one go | Next sub-sprint |
| Translated presenter videos | isiZulu/isiXhosa/Afrikaans scripts and videos per language | Proposed for later |
| Publish also says "save first" | Publish saves first too | Proposed for later |

## Checks

- API: `LessonStudioTest` presenter-script test (the presenter's name and lesson text are sent, no email addresses, nothing saved, unknown presenters refused).
- Web: a test for intro at the top, the AI script, and save-then-make in that order. The full suite passes (256).

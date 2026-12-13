# Sprint: Launch with presenter videos (13 Dec 2026)

This is step 3 of the plan Srini approved on 13 Dec 2026. Srini asked for a "with presenter videos" tick-box on Launch: "i will not select, so all videos in course go at one time".

## What market leaders do

- **Synthesia, HeyGen:** bulk or API generation from many scripts. Each script is still written by hand, and the videos are downloaded and uploaded to the LMS one by one.
- **Docebo Shape, Coursebox AI:** generate a course with AI narration (text-to-speech) for every lesson in one go. No presenter avatar, or avatars only on premium plans.

## Their weaknesses for our users

- Bulk avatar video needs a script per lesson and moving files between tools. Nothing connects a video back to its lesson.
- Course generators narrate, but learners on QCTO programmes respond better to a South African presenter they can see.
- Nothing keeps lessons live while the videos are being made.

## What we built

- **A "with presenter videos" tick-box** beside Launch, ticked by default.
- With it ticked, Launch adds a fifth step, **"Presenter intro and video for every lesson"**. For every live lesson of the published version that has no presenter video made or being made, a background job:
  1. writes the intro with AI from the lesson (the same writer as "Write with AI"; only lesson content is sent);
  2. puts the intro at the top;
  3. publishes the lesson again in a pilot programme, so the narrator speaks it straight away;
  4. starts the video.
- When a video is ready, a live lesson in a pilot programme is published again by itself, so learners see the video without anyone clicking Publish.
- **Safe to run again:** lessons whose video is made or being made are skipped. Lessons drafted by the AI in the same launch get their video from that draft, and are marked as being made at once so they are not counted twice.
- **No video service set up:** the intros are still written (the narrator speaks them). The step says to add the key in HQ Settings and run again.
- **Reviews stand when a video is added:** attaching a made video to a presenter block no longer counts as new text, so an expert's review is kept. A new or changed intro still needs review. In a pilot the lesson stays live, awaiting the expert.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| A script per lesson by hand | AI writes every intro from its lesson | This sprint |
| Videos moved between tools | Video stored with its lesson and published by itself (pilot) | This sprint |
| Paying twice for the same video | Made or being-made videos skipped; new lessons marked at once | This sprint |
| Reviews lost when a video arrives | A made video is not new text; reviews stand | This sprint |
| Progress of many videos | A "videos made N of M" counter on the Launch card | Proposed for later |
| Spend control | Show the estimated video minutes and cost before launching with videos | Proposed for later |
| Videos per language | isiZulu/isiXhosa/Afrikaans intros and videos | Proposed for later |

## Checks

- API: `ProgrammeLaunchTest` launch-with-videos test.
  - Every live lesson without a video gets an AI intro at the top, stays published, and has its video started.
  - A lesson with a video is left alone.
  - Running again starts nothing new.
  - Full suite: 393 passed.
- Web: the Launch tick-box is ticked by default and sends `videos: true`; the fifth step is shown.

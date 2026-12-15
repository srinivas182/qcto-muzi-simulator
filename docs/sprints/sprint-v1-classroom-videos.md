# Sprint V-1: classroom videos for every lesson (15 Dec 2026)

Srini, 15 Dec 2026: every course needs full classroom videos, made automatically. "Write with AI" writes the script,
"Make video" makes the video. Before it starts, HQ sees how long the video will be and what HeyGen will charge, and
confirms. If the HeyGen balance is too low, it says so and does not start. No manual steps.

## What market leaders do
- **Synthesia, HeyGen (web studio):** multi-scene videos with an avatar and slides, but every scene is set up by hand.
  You see the cost only after rendering, or as credits used.
- **Coursebox, Docebo Shape, Mindsmith:** an AI course with text-to-speech narration over generated slides. There is
  no presenter, or an avatar only on premium plans. There is no check against a video budget.
- **Colossyan:** scenario videos with avatars. Scripts are written by hand per scene, and credits are paid per minute.

## Their weaknesses for our users
- Building a 10-minute classroom video by hand takes hours per lesson. Doing it for hundreds of QCTO lessons isn't
  realistic.
- Nobody shows the cost and the remaining balance *before* rendering, so a long video can fail half-way or overspend.
- An avatar for the whole lesson is expensive (Avatar IV is $6 a minute). Slides only, with no presenter, feel cold.
- The video isn't tied to the lesson, the outcomes or the provider's own material.

## What we built
- **Classroom video block** (`classroom`) in a lesson: up to 16 scenes, each one of these:
  - **presenter on camera** (title layout), or
  - **a slide with the presenter's voice**: title, points, steps, common mistakes (wrong way and right way), or a
    quick check (the question, then the answer marked).

  Each scene keeps what the slide shows and what the presenter says. HQ can edit any scene.
- **Classroom video: write with AI** (top of Course Studio, and on the block). It writes the whole script, about
  1,100 to 1,500 spoken words (8 to 11 minutes), from three sources: the lesson, its QCTO outcomes and the
  provider's own material (SS-2). The scenes come in this order:
  1. presenter opening;
  2. what you will be able to do;
  3. what it is;
  4. why it matters at work (a South African story);
  5. the steps;
  6. a worked example;
  7. common mistakes;
  8. tips;
  9. a quick check, then its answer;
  10. presenter recap;
  11. now practise it (the right simulator).

  The script is saved into the lesson. Only lesson content goes to the AI.
- **Make video** opens a check first:
  - the **length** (presenter minutes and slide minutes);
  - the **estimated HeyGen cost**;
  - the **live HeyGen balance** (`GET /v3/users/me` → wallet).

  If the balance is under the estimate plus 10%, the box says **"Your HeyGen balance is not sufficient: $X available,
  about $Y needed. Top up in HeyGen, then try again."** and Confirm is disabled. The server checks again on Confirm.
- **Confirm** starts one background job. The job does this:
  1. draws every slide on the server (`SlideRenderer`: GD with the bundled Poppins fonts, 1280×720);
  2. uploads the slides to HeyGen (`POST /v3/assets`);
  3. starts **one HeyGen studio video** (`POST /v3/videos`, `type: studio`): presenter scenes are the avatar on camera,
     slide scenes are the slide with the presenter's voice, and SRT captions are asked for;
  4. checks back every minute;
  5. stores the MP4 with the lesson (up to 500 MB);
  6. records its length and **real cost** (the change in the balance);
  7. in a pilot programme, publishes a live lesson again, so learners see it at once.

  A second click while it is being made is refused, so a video is never paid for twice.
- **Learners:** the video plays at the top of the lesson on the web. On data saver it waits for a tap. The phone app
  opens it in the phone's player.
- **Rates** are HQ settings with HeyGen's published prices as defaults:
  - presenter on camera: `classroom.rate_presenter`, $0.10 a second;
  - slide narration: `classroom.rate_slide`, $0.0333 a second, the higher narration price, so the estimate errs on
    the safe side.

  After the first videos, compare the real cost shown on the block, and lower the slide rate if HeyGen charges less.

## Gaps we fill and best recommendations
| Gap against the leaders | Recommendation | Status |
|---|---|---|
| Hours of hand work per video | AI writes the whole classroom script from the lesson, outcomes and provider material | V-1 (done) |
| Cost seen only after rendering | Length, estimated cost and live balance before Confirm; refused when the balance is too low | V-1 (done) |
| Avatar for the whole lesson is expensive | Presenter on camera only for opening and recap; slides with the presenter's voice for the teaching | V-1 (done) |
| Video not tied to the lesson | One video per lesson, stored with it, published by itself in a pilot | V-1 (done) |
| Real spend unknown | Real cost per video from the balance change, shown on the block and audited | V-1 (done) |
| One lesson at a time | "All lessons" for a programme: total length, cost and balance check, then every video in a queue | V-2 (proposed) |
| Big downloads on phones | A low-data copy (360p) for data saver; captions shown under the video | V-2 (proposed) |
| English only | isiZulu, isiXhosa and Afrikaans scripts and voices | Later |
| Fixed rates | HQ Settings screen for the two rates, and auto-adjust from real costs | V-2 (proposed) |

## Checks
- API (`LessonStudioTest::test_v1_classroom_video_...`):
  - AI script into a classroom block;
  - no key means it can't start;
  - a low balance is refused, with the message;
  - enough balance gives one studio video: presenter, slide, slide, slide, presenter, with the right avatar, voice
    and uploaded slides;
  - a second click is refused;
  - the MP4 is stored, with its length (512 s) and real cost ($12.35).
- Web (`courseStudio.test.tsx`): the estimate box shows the length, the split, the cost and the balance. It shows
  the alert and keeps Confirm disabled when the balance is too low, and Confirm sends the block.
- Local: Pint, PHPStan, API and web suites, lint, build. First load is 169.1 KB (limit 170 KB).

## V-1d: the estimate follows HeyGen's real prices (15 Dec 2026)
Srini: "show the correct value; one or two dollars difference is fine, a big difference does not work."
The first estimate was $25.91 for a 10-minute video, against a $12 balance, using flat safe rates. Now:
- **Presenter scenes** are priced at HeyGen's published API rate for the presenter's own look. The look's type
  (studio avatar, digital twin or photo avatar) is read live from HeyGen (`GET /v3/avatars/looks/{id}`), and the
  engine is the HQ choice when the look supports it, Avatar III being the cheapest. Rates per second:

  | Engine | Digital twin | Studio avatar | Photo avatar |
  |---|---|---|---|
  | Avatar III | $0.0167 | $0.0167 | $0.0433 |
  | Avatar IV | $0.0667 | $0.0667 | $0.05 |

  The same engine is sent to HeyGen for the presenter scenes, so the price and the video match.
- **Slide scenes** are priced at HeyGen's speech rate ($0.000333 a second).
- **Learning from real videos:** after each video, the real cost (the balance change) is compared with the estimate.
  Later estimates are corrected by the running average, and the box says how many real videos it was checked
  against.
- **Never half-made:** HeyGen refuses a video it cannot pay for before it starts, and refunds a failed render. The
  platform also checks the balance first, with a 5% margin. A failed video cannot be resumed: making it again is a
  new, full video, and the box says so.

## V-2: every lesson of a programme in one go, a low-data copy and captions (15 Dec 2026)
### What the leaders do, and their gaps
- **Synthesia and HeyGen bulk/API:** you can submit many videos, but there is no view per course of what is missing,
  and no total cost before starting.
- **LMS course builders (Coursebox, Docebo):** whole-course generation, but narration only, no budget check, and no
  low-data versions for phones on prepaid data.

### What we built
- **Programme → "Classroom videos" tab** (on a published programme):
  - every lesson with its video's state: no script, writing the script, script ready, being made, ready or failed
    (with HeyGen's reason), its length, and its estimate;
  - the list refreshes by itself while scripts are written or videos are made.
- **1. Write all scripts with AI:** queues the AI for every lesson that has no classroom script (`WriteClassroomScript`
  jobs). Lessons that already have one are left alone.
- **2. Make all videos:** one check of the total length and cost of every video still to make against HeyGen's live
  balance. Then Confirm starts one video per lesson that has a script and no video. It is refused with the "not
  sufficient" message when the balance does not cover them all, and nothing is ever started twice.
- **Low-data copy:** after a video is made, the server makes a 360p copy with ffmpeg (now in the image). Learners on
  data saver get it on web and phone.
- **Captions:** HeyGen's subtitles (SRT) are turned into WebVTT and stored with the lesson. The web player shows them
  as English captions.
- **`<domain>/admin`** (and `/hq`) opens the HQ sign-in at `admin.<domain>` (V-2a, Caddy).

### Gaps we fill and best recommendations
| Gap | Recommendation | Status |
|---|---|---|
| No course-level view of missing videos | Classroom videos tab with every lesson's state | V-2 (done) |
| Cost of a whole course unknown | One total and balance check before Make all | V-2 (done) |
| Big downloads on prepaid data | 360p copy on data saver | V-2 (done) |
| Learners in noisy places or with hearing loss | Captions from HeyGen's subtitles | V-2 (done) |
| Plain slides | A real picture on each slide (free stock photos chosen by AI, and our own 3D simulator shots), and points that appear as they are said | Proposed V-3 (free) |
| Presenter only at the start and end | Optional presenter in a corner on every slide, extra cost shown first | Proposed V-3 (option) |
| English only | isiZulu, isiXhosa and Afrikaans scripts, voices and captions | Later |

### Checks
- API (`test_v2_classroom_videos_...`): the overview lists lessons and totals; "write all" queues only lessons with no
  script; "make all" is refused without a key; with a balance it starts one video and nothing twice. SRT to WebVTT is
  tested, and so are the captions and low-data copy on a made video (V-1 test).
- Web: the tab shows the total, the balance and the states; Write all and Make all (with Confirm) call the API.

## V-3: engaging slides — pictures, points that appear as they are said, presenter only at the opening (15 Dec 2026)
Srini: "include A, B and D, default video generation for all; C not needed. The presenter at the end makes no sense;
it can just end with thanks without the presenter."

### What the leaders do, and their gaps
- **Synthesia and HeyGen templates:** stock media and animated text, but placed by hand scene by scene.
- **AI course builders:** one stock image per lesson, static text, and no link to the job the learner will practise.

### What we built (default for every new classroom video)
- **A: a real picture on every slide.**
  - The AI writes 3 to 6 plain search words per slide ("picture"); HQ can change them on the scene.
  - The server finds a **Pexels** stock photo (free for commercial use, credited small on the slide).
  - Check slides have no picture, so the question stays clear.
- **D: an AI picture only when stock has none** (OpenAI `gpt-image-1`, low quality, 1536×1024, about $0.02).
  - The prompt asks for a realistic South African workplace photo with no text, logos or recognisable people.
  - If HQ has only the OpenAI key, the estimate adds $0.02 per slide.
- **B: moving slides.** Each slide is rendered by ffmpeg on our server as a short clip:
  - the picture zooms slowly (in its panel, or behind a title);
  - the points appear one by one, spread over the scene's spoken length.

  The clip is uploaded to HeyGen as a narrated **video scene** with `fit_to_scene`, so HeyGen fits it to the
  presenter's voice. Without ffmpeg the slide falls back to a still picture slide.
- **Presenter only at the opening:** the AI script now has the presenter on camera for scene 1 only. The recap is a
  "Key points" slide, and the video ends on a "Thank you" slide (picture behind the title) that names the simulator
  to practise in. This makes each video cheaper (about 1 minute of presenter time).
- **HQ → Settings → Pictures for classroom videos:** Pexels key and OpenAI key, write-only (last four shown).
- **The queue waits longer:** the worker timeout is 1,800 s and the queue's retry is 1,900 s, so drawing the moving
  slides is never cut short or started twice.

### Gaps we fill and best recommendations
| Gap | Recommendation | Status |
|---|---|---|
| Plain text slides | Real picture per slide, chosen by AI from the script | V-3 (done) |
| Stock has nothing for local scenes | AI picture fallback, cost shown first | V-3 (done) |
| Static slides | Points appear as they are said; slow zoom on the picture | V-3 (done) |
| Presenter recap adds cost and repetition | Presenter only at the opening; recap and thanks as slides | V-3 (done) |
| Pictures of our own simulators | Screenshots of the matching 3D simulator step on practical slides | Proposed for later |
| Picture review | HQ sees and swaps a slide's picture before making the video | Proposed for later |

### Checks
- `SlidePicturesTest`:
  - the keys are write-only;
  - stock photos come first, with credit;
  - an AI picture is used only when stock is empty, and the prompt says no logos;
  - the reveal times are tested;
  - a real moving clip is rendered with ffmpeg;
  - a still slide with a picture is drawn.
- The V-1 test now expects moving video scenes with `fit_to_scene` when the server has ffmpeg.

## V-3c: Pixabay for stock photos, and "How to connect" on every integration (15 Dec 2026)
- Pexels has paused new API keys, so the free stock source is now **Pixabay**:
  - the key is free and shown straight away once signed in;
  - photos are free for commercial use;
  - slides are credited "Image: name / Pixabay".

  Order: Pixabay, then Pexels (existing keys only; its field shows only when a key is saved), then an AI picture.
- Srini: "it doesn't guide me how to connect". Every card under HQ → Integrations now has numbered **How to connect**
  steps, open until the service is connected, with a link to the provider's own key page:
  - AI provider: Claude Console → Settings → API keys;
  - Presenter videos: HeyGen API keys, and the note that the API balance is separate from a subscription;
  - Pictures: Pixabay, with OpenAI for the AI fallback;
  - Voices: Azure portal Speech resource, and ReadSpeaker;
  - Email: Brevo.

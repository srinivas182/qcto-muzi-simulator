# Sprint A6: HeyGen v3, video quality choice, and grouped HQ Settings

**Asked for (Srini, 11 Dec 2026):**
1. "HQ settings can be grouped by category and filter; now it's an unlimited scroll down, difficult to find."
2. "HeyGen key added, but I can't find presenters for Thandi or Sipho." The picker showed: *GET /v2/avatars has been retired. Use GET /v3/avatars instead.*

## What changed at HeyGen
HeyGen moved its API to v3:
- looks: `GET /v3/avatars/looks`, paged with `next_token`; the look id is the `avatar_id`;
- voices: `GET /v3/models/audio/voices`, with `type=public|private`;
- making a video: `POST /v3/videos` with `type: avatar`, `aspect_ratio`, `resolution`, `engine`;
- video status: `GET /v3/videos/{id}`.

The v2 list endpoint is retired. We moved **everything** to v3 (picker, making videos, checking status), not just the list, so the older endpoints can't break the next video either.

## What we build
- **HeyGen v3 everywhere:**
  - the picker lists our own finished copies (trainer copies, marked **Yours**) first, then up to 600 of HeyGen's public looks;
  - voices: our own active voice copies plus English public voices;
  - cached for 6 hours per key.
- **Video quality:**
  - **Standard** (Avatar III, the cheapest per minute; the default) or **Lifelike** (Avatar IV, several times the price).
  - A look that only supports Lifelike (tagged **Lifelike only** in the picker) uses it anyway.
  - If HeyGen refuses the engine for a look, we ask once more with Avatar IV. HeyGen refuses before making anything, so nothing is charged twice.
  - Without our choice HeyGen would default to Avatar IV, and to Avatar 6 from 1 January 2027, so the cost now stays under our control.
- **HQ Settings, grouped:**
  - a menu grouped by category: **AI and content** (AI provider, Voices, Presenter videos) and **Messages** (Email);
  - a **Find a setting** box that matches names and keywords such as "heygen", "smtp" or "azure";
  - one section at a time, so no long scroll;
  - links such as `#avatar` from the setup checklist open their section;
  - the presenter boxes now have room: key on its own row, Thandi and Sipho side by side.
- **Test fixes:** three web tests looked for HQ text before it had loaded (the cause of an earlier CI flake). They now wait for it.

## Gaps we fill and best recommendations
| Gap | Status |
|---|---|
| Picker works with HeyGen's current API | **Done (A6)** |
| Cost control: Standard by default, Lifelike by choice | **Done (A6)** |
| Settings easy to find (groups and search) | **Done (A6)** |
| Show the estimated cost per minute for each quality, from HeyGen's live prices | Proposed |
| Watch HeyGen's changelog (they deprecate endpoints) and warn HQ before an endpoint is retired | Proposed |
| As more settings arrive (payments, storage), add groups such as "Money" and "Security" | Proposed (the menu is ready for them) |

## Checks
- API: 372 tests passed, including the v3 request shape, paging, own looks and voices, caching, the engine fallback and the engine setting. PHPStan and Pint clean.
- Web: 218 tests passed; lint, typecheck and build clean. First load is 163.3 KB.
- Screenshot check of HQ Settings, with the Presenter videos section open.

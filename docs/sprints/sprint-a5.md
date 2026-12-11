# Sprint A5: Choose presenters by clicking (no ids, no terminal)

**Asked for (Srini, 11 Dec 2026):**
- "Why can't we enter the key in admin settings, why should we choose this from the terminal?"
- "How can we make it easy: we set up the key, then either we plan for a clone or use a HeyGen presenter?"

## Goal
Set the HeyGen key once in HQ → Settings → Presenter videos. Then pick each presenter's face and voice from HeyGen's own list, with photos and voice samples. Nobody types or looks up ids.

## Recommendation (stock presenters or trainer copies)
- **HeyGen's ready-made presenters for Thandi and Sipho**, the standard presenters every academy sees. They are ready at once, need no consent paperwork, and cost the same per minute.
- **Copies of real people only through Trainer presenters (A4)**: per academy, with the person's signed consent, withdrawal and an end date. A trainer's copy recorded in our HeyGen account appears in the **same picker**, so HQ clicks it instead of typing ids.

## What market leaders do
| Leader | Choosing a presenter | Weakness for us |
|---|---|---|
| HeyGen / Synthesia web apps | A gallery with photos and voice samples | Only inside their own app; integrations ask for ids |
| LMS plug-ins (e.g. for Moodle) | Paste an avatar id | Ids are found through the API or by trial and error |

## What we build
- `GET /api/v1/platform/settings/avatar/catalogue` (HQ, `settings.manage`, 20 a minute):
  - uses the saved key to list HeyGen's avatars (id, name, gender, photo, preview video);
  - lists English, multilingual and unlabelled voices (id, name, language, gender, sample). Unlabelled voices are kept so a trainer's own voice copy shows up;
  - cached for 6 hours per key;
  - a clear message if there is no key yet or HeyGen refuses.
- **HQ → Settings → Presenter videos (HeyGen):**
  - each presenter shows the chosen photo, name and voice, with a **Choose** button;
  - the picker opens on the presenter's gender, has search, a photo grid and voice samples to play, then **Use for Thandi**;
  - "Enter ids instead" stays as a fallback. Synthesia keeps its id fields: its API has no presenter list.
- **HQ → Trainer presenters:** **Choose** opens the same picker (all genders), so a trainer's copy is clicked to make the trainer ready.
- The settings answer now includes the chosen HeyGen ids (`looks`). These are not secret; the key itself is never sent.

## Gaps we fill and best recommendations
| Gap | Status |
|---|---|
| Pick presenters with photos and voice samples, no ids | **Done (A5)** |
| Same picker for trainer copies | **Done (A5)** |
| Play the avatar's preview video in the picker | Proposed |
| A 10-second test clip of the chosen face and voice before saving | Proposed (costs a few cents per try) |
| A presenter picker for Synthesia (needs a presenter list from their API) | Proposed |

## Checks
- API: `test_a5_hq_picks_presenters_from_heygens_own_list_without_typing_ids` covers the no-key message, the mapping, English-only voices, caching and saving.
- Web: `presenterPicker.test.tsx` covers opening on the gender, keeping an unlabelled voice copy, and saving the chosen face and voice.
- PHPStan, Pint, lint, typecheck, tests, build and size budgets.

# Sprint A4: Trainer presenters (an academy's own trainers present its lessons, with consent)

**Asked for (Srini, 11 Dec 2026):** "If Muzi needs, can we create clone videos of trainers as well?", then "Yes, that's a good add-on. Complete it in one sprint."

## Goal
An academy's own trainers present its lesson intros instead of the stock presenters (Thandi and Sipho). The academy's learners see their own lecturer; no other academy ever does. A video copy of someone's face and voice is **biometric information**, which POPIA treats as special personal information. So consent comes first, can be withdrawn at any time, and withdrawal takes effect immediately.

## What market leaders do
| Leader | What they offer | Weakness for us |
|---|---|---|
| HeyGen | Digital twins: the person records themself and the copy is made in minutes. Creating copies through the API is an Enterprise feature | No record of consent, end dates or withdrawal. That is left to the customer |
| Synthesia | Personal avatars on paid plans, with a consent video recorded in their studio | Their consent check covers the recording, not how a training provider uses the copy later |
| Colossyan, D-ID | Custom avatars | Same: no link to an academy's lessons or learners |
| LMSs (Moodle, TalentLMS) | Upload any video | No consent record, and no way to withdraw a person from every lesson at once |

## What we build
1. **Academy → Trainer presenters** (`/admin/presenters`, needs `academy.manage`):
   - Add a trainer: name, role, and the **signed consent** (PDF or photo, at most 10 MB, stored on the private disk and never on a public link). Also the date signed and an optional end date. Two confirmations are required: the trainer signed it themself, and the trainer knows they can withdraw and that their videos are then deleted.
   - Status: **Waiting for HQ** → **Ready** → **Withdrawn** or **Consent ended**.
   - **Who presents each programme:** for each licensed programme, choose the stock presenter or a ready trainer. Choosing a trainer makes their version of every published lesson intro, at most 80 per programme as a cost guard. The page shows the number of intros and the minutes of video before you choose. Choosing the stock presenter switches back at once.
   - **Withdraw** (a reason is required): the trainer leaves every lesson at once, their lesson videos are deleted, and HQ is asked to delete the copy at the service.
2. **HQ → Trainer presenters** (`/hq/presenters`, needs `settings.manage`):
   - Every academy's trainers, with **Read consent**.
   - HQ has the trainer record their copy in HQ's HeyGen or Synthesia account, then enters its look (`avatar_id|voice_id` for HeyGen, `avatar_id|background_id` for Synthesia) and makes the trainer ready.
   - After a withdrawal, a reminder stays until HQ confirms "I deleted the copy". A withdrawn trainer can't be made ready again; the academy adds them again with new consent.
3. **What learners see:**
   - In a programme the trainer presents, an intro that is ready plays the trainer's video, captioned "Presented by Mr Dlamini, your trainer". On the phone, the "Watch" link uses the trainer's name.
   - An intro that isn't ready, or whose script changed since, shows the stock presenter. The script's hash means an edited script never plays an old video.
   - English only, like the stock presenter videos. Offline packs pick the trainer's video up, because the pack's version changes.
4. **Consent end dates:** `presenters:expire` runs daily at 02:55. A consent past its end date withdraws the trainer in the same way.

## Security and POPIA
- **Tenant isolation:** all three new tables (`academy_presenters`, `presenter_programmes`, `presenter_videos`) have row-level security. The test checks that another academy sees nothing and gets 404.
- **Consent document:** private disk, downloaded only by the academy (`academy.manage`) or HQ (`settings.manage`), and never cached. It is **kept after withdrawal** as the record of what was agreed and when it ended.
- **Minimal data:** only the lesson script goes to the service. The look ids are hidden from the academy's API responses.
- **Audit trail:** `presenters.added`, `.activated`, `.assigned`, `.unassigned`, `.withdrawn`, `.expired` and `.copy_deleted`.
- **Withdrawal mid-way:** a video job that is still running stops without sending anything more once the trainer is withdrawn.

## Gaps we fill and best recommendations
| Gap against the leaders | Status |
|---|---|
| Consent record, end date and one-click withdrawal tied to the lessons | **Done (A4)** |
| A trainer only in their own academy; stock presenter everywhere else | **Done (A4)** |
| Edited scripts never play an old trainer video | **Done (A4)** |
| Cost shown before making (intros and minutes), with a cap per programme | **Done (A4)** |
| Bill the academy for its trainer videos (per minute on its invoice) | Proposed |
| Trainer presenters speaking isiZulu or isiXhosa | Proposed |
| Email HQ when a trainer is added or withdrawn (today it shows in HQ → Trainer presenters) | Proposed |
| A short "trainer video copy" consent template the academy can print | Proposed |

## Checks
- `test_a4_an_academy_trainer_presents_its_lessons_with_consent_and_leaves_them_on_withdrawal` covers:
  - the confirmations;
  - the pending-state block, and isolation from another academy;
  - HQ reading the consent, and checking the look;
  - the video made with the trainer's look;
  - the learner seeing the trainer;
  - withdrawal: the stock presenter comes back, videos are deleted, HQ confirms the copy deletion, and the trainer can't be reactivated;
  - consent expiry.
- Web: `presenters.test.tsx`, plus a screenshot check of the academy page. PHPStan, Pint, lint, typecheck, tests, build and size budgets.

## After deploying
1. HQ: keep the HeyGen key set (HQ → Settings → Presenter videos).
2. The academy adds a trainer with signed consent in Academy → **Trainer presenters**.
3. HQ reads the consent. The trainer records their copy in HQ's HeyGen account (in HeyGen: Avatars → create, with HeyGen's own consent step). HQ then enters `avatar_id|voice_id` in HQ → **Trainer presenters**.
4. The academy chooses that trainer for a programme. The intros take a few minutes each.

# Five more Technical Support jobs (13 Dec 2026)

Srini, 13 Dec 2026: "Yes complete it, make this program live with all, so I can login as learner to check sequence or learning journey". Together with the AI-drafted gap items from Launch, this completes the Technical Support simulator set: **38 hand-written jobs**.

## What leaders do, and their weaknesses

- **TestOut PC Pro and CompTIA labs:** good hardware and OS labs, but American scenarios, desktop-only, and no service-desk soft skills (consent, POPIA, write-ups).
- **Cisco Packet Tracer:** strong for networking, but there is no hands-on cabling; cables are drawn, not made.

## The new jobs

| Code | Job | Scene | Family / level | What it adds |
|---|---|---|---|---|
| TS-S34 | More memory for a slow laptop | Laptop bench (SO-DIMM model) | Real 3D repairs / medium | Diagnose memory pressure, check compatibility, fit an 8 GB SO-DIMM into a free slot or swap a 4 GB stick (two causes) |
| TS-S35 | Fix it from here, with permission | Service desk | Service desk tickets / medium | A remote support session: consent, private data on screen, add-in fault, prove it, close the session, write it up |
| TS-S36 | A company phone for a new manager | Service desk | Accounts and access / medium | Device management first, screen lock policy, sign-in app, then wipe a lost phone or wipe and reissue a returned one (two cases) |
| TS-S37 | A clean start for a broken Windows | Laptop bench | Hardware / tough | Back up with consent, check the backup, approved installer, drivers and updates, restore and prove |
| TS-S38 | Make the cable for the new desk | Office network corner (new cable and crimper) | Networks and connectivity / medium | Strip, T568B order, crimp, test; or find a split pair and re-crimp (two causes) |

## Scene changes

- **Laptop bench:** memory slot B can be empty (`ram-b`), and a new SO-DIMM (`ram-new`) lies on the mat. Both use the SO-DIMM model.
- **Office network corner:** a Cat6 cable (`cable-new`, which shows a clear plug once crimped) and an RJ45 crimping tool (`crimper`).
- Both scenes are unchanged for every other job: the new parts start hidden.
- The new parts are labelled in all four languages, with "Explore the bench" explanations.

## Going live

- The jobs load by themselves on deploy (`content:wave1`). Because Technical Support is in pilot, they go live straight away, awaiting expert review.
- Every class moves to the newest version, so learners see them without anyone doing anything.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Cables only drawn in other labs | Make, test and fix a real cable | This change |
| No consent and privacy in remote support | Consent, private data and closing the session are scored steps | This change |
| Mobile devices missing | Company phone set-up and remote wipe | This change |
| Reinstall labs ignore the user's files | Backup, check and restore are critical steps | This change |
| The laptop-with-cover-off model is not yet in a job | Use it for a "donor laptop" parts-swap job | Proposed for later |

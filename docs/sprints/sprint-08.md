# Sprint 8: attendance registers (QR, selfie and GPS) and staff tools in the mobile app

**Why:** Muzi asked for registers that can't be faked, replacing paper sheets signed at the centre and scanned for the SETA. Commitment C1 promised staff tools in the mobile app. Today:
- facilitators have a menu item for attendance that leads nowhere;
- staff using the app see only Home and Me;
- workplace days (logbook check-ins with a photo, confirmed by the mentor) already work, and are not part of this sprint.

## Requirements
- **The facilitator opens the register** for a class session from their phone or laptop and shows a QR code that changes every 30 seconds. A shared screenshot is useless a minute later.
- **The learner checks in from their phone:**
  - scans the code, or types the six-digit number under it;
  - takes a selfie;
  - the phone sends its location.
- **The server checks the code and the location:**
  - the code must be valid for the time of the check-in;
  - the location must be inside the centre's geofence, which centres already have (latitude, longitude, radius).
  - A check-in outside the fence, with no location, or late is **flagged for the facilitator, not refused**. Phones lose GPS indoors and the facilitator decides.
- **It works offline.** The check-in is queued on the phone with its code and time and sent when signal returns. The server accepts it if the code was valid at that time.
- **The live register:**
  - present, late, flagged and absent, with selfie thumbnails for flagged check-ins;
  - the facilitator can mark someone present or absent by hand, with a reason, and it is audited;
  - the facilitator closes the register.
- **Records and reports:**
  - export as CSV;
  - a register PDF in the shape providers file for QCTO and SETA audits, signed by the facilitator;
  - attendance % per learner and per class, on the class progress and the learner profile;
  - an "at risk" flag below 80%.
- **POPIA:**
  - consent at the first check-in;
  - the selfie is kept privately for the provider's chosen period (default 90 days, then deleted by a scheduled job), only to prove attendance;
  - **no face recognition** (biometric processing is special personal information; a person looks at the photo when it matters);
  - minimal data: one compressed selfie of about 30 KB.
- **The staff app.** The mobile app becomes role-aware for staff:
  - **facilitator:** today's sessions, start the register, show the QR, the live list;
  - **mentor:** workplace days to confirm;
  - **assessor:** runs to review, with a decision;
  - **manager:** a short dashboard.
- Tenant isolation (RLS), `/api/v1`, the locked footer, four languages, and the speed and size budgets all apply.

## What market leaders do

| Leader | What they do | Weaknesses for our providers and learners |
|---|---|---|
| **Paper registers** (most SA training providers today) | A sheet signed at the centre, scanned for the SETA | Easily forged ("buddy signing"), lost, illegible, retyped by hand for reports. No evidence a learner was there |
| **Moodle Attendance plugin** | QR check-in with a rotating code, passwords, IP limits | No location check, no photo, needs a good connection, and dated, fiddly screens for facilitators |
| **Canvas Roll Call, Google Classroom** | A teacher ticks names | Self-reported, nothing proves presence |
| **Workforce apps** (Deputy, Connecteam, Clockify) | Geofenced clock-in, selfie clock-in, some face recognition | Built for shifts, not classes. Face recognition is risky under POPIA. Priced per user in dollars. No QCTO register output |
| **SA learner-management systems** (various) | Registers inside the LMS | Mostly desktop data entry after the fact; little mobile, offline or anti-fraud |

## Gaps we fill and best recommendations

| Gap | What we build | When |
|---|---|---|
| Buddy signing and shared screenshots | A QR code that rotates every 30 s, plus geofence, plus selfie. Any one alone can be beaten; together they are hard to fake | **8.1–8.3** |
| Indoor GPS failures refused by strict apps | Flag, don't refuse: the facilitator decides with the selfie and the distance shown | **8.1, 8.2** |
| No signal at the centre | Offline check-in, checked against the code valid at that time | **8.1, 8.3** |
| Face recognition and POPIA risk | No biometrics: a person looks at the photo. Deleted after the retention period | **8.1** |
| Retyping registers for the SETA | CSV and a register PDF straight from the system, signed by the facilitator | **8.5** |
| Attendance seen too late | Attendance % on class progress and the learner profile, with an at-risk flag below 80% | **8.5** |
| Staff stuck on laptops | A role-aware staff app: facilitator, mentor, assessor, manager | **8.4** |
| Attendance as a chore for learners | A check-in counts as an active day for the learner's streak: showing up is rewarded | **8.3** |
| Learners arriving late | Late after a grace period set by the provider (default 15 minutes); the facilitator sees who and how late | **8.1** |
| Classes at a workplace or online | Sessions can be "at the centre" (geofenced) or "online" (code only) | **8.1** |

## Sub-sprints

| # | What | Done when |
|---|---|---|
| **8.1** | **Attendance API:**<ul><li>sessions (cohort, time, place: centre or online, grace period);</li><li>the rotating code (a server secret per session plus the 30-second window, so the server can check any time without storing codes);</li><li>check-in with selfie, location and accuracy: geofence distance, flags (outside, no location, late), offline time window, one check-in per learner per session;</li><li>manual marks with a reason, audited;</li><li>closing the register;</li><li>selfie storage on the private disk, retention and the deletion job;</li><li>consent;</li><li>RLS and tests</li></ul> | Tests for the code window, geofence maths, flags, offline acceptance, privacy, tenancy and deletion |
| **8.2** | **Web:**<ul><li>the facilitator's attendance page: today's sessions, start, a full-screen rotating QR for the projector, the live register with flags and selfies, manual marks, close;</li><li>learner check-in on the web: code, camera and location</li></ul> | Tests; first load under budget |
| **8.3** | **App, learner:**<ul><li>scan the QR (the scanner already exists) or type the code;</li><li>a selfie with the front camera, location;</li><li>an offline queue;</li><li>check-in counts toward the streak</li></ul> | Tests |
| **8.4** | **App, staff:**<ul><li>role-aware tabs;</li><li>facilitator: today's sessions, start, the QR, the live list;</li><li>mentor: workplace days to confirm;</li><li>assessor: runs to review and decide;</li><li>manager: headline numbers</li></ul> | Tests |
| **8.5** | **Reports and checks:**<ul><li>CSV and the register PDF;</li><li>attendance % and the at-risk flag on class progress and learner profiles;</li><li>the browser journey checks in a learner;</li><li>the Sprint 8 report</li></ul> | Report merged |

## Honest limits
- **GPS indoors is unreliable**, which is why we flag and don't refuse.
- **The selfie proves a photo was taken at check-in, not who is in it.** The facilitator's eyes do that. Face recognition is left out on purpose (POPIA).
- **The register PDF is our best match to common SETA formats.** Muzi should send a sample of the form his SETA expects, and we will match it exactly.

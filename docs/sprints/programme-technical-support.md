# Finishing Technical Support — programme plan (V1, C3–C6, M1)

Approved by Srini, 12 Dec 2026 ("agreed to all, let's finish all"). One PR per sprint, merged on green CI, deployed,
then reported. Each sprint below gets its own short spec in `docs/sprints/` before it is built.

## Where we start

- **27 simulators already exist**: 25 from content waves CW1–CW2 in five skill families of five, plus two "Real 3D
  repairs" (TS-S26 PC memory, TS-S27 laptop battery, R1). They were written by MCS and are **not yet reviewed by a subject
  expert**.
- **All 24 workplace outcomes** in the Workplace Practical Expectations guide (TS-1.1 … TS-6.4) are practised by at
  least one simulator.
- Three outcomes are thin, with one simulator each:
  - TS-1.4: escalate with symptoms and tests;
  - TS-5.3: multi-factor enrolment and recovery;
  - TS-6.3: knowledge-base articles.
- Two hands-on tasks from the guide have no simulator: a supervised **printer or Wi-Fi setup** (TS-4.1, mentor sign-off
  evidence), and diagnosing a **power supply or graphics card** fault by substitution (TS-2.2).
- The QCTO curriculum Srini imported (18 modules, 60 outcomes) is in production. Coverage against it is checked in the
  app's coverage map in C6, where the curriculum lives.
- Models in hand for every scene. Bought: motherboard, RAM, PSU, desk set, screwdriver, desktop tower, switch and router.
  MCS AI-made: CPU, SSD, graphics card, Ethernet cable, wrist strap, printer, laptop, headset and desk IP phone. Built in
  code: patch panel, cable tester and crimper.

| Family | Simulators | Scene |
|---|---|---|
| Hardware | S01 PC won't boot · S07 failing laptop drive · S10 laptop overheating · S11 new PC for reception · S12 more memory | 3D PC bench, 3D laptop bench |
| Service desk tickets | S02 caller can't print · S03 handing back a PC · S13 angriest call · S14 ten tickets · S15 shift change | Phone call, service desk |
| Networks and connectivity | S04 branch without VPN · S08 Sipho can't print · S16 desk 14 no network · S17 home VPN · S18 us or the internet? | Service desk, phone call, 3D server room |
| Accounts and access | S05 locked out after leave · S09 new starter · S19 a leaver · S20 "I'm the CEO" · S21 payroll folder | Service desk, phone call |
| Security and data | S06 "mailbox full" email · S22 files turning .locked · S23 failed sign-ins · S24 deleted folder · S25 pop-ups | Office desk, security desk, phone call |

## What market leaders do, and their weaknesses

- **TestOut / CompTIA labs (PC Pro, Network Pro):**
  - Strengths: realistic 3D PC parts, a simulated Windows desktop and ticket-style tasks.
  - Weaknesses: desktop browser only, heavy, US curriculum, and no link to QCTO outcomes or workplace evidence.
- **Cisco Packet Tracer / NetAcad:**
  - Strengths: deep network simulation.
  - Weaknesses: too technical for entry-level support, desktop install, and no service-desk soft skills.
- **Contact-centre trainers (e.g. call simulators):**
  - Strengths: good soft skills.
  - Weaknesses: no hardware or network practice, and the voice is often scripted only.
- **Common gaps across all three:**
  - No expert sign-off trail that a provider can show QCTO.
  - No free "try it" that works on a phone with prepaid data.

## Sprints

### V1 — Expert review and sign-off (first, so review runs alongside the build)

1. **Reviewers:**
   - HQ adds Muzi's subject experts as **SME reviewers** (existing role).
   - They see every simulator, including those still in progress.
   - They change nothing, and are not learners.
2. **Review list per programme:** each simulator has a status: *Not reviewed → In review → Changes asked → Validated*.
3. **Review mode in the simulator:**
   - The reviewer plays it as a learner would.
   - A **Report a problem** button on every step records the simulator, the step and what is wrong, with a screenshot
     of the view if the reviewer allows it.
   - Reports land on the existing comment thread, tied to that step.
4. **Validate or ask for changes:**
   - **Validate** records "Validated by [name], [date]" (the existing `review.en` sign-off) only when no reports are open.
   - **Ask for changes** returns it to MCS with the open reports.
5. **HQ progress:** for example "Technical Support: 9 of 25 validated, 4 with changes asked", with a filter by status.
6. Only validated simulators can be chosen for the public preview (C6). The pilot keeps its current access.

### C3 — Hardware family, cinematic (3D PC bench and laptop bench)

- **PC bench:**
  - CPU, SSD, graphics card and wrist strap models join the bench.
  - The bought desktop tower becomes the case, with a real removable side panel.
- **Laptop bench:** the laptop model.
- **Feel:**
  - The RAM latch snaps with a click; screws turn.
  - Tapping a part shows its name ("DIMM slot A1", "24-pin ATX", "M.2 slot").
- **Existing simulators upgraded:** S01, S07, S10, S11 and S12.
- **New:**
  - **N1 "The PC that dies under load":** diagnose the power supply against the graphics card by substitution, then
    replace safely (TS-2.2, TS-2.3).
  - **N2 "A faster PC for the design team":** fit an SSD and a graphics card, then move the user's data with consent
    (TS-2.3, TS-3.4, TS-2.1).

### C4 — Networks and connectivity, cinematic

- **Server room:** the bought switch and router models; the Ethernet cable model; the code-built patch panel and cable
  tester are kept.
- **Upgraded:** S16. The on-screen network simulators (S04, S08, S17, S18) get the cinematic desk.
- **New:**
  - **N3 "Put the new printer on the network":** unbox, connect, set its address, add it for users, print a test page
    (TS-4.1; the guide's mentor sign-off task).
  - **N4 "Wi-Fi for the meeting room":** set up the router safely (admin password, WPA2/3, guest network), connect a
    laptop, test (TS-4.1, TS-4.2).

### C5 — Service desk, accounts and security, cinematic desk

- **A 3D agent desk behind the phone-call and desk scenes:** the monitor, laptop, headset and desk IP phone. The call
  begins by putting the headset on.
- **Upgraded:** all 15 on-screen simulators in the Service desk tickets, Accounts and access, and Security and data
  families.
- **New, for the thin outcomes:**
  - **N5 "A new phone, no codes":** verify identity, then re-enrol multi-factor sign-in safely (TS-5.2, TS-5.3).
  - **N6 "Write it up once":** turn a recurring fix into a short knowledge-base article and a user guide (TS-6.3, TS-1.4).

### M1 — Phone app microphone

- Learners speak to Ask and answer spoken simulator steps in the app, as on the web.
- Audio goes to Azure Speech only to become text; it is never stored (POPIA).
- `RECORD_AUDIO` is unblocked, with the permission asked only when the learner taps the microphone.
- The app bundle stays within 3.5 MB.

### C6 — Close-out

1. Coverage: every outcome of the imported curriculum (18 modules, 60 outcomes) is linked to a lesson, simulator or
   assessment, checked in the coverage map; any gap is filled or listed for Srini.
2. Presenter intro video per module (Thandi, or Muzi's trainer once recorded).
3. Final practical assessment drawn from the five families.
4. **Website preview levels**, set per programme in HQ:
   - **No sign-up:** 1 simulator per family, practice only, nothing saved.
   - **Free sign-up:** 2 more per family (name, email, POPIA consent), with progress saved; each sign-up is a lead for
     the academy.
   - **Enrolled:** all.
   - Locked cards show a short preview and "Enrol to unlock".
   - Only validated simulators can be offered.
5. A full learner run-through on a budget phone and on the web; a demo account for Muzi.

## Total

27 existing plus 6 new: **33 simulators**. The two new 3D hardware jobs (TS-S28, TS-S29) join "Real 3D repairs", so the
five families of five that the W9 rotation relies on stay as they are. All of them are cinematic, work offline in the app,
and are validated by an expert before they appear on the website.

## Gaps we fill and best recommendations

| Gap against the leaders | Recommendation | When |
|---|---|---|
| No expert sign-off trail for QCTO | Reviewer mode, step-level reports, "Validated by" record | **V1** |
| Realism only on desktops | Cinematic for every learner, automatic step-down, models fetched once on Wi-Fi | **C2 (done) and C3–C5** |
| Hardware labs without soft skills, call trainers without hardware | One programme: bench, server room and agent desk, with calls that start at the headset | **C3–C5** |
| Thin practice on MFA, escalation and knowledge articles | N5, N6 | **C5** |
| No supervised printer or Wi-Fi practice | N3, N4 | **C4** |
| Typing on a phone is slow | The microphone in the app | **M1** |
| No free try on prepaid data | Three preview levels, practice-only without sign-up | **C6** |
| Reviewers outside HQ | Reviewer access scoped to the provider's own programmes | Later |

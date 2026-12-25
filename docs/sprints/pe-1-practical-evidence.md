# PE-1: Practical evidence from class (spec, for approval)

Srini, 25 Dec 2026: "Simulators are for learners to practise. Learners still go to class at the training centre and do
real work. The evidence log should be real work with photos, not linked to simulators. When the facilitator logs
evidence it must carry the location, else an instructor may misuse it and mark students as done."

The class flow stays as it is (attendance, teaching, class mode for practice). The only thing that changes is **where
practical evidence comes from**: instead of being linked to a simulator run, it is the real work learners do at the
centre, **recorded in real time** by the facilitator during the class, with photos, and signed off by the assessor.

Srini (25 Dec 2026, second note): "All scenarios at a live class the facilitator should be able to log; the learner should
see the notes and reply to that evidence; everything captured with location, IP, date and time."

**Every capture** (a record, a photo, a note, a learner's reply, a change, an assessor's decision) is stamped with:
**GPS location (and accuracy), IP address, date and time (server time, SAST), the device, and who did it.** Shown on the
record, kept in the audit log, printed in the PoE export.

## 1. The flow in one picture

```
Register open (today, at the centre)          Facilitator's phone                         Assessor
--------------------------------------        -----------------------------------         --------------------------
Learners check in (as now)          ──►       Practical tab: today's task + checklist ──►  "To review": one class at
                                              Present learners only                        a time, photos side by side
                                              Per learner: Done / Not yet / Not today      Approve all, open exceptions
                                              In-app camera photo(s) of the work           Competent / Not yet + feedback
                                              GPS + time stamped on every record           Signed declaration
                                              (works offline, sends when back online)
                                              After class: "Send practice" ──► learners  Learner sees it in their
                                              get the matching simulator for the same    Practical log; PoE export
                                              topic (bell + home card)
```

## 2. What market leaders do, and where they fall short for our centres

| Product (type) | What they do well | Weakness for SA training centres |
| --- | --- | --- |
| OneFile, Smart Assessor, Bud, Aptem (UK apprenticeship e-portfolios) | Evidence uploads, assessor sign-off, portfolio export | Built around one assessor visiting one learner; evidence is often uploaded later from a gallery, with no proof of where or when it was taken; desktop-heavy |
| Moodle / Totara (LMS) | Assignments, offline grading, rubrics | No link between the attendance register and the evidence; group practical evidence means one upload per learner; no location |
| Paper PoE files (most SA providers today) | Familiar to moderators | Slow, easy to back-fill after the fact, lost files, hard to sample for moderation |

General market observations, not a feature-by-feature audit of each product.

## 3. What we build

### 3.1 Today's practical task (set once)
- Each practical task (practical module) has its **checklist** (from the programme; Muzi's checklist forms as layout).
- A class session on the timetable can carry its practical task. On the day the facilitator just confirms it, or picks
  another from a short list (the class's programme only).

### 3.2 Recording in class (facilitator, phone first)
- From the open register: **Practical** tab. Only learners **checked in or marked present today** are listed.
- Per learner, every situation of a live class can be logged:

| Situation | What she taps | Note |
| --- | --- | --- |
| Did the task fully | **Done** | photo needed |
| Did part of it / needs more practice | **Not yet** | short reason needed; which checklist items are still open |
| Did it with help from the facilitator | **Done with help** | note what help; the assessor sees it |
| Did it in a group | **Done** (group photo tagged to each learner) | each learner's role in one line (optional) |
| Arrived late / left early | from the register | the record shows the check-in / check-out time |
| Could not do it today (no equipment, ill, other task) | **Not today** | reason from a short list or free text |
| Tried again later in the same class | **New try** on the same record | each try kept, with its own time and photo |
| Something to note only (safety, behaviour, praise) | **Note** | no evidence value; the learner sees it |
| Recorded by mistake | **Withdraw** | reason needed; kept in history, not deleted |

- A **"Mark all done"** button sets everyone to Done, then she changes the exceptions.
- **Photo of the work** for each learner marked Done, taken with the **in-app camera** (no gallery uploads). A group
  photo can be tagged to several learners (one photo, many learners), which keeps it quick for 20+ learners.
  Up to 3 photos per learner; a 20-second video clip is a later option.
- Optional per learner: tick checklist items, add a one-line note.
- **Works offline**: records and photos queue on the phone and send when there is signal (the centre may have none).

### 3.3 Anti-misuse: proof it happened, at the centre, today
Every record carries, and the assessor sees:

1. **Location**: the phone's GPS when the record is made, checked against the centre's geofence (same rule as learner
   check-in). Outside the fence, or no location: the record is **flagged** (not refused, so a weak GPS signal does not
   block a real class) and the assessor must open it before approving.
2. **Time window**: records only while the register is open or up to 2 hours after the session ends. Later: refused,
   unless a centre manager allows it with a reason (logged).
3. **Live camera only**: photos come from the in-app camera, stamped with time and location on the server side, and a
   fingerprint (hash) of the file. No uploads from the gallery.
4. **Present learners only**: absent or not-checked-in learners cannot be marked Done. A learner marked present by hand
   (no check-in) is flagged.
5. **Who and which device**: the facilitator's name, device and sign-in are recorded (signing record, as for registers).
6. **Patterns the system watches** (shown to the centre manager and HQ as counts, POPIA-safe):
   - many records made in a very short time with the same photo,
   - records far from the centre, or after hours,
   - one facilitator marking much more "Done" than others for the same task.
7. **Learner confirmation (recommended, light)**: the learner sees "Ms Naidoo recorded your practical: Cash-up the
   till" on their phone and can tap **"That's not right"**, which flags it for the centre manager.
8. **Assessor stays separate**: the facilitator records; the registered assessor signs off (unless the same registered
   person, which is recorded). Moderation samples come from these records.

### 3.4 Assessor review (desktop or tablet)
- **To review → Practical**: one card per class session: task, date, centre, map pin, flags.
- Photos side by side per learner; flagged records on top. **Approve all unflagged** in one click with the declaration,
  then open the exceptions one by one: Competent or Not yet competent (feedback required, 3 opportunities as now).
- Not-yet-competent and a sample of competent records go to moderation (as now).

### 3.5 The learner
- **Practical log** (in My file and on the course page): date, task, photo(s), the facilitator's notes, then the
  assessor's decision and feedback. Bell notice when something is recorded and when it is signed off.
- **Reply to the evidence**: under each record the learner can write a reply (for example "I also did the cash-up on
  Thursday" or "That's not right, I was absent") and add a photo with the in-app camera. The facilitator and assessor
  see replies in the same thread and can answer. A reply marked **"That's not right"** flags the record for the centre
  manager. Replies are stamped like every capture (location, IP, date and time, device).

### 3.6 Simulators
- Stay for **practice** (before and after class) and **class mode** (warm-up, and seeing who is stuck).
- **"Practise this at home" after class** (Srini, 25 Dec 2026): when the facilitator finishes the Practical tab, she sees
  the simulators that match today's task (same practical module) and taps **Send practice**. The class (or only the
  learners marked "Not yet") get a bell message and a home card: "Today you did *Cash-up the till* in class. Try the
  same in the simulator: *JSP-S01 Spaza shop till*", with a Start button. Next class she sees who practised and who is
  stuck on the class progress board.
- A practical task no longer waits for simulator competence. A simulator run can be **attached as supporting
  evidence**, never required, unless HQ marks a simulator task as required for a specific module.
- Existing simulator decisions stay valid and visible.

### 3.7 Portfolio export and moderation
- The PoE export shows each practical record with photos, checklist, location and time, the register it belongs to, the
  facilitator's record and the assessor's signature, plus any simulator replay attached.

## 4. Gaps we fill and best recommendations

| Gap against the leaders | What we do | When |
| --- | --- | --- |
| Evidence uploaded later from a gallery, no proof of place or time | In-app camera, GPS against the centre geofence, time window, file fingerprint | PE-1a |
| Evidence not linked to attendance | Only present learners; each record belongs to the register | PE-1a |
| Group practical = one upload per learner | One group photo tagged to many learners; "Mark all done" | PE-1a |
| No signal at the centre | Offline queue for records and photos | PE-1a |
| Assessor reviews one learner at a time | Class review, approve all unflagged, exceptions first | PE-1b |
| Misuse is found only at moderation | Flags at once, pattern counts for the centre manager, learner "That's not right" | PE-1b |
| Learner cannot see their practical evidence | Practical log with photos and decisions, bell notice | PE-1b |
| Learner cannot answer the evidence | Reply thread on each record, with photo; "That's not right" flag | PE-1b |
| Evidence trail missing IP, device, time or place | Every capture stamped with GPS, IP, date and time, device and person | PE-1a |
| Practice is not tied to what was taught in class | "Send practice": the matching simulator for today's task, to the class or the "Not yet" learners | PE-1b |
| Simulators treated as the evidence | Simulators as practice and optional support; real work is the evidence | PE-1c |
| Moderators get scattered files | PoE export with photos, location, register and signatures | PE-1c |
| Short video clips of the work | 20-second clip, compressed on the phone | Proposed for later |
| Workplace (employer) practicals in the same way | Same flow for the mentor at the workplace, with the workplace's location | Proposed for later |

## 5. Sub-sprints (one PR each, merged only when CI is fully green)

- **PE-1a: Record in class.** Practical tab on the register; present learners; Done / Not yet / Not today; in-app camera
  (single and group photos); GPS + geofence flag; time window; offline queue; audit. Data: `practical_records`
  (tenant, session, enrolment, task, status, note, checklist, tries, flags, recorded_by, capture),
  `practical_photos` (record or group, path, sha256, capture), `practical_replies` (record, author, body, photo, capture);
  `capture` = GPS, accuracy, distance to centre, IP, device, server time; RLS on all three.
- **PE-1b: Review and see.** Assessor class review with approve-all-unflagged and declaration; decisions on practical
  records; learner Practical log and bell; learner and staff replies on each record (thread, with photos); "Send practice" (matching simulator to the class or the "Not yet" learners); learner "That's not right"; pattern counts for the centre manager.
- **PE-1c: Simulators optional + export.** Practical tasks no longer gated by simulator competence (HQ can still mark a
  simulator task required per module); attach a simulator run as support; PoE export and moderation views.

## 6. Privacy and security (POPIA)
- Photos are of the **work**, not faces (shown as guidance on the camera screen); stored privately per academy; never
  sent to AI; kept as long as the PoE retention rule; deleted with the learner's record.
- Location is stored with the record only (no tracking between records). HQ sees counts only.
- No biometrics, no face matching.

## 7. Decisions (Srini, 25 Dec 2026)
1. **Who may sign off practical work** is an academy setting: the academy chooses which staff (by role or by person,
   from staff invited) may sign off. The facilitator who recorded it may sign off only if the academy allows it; this
   is recorded on the decision.
2. **Simulators stay as a value add for learners to explore.** Each practical module can show its simulators as
   recommended practice ("Send practice", class mode, the learner's course page). They never block the real-work record.
3. **How long photos are kept** is an academy setting (default 5 years; at least as long as the PoE must be kept).
   Photos are deleted automatically when the period ends, and with the learner's record.

**Approved by Srini on 25 Dec 2026**, with these decisions. Build order PE-1a, PE-1b, PE-1c; then Story 2 is
regenerated for Varad (attendance first; the evidence scene after PE-1 is live).

## PE-1a build notes (25 Dec 2026)

- **API:** `PracticalController` under `/api/v1` (attendance.mark, own classes only, a manager sees all):
  `GET/PUT …/attendance-sessions/{id}/practical[/task]`, `POST …/practical/photos` (JPEG/WebP ≤ 400 KB),
  `POST …/practical/records` (batch for a group, one `client_id` so the offline queue never doubles),
  `POST /practical-records/{id}/withdraw`, `GET /practical-photos/{id}`. Logic in `App\Attendance\PracticalEvidence`.
  Tables `practical_records`, `practical_photos`, `practical_photo_record`, all with row-level security.
- **Rules:** only learners present on the register (notes excepted); Done needs a photo; Not yet, Not today, Done with
  help and Note need words; up to 3 photos; recording from 15 minutes before to 2 hours after the class.
- **Flags, never refusals:** `outside_centre`, `no_location`, `marked_by_hand`, `old_photo` (taken more than 15 min
  before upload), `photo_reused` (same file fingerprint). Every record and photo is stamped with GPS and accuracy, IP,
  date and time, device and person (`SigningEvidence`). Audit `practical.recorded` and `practical.withdrawn`.
- **Web:** Register → **Practical work** → `/teach/attendance/:id/practical`: today's task, present learners, tick
  one or many, Mark all done, status chips, checklist, note, in-app camera, one group photo for many learners, history
  with where and when, Withdraw with a reason, and a queue on the phone with no signal (`practicalOutbox`).
- **Speed:** the first load had reached 170.0 KB on main plus this change; the applicant interview and signing page
  text (`iv`, `sg`) moved to the site part (those pages wait for it), bringing the first load to 169.1 KB.
- **Next:** PE-1b (assessor class review, learner log and replies, Send practice) and PE-1c (simulators as value add,
  photo retention setting, PoE export).

## PE-1b part 1 build notes (25 Dec 2026): the learner sees and answers

- **Learner:** Attendance → **My practical work from class** (`/learn/practical`): each record with the task, class
  and date, status and try, the facilitator's note, the photos, and the thread. **Reply** (with a photo if they like)
  or **That's not right** (needs words; flags the record `not_right` for the assessor). Bell message once per class
  when work is recorded, and when staff answer. The page's words load with the page (kept out of the first load).
- **Staff:** each record on the Practical page shows the thread and an **Answer the learner** box; the staff bell shows
  "learner replies on practical work" per class until answered.
- **API:** `GET /learn/practical`, `POST /learn/practical-records/{id}/replies`, `GET /learn/practical-photos/{id}`,
  `GET /learn/practical-replies/{id}/photo`; staff `POST /practical-records/{id}/replies`, `GET /practical-replies/{id}/photo`.
  Table `practical_replies` (row-level security), every reply stamped like the records. Audit `practical.replied`,
  `practical.disputed`. A learner sees only their own records and the photos on them; withdrawn records are hidden.
- **Fix found on the way:** photos sent later from the phone's queue were always flagged "old photo"; they are now
  judged against the class time.

## PE-1b part 2 build notes (25 Dec 2026): the assessor signs off a class

- **Assessor:** To review → **N practical records from class waiting** → `/assess/practical`: one card per class,
  flagged records first (with the flag, photos, place and time, checklist ticks, messages with the learner). **Approve
  all unflagged** picks the records done without help, fully ticked, with no flags. Competent needs written feedback
  (10+ characters); a flagged record needs "I opened and checked"; every sign-off needs the declaration. "Done with
  help" cannot be signed off as competent (a new try is needed). Each sign-off is an ordinary assessment decision on
  the observation task (rounds, moderation sample, audit), linked to the class record (`practical_record_id`).
- **Academy setting (Academy → Practical work sign-off):** who may sign off (everyone with the assessor's sign-off
  right, chosen roles, or chosen people), whether the facilitator who recorded it may also sign it off (off by default),
  and how many years photos are kept (default 5; the automatic deletion comes in PE-1c). Audited.
- **Learner:** the practical log shows the assessor's decision and feedback.
- **Fix found on the way:** the checklist was sent to screens as stored rows instead of ticks; now ticks in task order.
- **Language parts:** the staff part reached 15.2 KB; the review text (`prv`) moved to the QA part (staff 14.6 KB).

## PE-1b part 3 and PE-1c build notes (25 Dec 2026)

Shipped together in one PR (they touch the same screens and test file).

- **Send practice (decision 2):** the Practical page shows the live simulators that share curriculum outcomes with
  today's task. **Send to those not there yet** (newest record Not yet, Not today or Done with help) or **Send to the
  whole class**; each learner gets it once per class, with a bell message in their language. The learner sees
  **Practice from your facilitator** with **Practise now** on their practical page. Audit `practical.practice_sent`.
- **Patterns for the centre manager:** Teaching → Attendance shows, for whoever manages staff, each facilitator's
  practical records over 30 days and how many carried each flag (a high share is worth a talk; a flag is not proof).
- **Simulators never gate (PE-1c):** an observation is "ready" for the assessor when the work was recorded as done
  in class (badge "Done in class"), or, as before, when the learner is competent on the simulators.
- **PoE export (PE-1c):** each learner's portfolio has a "Practical work in class" section and, per record,
  `evidence/practical/<date>-<task>-<id>/record.json` (status, checklist, flags, place, time, IP, device, who, the
  messages) with the photos.
- **Photo retention (decision 3, PE-1c):** `practical:purge-photos` runs daily at 02:45 and deletes photos (and reply
  photos) older than the academy's years (default 5), and photos on no learner's record after a day.

# OB-5c-4: attendance with the learner's own phone, and the class page

Agreed with Srini on 21 Dec 2026: the learner's registered phone replaces photo and face matching. Srini asked for a check-in that is easy, can't be misused, and needs no sign-in. He also asked for a class page whose sections open and close, with risks flagged on the section headers.

## What market leaders do

| Product | How learners check in | Weak spots |
|---|---|---|
| Moodle Attendance (QR plus password, IP limits) | Sign in, scan a rotating QR code, type a password | A learner must sign in every time. IP limits break on mobile data. Anyone can forward the QR code and password to a friend. |
| Google Forms or a paper register | Tick a name | Friends sign each other in. Nothing proves who was in the room. |
| Workforce apps (Deputy, Connecteam) | Photo, GPS and a geofence | Photos are biometric data (POPIA special personal information). Face matching fails in poor light. The phone is often shared. |
| Classroom apps (ClassDojo, Kahoot sign-in) | Sign in on any device | Nothing ties the check-in to the learner's own phone. |

## What we built

### The registered phone
- The learner registers their phone once, at induction or from **Check in**. The browser makes a key pair that **cannot be exported**, so the private key can't be copied to another phone, even by the learner.
- The server keeps only the public half, plus where and when the phone was registered.
- A facilitator approves the phone face to face:
  - on the register
  - in the class page's new **Check-in phones** section
- A new or lost phone is registered the same way. Approving it stops the old phone working. Removing a phone needs a note, and every decision is audited.

### At the door
1. The class screen's QR code now opens `/attend` (a public page).
2. The registered phone gets a one-time challenge.
3. It signs the challenge together with the 6-digit code on screen (the code changes every 30 seconds).
4. It sends its location.

There is no sign-in and no photo. One scan is all the learner does.

### Rules that stop misuse
- **100 m rule.** The phone must be within 100 m of the centre, or within the centre's own fence if that is larger. Up to 150 m of the phone's stated inaccuracy is allowed for.
  - Too far: the check-in is refused, and the phone shows how far away the learner is.
  - No location shared: the check-in is refused, and the phone says how to turn location on.
  - If the centre has no saved location, the facilitator's position when opening the register is used instead.
- **One phone, one learner.** A second learner can't register a phone that is already registered. Two check-ins from one phone are flagged.
- **"I'm still here" checks.** The facilitator can ask for one at any time; it stays open for 3 minutes. Phones with the page open vibrate and show a big button.
  - Answering also needs the phone inside the fence.
  - A missed check is flagged.
- **Check-out.** A learner who checks out more than 15 minutes before the end is flagged as left early.
- **Headcount.** The facilitator types how many people are in the room. A red warning shows when more learners checked in than were counted.
- **Facilitator's location.** It is recorded when the register is opened, shown on screen ("you opened this 12 m from the centre") and printed on the PDF.
- **Signing in is still allowed** as a fallback (for example, a broken phone), but it is flagged "Signed in, not their registered phone". Marking by hand still needs a reason.

### Evidence and reports
- Each phone check-in keeps a record like a signature's:
  - the time to the second
  - the IP address
  - the device
  - the location and its accuracy
  - the distance from the centre
  - the method: `phone_key`
- The CSV export gains three columns: how each learner checked in, when they checked out, and still-here checks missed.
- The printed register gains the headcount, the number of still-here checks, and who opened the register and from where.
- Facilitators, centre managers and academy admins can export (`attendance.mark`). HQ still sees counts only.

### The class page
Each part of the class page is now a **section that opens and closes**:
- Learners
- Check-in phones
- Class path
- Mastery
- Ready for exit
- QCTO
- Enrolment report
- Join code
- Archive

Your choices are remembered on this device. A risk shows on the section header itself (a red or amber dot, red title, count badge), so nothing is missed while a section is closed.

A **Needs attention** strip sits under the title (learners quiet, inductions to countersign or unsigned, phones to approve, no free seats). Each item opens its section and scrolls to it.

**Open register** is the main button on the class page; it opens Attendance with this class already picked.

## Gaps we fill and best recommendations

| Gap against the leaders | What we do | When |
|---|---|---|
| Learners must sign in at every check-in (Moodle) | The registered phone checks in by itself after one scan | This sprint |
| Codes and QR codes can be forwarded to a friend at home | The code changes every 30 s, and check-in needs the learner's own phone key **and** a location within 100 m | This sprint |
| Buddy check-ins on a shared phone | One phone per learner; second registrations refused; shared-phone check-ins flagged | This sprint |
| Leaving after checking in | "I'm still here" checks, check-out, "left early" flag | This sprint |
| Photos and face matching (POPIA special data, poor light) | No photos needed for phone check-in; nothing biometric | This sprint |
| Facilitator can open a register from home | Their location when opening is recorded and printed | This sprint |
| Long class pages where risks are missed | Sections that open and close, risks on the headers, a "Needs attention" strip | This sprint |
| Phone notifications for still-here checks when the page is closed | Web push to the learner's phone | Proposed for later (needs push set-up on each academy domain) |
| The mobile app checking in with its own key | Expo secure-store key in the app | Proposed for later; the app still checks in signed in, and that check-in is flagged |
| Automatic random still-here checks | The server picks 1–2 random moments per session | Proposed for later (facilitator-triggered for now, so the facilitator stays in control) |

## Files

**API**
- New: migration `2027_02_12_000000_attendance_phone_keys`, `App\Models\AttendanceDevice`, `App\Attendance\PhoneKey`, `App\Attendance\PhoneAttendance`, `PhoneController`.
- Changed: `Attendance` (opening location, `not_registered` flag, check-in method, register fields), `AttendanceExport`, and the register PDF.
- Routes:
  - public: `POST /attend/{session}/challenge` and `POST /attend/{session}`
  - learner: `GET` and `POST /learn/attendance/phone`
  - staff: `POST /attendance-sessions/{s}/ping`, `POST /attendance-sessions/{s}/headcount`, `GET /cohorts/{c}/phones`, `POST /attendance-devices/{d}/decide`
- Tests: four new tests in `AttendanceTest`: signing, the 100 m rule, one phone per learner, still-here checks, headcount.

**Web**
- New: `lib/phoneKey.ts`, `pages/public/Attend.tsx`, `components/learn/CheckInPhone.tsx` (on the Check-in and Induction pages), `components/cohorts/{Section,CohortPhones,PhoneDecision}.tsx`.
- Changed: the facilitator register (headcount, still-here check, flags, phone approvals) and the class page redesign.
- Locales: new `ph` keys in the account part and `cls` keys in the QA part, in all four languages.
- Tests: `phoneAttendance.test.tsx`.

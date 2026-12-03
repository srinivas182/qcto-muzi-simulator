# Sprint 8 report: attendance registers and the staff app

## What providers and learners get

**Facilitator (web)**
- The facilitator opens a register in two taps.
- The screen shows a six-digit code and a QR code. Both change every 30 seconds.
- "Show on big screen" fills the projector.
- The register fills in live as learners check in:
  - **Present**, **Late** (after a 15-minute grace period) or **Not yet**;
  - flags for **far from the centre** (with the distance), **no location** and **sent later**;
  - the learner's selfie, if they took one.
- **Change** marks a learner by hand. A reason is required, and the change is audited.
- **Close register** marks everyone else absent.
- **Print register (PDF)** gives a signable register with the locked MCS footer.
- **Export attendance** downloads a CSV for any period, for SETA claims. Formulas in names or topics are neutralised.

**Learner (web and app)**
- The learner scans the class QR code with the phone's own camera. It opens the check-in page with the code filled in, so no app is needed. Alternatively, they type the six digits, or scan inside the app.
- One tap checks them in. The phone adds its location once.
- **A selfie with the location stamp is on by default**, as agreed. Each provider can switch it off, and can choose how long selfies are kept: 30, 60, 90, 180 or 365 days (Academy settings, audited). The first selfie needs a clear consent tick ("kept privately, no face recognition").
- With no signal, the check-in waits on the phone. It is sent later and checked against the code that was on screen at that moment.
- Afterwards the learner sees:
  - a big green tick with confetti;
  - **"5 classes in a row"**;
  - their attendance %, with a coloured dot per class and a red warning below 80%.
- **A check-in counts as an active day for the learner's streak** (the W3 rewards), so showing up is rewarded.

**Staff app (new: the "web portal for now" screen is gone)**
- The app shows each role only what it uses today:
  - **Facilitator:** today's registers, plus "Open a register for …" per class. The phone shows the rotating QR code for a small class, with the live list, marking by hand and closing.
  - **Mentor:** workplace days to confirm or query from the phone.
  - **Assessor:** runs, observations and tests waiting, with the next five runs. A clear run can be signed off on the phone with the same declaration and audit as on the web.
  - **Manager:** headline numbers: learners, attendance this week, learners below 80%, and simulator runs this week.

**Everywhere**
- Class progress shows each learner's attendance, an **"Attendance below 80%"** tile, and a red badge on at-risk learners.
- The learner drawer shows attendance per class.

**Demo**
- Lerato facilitates both demo classes.
- The Durban campus has its location.
- The Technical Support class has two weeks of registers, with one learner below 80%. Attendance, streaks and the at-risk flag show from the first click.

## How it stays honest and safe
- **The rotating code** is an HMAC of a per-session secret and the 30-second window. The server can check any moment without storing codes, so offline check-ins work. A shared screenshot stops working within a minute.
- **Flag, don't refuse.** GPS indoors is unreliable, so the facilitator sees the distance and the selfie and decides.
- **POPIA:**
  - no biometrics and no face recognition;
  - selfies are kept on the private disk and deleted by a daily job after the provider's retention period (90 days by default);
  - consent is recorded with its own version;
  - location is read once, at check-in, and is never tracked (background location is blocked in the app).
- **Tenancy:** both new tables have row-level security. Another provider sees nothing (tested).

## Checks
| Check | Result |
|---|---|
| API tests | The tests cover:<ul><li>the code window and the slow-typist window;</li><li>haversine maths;</li><li>check-in with consent and a private selfie;</li><li>sending the same check-in twice;</li><li>the outside, no-location and offline flags;</li><li>late after the grace period;</li><li>a scanned check-in without the class;</li><li>marking by hand with a reason (audited);</li><li>closing marks absent;</li><li>the attendance rate;</li><li>selfie deletion after retention;</li><li>tenancy;</li><li>the staff home per role;</li><li>CSV (including formula safety), PDF and audit;</li><li>class progress and the learner profile;</li><li>the streak counting a check-in day;</li><li>the selfie being on by default, the provider switching it off, and the retention setting (audited, admin only).</li></ul>334 tests pass |
| Web tests | The tests cover:<ul><li>QR parsing (link and plain forms) and the streak;</li><li>the scanned check-in;</li><li>rate, streak and the at-risk warning;</li><li>the offline queue;</li><li>the facilitator register's code, flags and mark by hand.</li></ul>184 pass |
| App tests | The tests cover:<ul><li>check-in with the code and location;</li><li>the offline queue;</li><li>the facilitator opening a register;</li><li>the manager's numbers and the assessor's runs;</li><li>the locked footer on every new screen.</li></ul>57 pass |
| Browser journey | Lerato opens a register. Thandiwe opens the QR link from a phone at the Durban campus, adds a selfie and agrees to how it is kept, and checks in. The register shows her as present live, with her selfie. All three journeys pass |
| Budgets | The first load is unchanged (the attendance pages load lazily). Each language part is at most 13.0 KB of 15 KB |
| Found and fixed | `crypto.randomUUID` does not exist on plain-http pages, so check-ins, logbook days and offline sign-offs froze on an http demo laptop. All three now use a safe id helper |

## Gaps we fill and best recommendations
| Gap against the leaders | Done, or recommended next | When |
|---|---|---|
| Buddy signing and shared screenshots (paper, Moodle) | A 30-second QR code, plus geofence, plus an optional selfie | **Done** |
| Strict apps refuse when GPS fails indoors | Flag, don't refuse; the facilitator decides | **Done** |
| No signal at the centre | Offline check-in, checked against the code at that moment | **Done** |
| Face recognition (POPIA risk) | No biometrics; selfies deleted after retention | **Done** |
| Registers retyped for the SETA | CSV and a signable PDF register | **Done** |
| Attendance seen too late | Attendance % and the below-80% flag on progress, the profile and the manager's app | **Done** |
| Staff tied to laptops | A role-aware staff app | **Done** |
| Attendance as a chore | A check-in keeps the streak alive, with "N classes in a row" and confetti | **Done** |
| A provider wants selfies only for some classes (on or off for the whole academy today) | A per-register switch | W6, if real facilitators ask for it |
| The exact SETA register format | Match Muzi's sample form field for field | When Muzi sends a sample |
| A push to learners at class start ("Register open, check in") | Native push | Sprint 12 |
| An attendance badge ("Never missed a class this month") | A ninth badge in W3's rewards | W6 |
| Bulk "mark all present" for a trusted small class | One tap, still audited | W6 (watch real facilitators first) |

## Honest limits
- **The selfie proves a photo was taken at check-in, not who is in it.** The facilitator's eyes do that.
- **The assessor's phone sign-off shows the score and flags, not the full replay.** The step-by-step replay stays on the web, and the queue links there.
- **The in-app QR scanner needs the next APK.** The CI builds it, but expo-location adds a native module, so a phone check is needed after deploy.

## Next
Sprint 9: consolidated performance reports for providers and HQ.

# Sprint J2: practice tests offline, and unit badges that can be checked

Status: **approved** (Srini, 12 Dec 2026: "j3a, j3b and any other recommendations"); built the same day.

## Why
J1 gave learners a path with practice tests and recaps, but they needed signal. Many learners train on prepaid
data or with none. J1 also ended a unit with a share, but there was nothing behind the share to show it is real.

## What market leaders do, and where they fall short
| Product | What it does | Weakness for our learners |
|---|---|---|
| Duolingo, Khan Academy | Offline lessons on the app | Practice and its results need a connection to count |
| Coursera, LinkedIn Learning | Shareable certificates with a check page | Only at the end of a whole course; often paid |
| Credly / Open Badges | Verifiable badges | Set-up per issuer; more data shown than a learner may want |

## What we build
- **Offline practice (app)**: the offline pack now carries each unit's lessons, simulators and practice questions,
  and each recap's questions (content only, so the pack does not change as the learner progresses). With no
  signal the app shows the path from the pack, runs practice tests and recaps, marks them on the phone, keeps
  them, and sends them with the moment they were taken as soon as it is online (up to two weeks back).
- **Unit badges**: completing a unit (lessons, simulators and a passed practice test) earns a badge. The share now
  carries the badge's link. The public page shows first name and surname initial only, the academy, programme,
  unit, credits and date. It says plainly: a practice milestone, **not a QCTO assessment result**.
  The learner sees their badges on their programme page and can stop sharing any badge, or share it again.

## Security and POPIA
Minimal data on the public page (no surname, no ID, no scores); unguessable 32-character links; the learner
controls sharing; badges are per academy with row-level security; another academy's address can't open them.
Offline results go through the same server marking as online ones.

## Gaps we fill and best recommendations
| Gap against the leaders | Our answer | When |
|---|---|---|
| Practice needs signal | Offline practice and recaps, sent later with the time taken | This sprint |
| Certificates only at the end | A badge per unit, with credits | This sprint |
| Badges that reveal too much | First name and initial only; learner can stop sharing | This sprint |
| Badges mistaken for results | Clear "not a QCTO assessment result" | This sprint |
| Badge image for WhatsApp previews | A preview image for each badge link | Later |
| Collect badges into a CV / job-ready profile | Add badges to the job-ready checklist share | Later |

## Report (12 Dec 2026)
- API: `LearningPath::offline()` in the pack; `done_at` on practice submit (≤ 14 days, not in the future);
  `unit_badges` table (RLS), `UnitBadges`, routes `GET /learn/enrolments/{e}/badges`,
  `PATCH /learn/enrolments/{e}/badges/{badge}`, public `GET /badges/{token}`.
- Web: "My badges" on the programme page; share with link; public page `/badge/:token`.
- Mobile: path and practice from the pack when offline; marked on the phone; queue sent when back online;
  share with the badge link. The app bundle is at 3.50 MB of 3.5 MB after stripping more web-only text: the next
  app feature should come with a plan for more room (for example loading languages on demand).
- Checks: API 377 tests, PHPStan, Pint; web 231 tests, lint, build, first load 166.0 KB; mobile 66 tests, bundle
  within budget.

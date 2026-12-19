# Sprint CS — Centre staff (CS-1 staff page, CS-2 centre limits)

## Why
An academy (training provider) has several training centres. Until now the academy had no way to invite its own
facilitators, assessors and centre managers, and centre limits applied only to projects and exit files.

## What market leaders do
- Moodle / Totara: roles assigned per "category" or "cohort"; powerful but hard to set up, admins need training.
- TalentLMS / Docebo: "branches" with branch admins; staff invited by email; branch filter on most lists.
- SA SDP tools (e.g. Edu-Tracker style tools): staff per site, but centre limits are often only a UI filter.

## Their weaknesses
- Role setup spread over several screens; per-branch rights need a separate permission matrix.
- Branch limits are often a filter in the screen only, not enforced on the server, so exports and API leak.
- No clear view of who was invited but has not joined.

## Gaps we fill and best recommendations
| Gap / recommendation | Status |
|---|---|
| One Staff page: invite with one role and "All centres" or chosen centres in one step | CS-1 (this sprint) |
| Invited-not-joined list, so the admin can chase people | CS-1 |
| Change role or centres later in one drawer | CS-1 |
| "All centres" means centres added later too (no re-assigning) | CS-1 |
| Centre limits enforced on the server for cohorts, learners, applications, interviews, attendance, logbooks, assessments | CS-2 |
| "All centres / one centre" selector and a centre column in lists | CS-2 |
| Resend or cancel an invitation from the Staff page | proposed for later |
| Bulk invite from a spreadsheet of staff | proposed for later |

## CS-1 report (delivered)
- `invitations.centre_ids` (jsonb, nullable = every centre); accepting an invitation attaches the role per centre.
- `App\Identity\AcademyStaff` (list, invite, change); `AcademyStaffController`; `GET|POST /api/v1/team`,
  `PUT /api/v1/team/{user}` under `permission:staff.manage` (tenant group). Learner role can't be given here;
  centres must belong to the academy; an e-mail already in use is refused. Audited (`staff.invited`; changes through the existing `roles.assigned`).
- Web: `/admin/team` (People → Staff): staff with roles and centres, invited list, invite/change drawer.
  Strings in en/af/zu/xh (FLOW part, stripped from mobile).
- Tests: `AcademyStaffTest` (invite for one centre → join → both centres → all centres; checks), `team.test.tsx`.

## CS-2 report (delivered)
- `App\Centres\CentreLimit` works out, per request, the centres the signed-in person works in (null = every centre:
  academy-wide roles, learners, HQ, queued jobs, console). `X-Centre` narrows to one centre, but only within the
  person's own centres.
- `centre` model scopes, enforced on the server: centres, classes, applications, attendance sessions, class
  sessions, interviews, learners. Learners are visible when they are in a class at the person's centres, or not
  yet in any class (so they can be placed). Opening another centre's class, learner or enrolment gives 404 (the
  record is hidden, not just refused).
- Checks that must see every centre still do: duplicate ID numbers and phones for learners and applications.
  Seat counts never shrink, because enrolments are only checked when one is opened. Centres ignore the picker, so
  plan and price counts are unchanged.
- Staff page: a centre manager sees staff of their centres, can only give their own centres (never "All centres"),
  and can't change someone who also works elsewhere.
- Session carries `centres`. The web shows an **All centres / one centre** picker in the top bar for staff of two or
  more centres; the choice is per browser and sent as `X-Centre`.
- Tests: `CentreLimitTest` (Soweto manager sees and opens only Soweto; duplicates still found; admin picker;
  Staff-page limits), `centrePicker.test.tsx`. ExitTest now expects 404 for another centre's class.
  BillingTest no longer depends on the order of two pools created in the same second.

## Proposed for later
- A centre column and filter chips inside the Learners and Applications lists, alongside the top-bar picker.
- Resend or cancel an invitation; bulk staff invite from a spreadsheet.

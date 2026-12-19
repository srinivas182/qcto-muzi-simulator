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
  centres must belong to the academy; an e-mail already in use is refused. Audited (`staff.invited`, `staff.changed`).
- Web: `/admin/team` (People → Staff): staff with roles and centres, invited list, invite/change drawer.
  Strings in en/af/zu/xh (FLOW part, stripped from mobile).
- Tests: `AcademyStaffTest` (invite for one centre → join → both centres → all centres; checks), `team.test.tsx`.

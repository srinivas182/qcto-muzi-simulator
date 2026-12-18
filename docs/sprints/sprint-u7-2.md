# Sub-sprint U7-2: Projects, centres and contracting companies

Status: spec for approval (18 Dec 2026). Part of [U7 Apply to exit](sprint-u7.md).
Two PRs: **U7-2a** projects, tranches and the project board; **U7-2b** contracting companies and their
time-limited back office.

## 1. Problem
A SETA contract (the "project") decides who pays, how many learners, which centres and companies take part, the
dates the SETA expects reports, and when each grant tranche is paid. Today this lives in spreadsheets and email,
so SLA dates are missed, tranche evidence is incomplete when the claim is due, and the contracting company
(which recruits, places and mentors) works outside the system.

## 2. What the leaders do
- **Wemasoft:** campus management, registration, invoicing and debtors for providers.
- **skillSYMS / eduSYMS:** learner and programme management, digital PoE, QCTO exports.
- **SETA systems (e.g. Services SETA LMIS):** the SETA side: employers, learner enrolment and monitoring.

## 3. Their weaknesses
1. No "project" or contract object: tranches, SLA dates and intake targets sit in spreadsheets.
2. Employers and contracting companies get no access, or full access with no end date.
3. Multi-centre providers see one flat list, not who is behind at which centre.
4. Nothing warns before a SETA date is missed.

## 4. What we build

### U7-2a Projects and tranches
- **Project** (TP admin): name, funding SETA, contract number, type (learnership, skills programme, internship /
  WIL), programme(s), intake target, start and end, monthly allowance, the centres taking part, and **SLA dates**
  (learner registration, quarterly reports, exit).
- **Tranches:** milestone, percentage or amount, evidence required (from a list: signed agreements, registration
  proof, attendance registers, stipend proof, progress report, results, exit verification), due date. Defaults
  when the project is created: **MICT 3 tranches** for internship/WIL, **5 or 6** for skills programmes and
  learnerships; all editable. Evidence is ticked automatically as U7-3 to U7-5 produce it.
- **Classes link to a project.** A class (cohort) belongs to one project; the project's fields (funding SETA,
  contract number, allowance) now fill the templates from U7-1.
- **Project board:** one card per project with intake (enrolled of target), next SLA date, next tranche and its
  evidence progress, per-centre totals, and **red flags**: SLA date within 14 days, intake short, mentor ratio
  over 1:5, tranche evidence incomplete. Reminders by email 14 and 3 days before an SLA date.
- **Centre scope:** a centre manager sees only their centre's numbers on each project.

### U7-2b Contracting companies
- **Companies** (TP admin): name, registration number, SDL number, address, contact person. A company can take
  part in several projects. Fills the employer fields in the templates (U7-1).
- **Time-limited access per project:** the TP invites a company contact for one project with an end date
  (default: the project end). Access ends on that date; the TP is warned 14 days before and can extend it.
- **Company back office** (phone friendly): only their learners on that project, with today's to-dos. In this
  sprint: learners, placements and mentors (add a mentor, assign learners, ratio warning). Interviews (U7-3),
  attendance and stipend proof (U7-4) appear there as those sprints land.
- **Audit:** every invite, extension, end and view of a learner record by a company user.

## 5. Ease of use by role
| Role | What they do | How easy |
|---|---|---|
| TP admin | Create a project in 4 steps (contract, centres, company, tranches); defaults filled | One wizard, one board |
| Centre manager | Sees their centre's part of each project and its red flags | No set-up |
| Company contact | Opens one link, signs in with a code, sees their learners and mentors | No training needed |
| HQ | Counts only across providers (projects, learners, tranches due) | No learner data |

## 6. Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| Tranches in spreadsheets | Tranche schedule with evidence per milestone | U7-2a |
| SLA dates missed | Red flags and reminders 14 and 3 days ahead | U7-2a |
| Multi-centre accountability | Centre totals per project; centre managers see their share | U7-2a |
| Template fields for project and employer empty | Filled from the project and company | U7-2a/b |
| Companies outside the system | Company back office with access that ends | U7-2b |
| Mentor ratio breaches | Warning at 1:5 (configurable) | U7-2b |
| Grant cash forecast | Expected tranche income per month | Proposed later |
| SETA milestone wording per SETA | Load Muzi's MICT milestones when they arrive (data, not code) | When received |

## 7. Done when
- A TP can create a project with centres, a company and tranches; the board shows intake, SLA and tranche status.
- Classes link to a project; templates fill funding SETA, contract number, allowance and employer details.
- A company contact sees only their learners on that project, and loses access on the end date.
- RLS and scope tests: no provider, centre or company sees another's data. All CI checks green; report written.

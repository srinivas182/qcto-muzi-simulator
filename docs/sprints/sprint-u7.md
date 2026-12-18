# Sprint U7: Apply to exit (one place for every training centre)

Status: spec for approval (18 Dec 2026). U7-0 (route to certification) is merged (#225).
Owner: Mayura Consultancy Services. Client: Julocode (first training provider). Product: Julo Code Simulators.

## 1. Goal

A training provider (TP) with many training centres (TC) runs every learner from application to exit in one
place, with every document complete, signed, dated and filed before it is needed, so a SETA or QCTO check finds
nothing missing. HQ sells this as the **Apply to exit** package next to the LMS package.

Muzi's flowchart and the documents he shared (MICT learnership agreement, SETA monitoring report, internal
moderation report, ETQA-EX02 exit verification reports) are the baseline. The findings repeated in those
reports are the problems this sprint removes:

- blank fields, missing signatures or dates;
- mentor checklists not completed;
- moderation done only at the end, on a sample that ignores demographics;
- registration forms not filed;
- reports sent late.

## 2. Who uses it, and what "easy" means for each role

| Role | Where they work | What they see first | Most steps should take |
|---|---|---|---|
| HQ (MCS) | HQ console | Template library, packages, providers' usage (counts only) | 1 click to publish a template version |
| TP admin | Provider back office | Projects board: each SETA contract, its centres, tranche due, red flags | 1 screen per project |
| TC manager | Centre back office (same app, scoped to their centre) | Today: interviews, missing documents, registers to sign, send-backs | a to-do list, never a menu hunt |
| Contracting company | Company back office (time-limited access per project) | Their learners, mentors, interviews, placements | phone friendly, no training needed |
| Mentor | Phone link or account | My learners (max 5), checklist to sign this week | 2 taps to sign |
| Assessor / moderator | Back office, across centres | Queue: portfolios to assess or moderate, sorted by due date | open, decide, sign, next |
| Applicant / learner | Web and mobile | One checklist from apply to exit, with "what's next" | upload by photo |
| Finance | Back office | Stipends, registers, bank proof, tranche claims | finance-only area |

Principles for every sub-sprint:

1. **To-do lists, not menus.** Every role opens on "what needs me today", with counts on each item.
2. **Block early, not late.** A document cannot be saved with a missing field, signature or date. Errors show at
   upload, never at the SETA visit.
3. **Fill once.** Data typed or read once (ID, address, bank, programme, project, company) fills every form.
4. **One status everywhere.** Each learner has one stage bar (Applied → Interviewed → Contracted → Learning →
   Workplace → Assessed → Moderated → Verified/EISA → Certified) shared by every role.
5. **Templates are data, not code.** New SETA or QCTO forms are uploaded, never programmed.

## 3. What the market leaders do (all of U7)

- **Wemasoft** (SA LMS for SDPs): registration, attendance, online assessments, PoE, remediation and moderation,
  marketed as paperless from registration to PoE and SETA/QCTO compliant; also invoicing and debtors.
- **skillSYMS / eduSYMS**: digital PoE, assessment and moderation records, QCTO MIS exports (QCTO01/02),
  Statements of Results; POPIA positioning.
- **aNewSpring (New Leaf Technologies)**: an LXP with a moderator role added for SETA moderation.
- **SETA systems (e.g. Services SETA LMIS)**: the SETA side: learner enrolment, achievements, external moderation
  scheduling, monitoring and exiting learners. Providers still upload to these by hand.

**Common weaknesses** (from their own descriptions and Muzi's reports):

- They digitise the paper but do not stop incomplete paper: blank fields and missing signatures still reach the SETA.
- Templates are hard-coded or Word files passed around; a new SETA form means waiting for the vendor.
- Moderation is a final step, not continuous, and the sample is picked by hand.
- No view of the money: tranches, SLAs and claim evidence live in spreadsheets.
- The contracting company and the mentor work outside the system (email, WhatsApp, paper checklists).
- Multi-centre providers get one flat list, not centre-by-centre accountability.
- None combine this with a simulator-based LMS, so practical evidence is uploaded, not produced.

## 4. Sub-sprints (each one PR, CI fully green before merge, report after)

| # | Sub-sprint | Depends on Muzi? | Size |
|---|---|---|---|
| U7-0 | Route to certification on each programme | No | Done (#225) |
| U7-1 | Template library (HQ official forms, TP own documents, field mapping, starter set) | No (files replace starters when they arrive) | 2 PRs |
| U7-2 | Projects, centres and contracting companies | Tranche milestones are configurable data | 2 PRs |
| U7-3 | Apply, interview, contract and enrol | No | 3 PRs |
| U7-4 | Evidence chain, mentors and moderation | No | 3 PRs |
| U7-5 | Reports, tranche claims and exit | EISA centre is a field; forms come via U7-1 | 2 PRs |
| U7-6 | Apply-to-exit billing and add-ons | No | 1 PR |

Each sub-sprint below follows the same pattern: scope, what leaders do, their weaknesses, what we add, ease of use
by role, and **gaps we fill and best recommendations** (in this sprint or proposed later). A detailed
`sprint-u7-N.md` is written before each sub-sprint starts and a report after it merges.

---

## U7-1 Template library

### Scope
- **Two owners, one library.**
  - *Official* (HQ): SETA and QCTO forms used by every TP: learnership agreement, employment contract,
    induction checklist, declaration, assessment plan, appeals, attendance register, logbook / mentor checklist,
    termination report, achievement matrix, exit verification application, quarterly monitoring report,
    SoR / SoWE, EISA registration. Tagged by body (QCTO, MICT SETA, Services SETA, …) and route.
  - *Provider* (TP back office): the TP's own QMS documents (policies, PoE index, induction pack, appeal form,
    letters). Visible to that TP only.
- **Upload as and when.** DOCX or PDF. Each upload is a new version with "what changed" and a start date;
  classes already running keep the version they started with unless HQ marks the change as required.
- **Field mapping.** On upload the system finds the fields (labels with blanks, `{{placeholders}}`, PDF form
  fields, signature and date lines) and suggests what fills each one (learner, ID, programme, project, company,
  mentor, dates). HQ or the TP confirms with one click per field. AI sees only the blank template, never learner data.
- **Required fields are locked.** Fields marked required by HQ cannot be removed by a TP copy.
- **Starter set.** Built from the documents Muzi already sent, so U7-3 to U7-5 work now; Muzi's and the SETA's
  files replace the starters when they arrive.
- **TP suggests to HQ.** A TP that receives a newer SETA form first can upload it for itself at once and tick
  "Suggest to HQ"; HQ reviews and publishes to all.
- **Output.** Every generated document is PDF, stamped with template version, generation time and a document ID,
  and stored against the learner, never edited after signing.

### What leaders do / weaknesses
Leaders ship fixed forms or let providers attach Word files. Changes need the vendor; nothing checks that a
filled form is complete.

### What we add
Versioned, uploadable, field-mapped templates with locked required fields and a completeness check on every
generated document.

### Ease of use
- HQ: drag a file in, confirm suggested fields, publish. A "Waiting for" list shows starters still to replace.
- TP: "Our documents" tab; copy an official one or upload their own; preview filled with a sample learner.

### Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| New SETA forms need a developer | Upload and map, no code | This sprint |
| Incomplete forms reach the SETA | Required fields locked, generation blocked until filled | This sprint |
| Which version was used? | Version and document ID stamped on every page | This sprint |
| TPs wait for HQ | TP can upload and use at once, suggest to HQ | This sprint |
| Scanned (image) PDF forms | Place fields on the page by clicking | Proposed later |
| Bulk re-issue after a form change | Re-generate for a class in one action | Proposed later |

---

## U7-2 Projects, centres and contracting companies

### Scope
- **Project = a SETA contract.** Funding SETA, contract number, programme(s), intake target, start and end,
  centres involved (one or many), contracting company or companies, SLA dates (registration, reports, exit) and
  a **tranche schedule** (milestone, amount, evidence required, due date). Defaults: MICT 3 tranches for
  internship/WIL, 5–6 for skills programmes and learnerships; editable per project.
- **Funder vs certifier.** The project holds who funds; the programme (U7-0) holds who certifies.
- **Centres.** A TC manager sees only their centre's learners across projects. Assessors and moderators are
  attached per project and can work across centres.
- **Contracting company back office.** The TP invites the company per project, with access that ends on a date
  (delegated, time-limited). The company sees only its learners on that project: interviews, placements, mentors,
  attendance, stipend proof upload. Access expiry is warned 14 days ahead and extendable by the TP.
- **Red flags on the project board.** SLA date within 14 days, intake short, mentor ratio over 1:5, documents
  missing, tranche evidence incomplete.

### What leaders do / weaknesses
Campus or class management exists; contracts, tranches and companies are tracked outside the system.

### What we add
The SETA contract as the hub: money, deadlines, centres and companies in one board.

### Ease of use
- TP admin: project wizard in 4 steps (contract, centres, company, tranches); board with traffic lights.
- Company: one link by email/WhatsApp, sign in, see "your learners" with today's to-dos.

### Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| Tranches in spreadsheets | Schedule with evidence per milestone, progress bar | This sprint |
| Companies outside the system | Company back office, time-limited | This sprint |
| Multi-centre accountability | Centre scope and centre totals per project | This sprint |
| SLA dates missed | Red flags and reminders 14 and 3 days ahead | This sprint |
| Grant cash forecast | Expected tranche cash per month | Proposed later |

---

## U7-3 Apply, interview, contract and enrol

### Scope
- **Apply.** The applicant photographs their ID. The system reads it and fills the form (names, ID number,
  date of birth, gender from the ID). Unreadable images are refused at upload with a retake tip. Edits that no
  longer match the ID block submission. SA ID checksum always checked.
- **Home Affairs live check** (add-on, TP switches on or off; billed per check). The SETA also verifies later.
- **Certified copies.** The certification date is read or entered: up to 3 months accepted, 3–6 months warned,
  over 6 months blocked. Upload time, IP and (on phones, with consent) location are recorded.
- **Invite-only interviews.** The company or TC invites shortlisted applicants; each link is tied to the
  applicant and opens only with a one-time code sent to their phone, so a shared link is useless. Applicants
  pick a slot from the interviewer's calendar; reminders by SMS/WhatsApp (add-ons) or email.
- **Optional screening test.** A short test per programme, switchable per project.
- **Contract.** The learnership agreement and employment contract fill from the data and are signed online by
  learner, employer and TP (typed name plus OTP, with time and IP). Missing signatures block enrolment.
- **Mentor ratio.** Assigning a sixth learner to a mentor warns (configurable, default 1:5).
- **Replacement rule.** A learner can be replaced only within 3 months of the start (configurable); after that
  the replace action is blocked with the reason.
- **Enrol.** Enrolment uses the existing seat and licence flow; the class must be open on the route (U7-0).

### What leaders do / weaknesses
Online or manual registration forms; documents uploaded and checked by hand later; interviews arranged by phone.

### What we add
ID-driven prefill with mismatch blocking, certified-copy age rules, OTP-locked interview links, contracts
generated and signed in place.

### Ease of use
- Applicant: 3 steps on a phone (photo ID, check details, upload documents), progress saved.
- TC manager: applicants board (New → Shortlisted → Interviewed → Contracted), bulk invite.
- Company: interview calendar and one-tap outcome (appoint, reserve, decline).

### Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| Wrong names and ID numbers | Read from the ID, mismatches blocked | This sprint |
| Old certified copies rejected by the SETA | 3 / 6 month rule at upload | This sprint |
| Interview links shared | Link plus one-time code to the applicant's phone | This sprint |
| Contracts unsigned or undated | Online signing, enrolment blocked until complete | This sprint |
| Late replacements rejected | 3-month rule enforced | This sprint |
| Bank details for stipends | Collected at contract, finance-only, encrypted | This sprint |
| Duplicate applicants across TPs | ID hash check within the TP | This sprint; cross-TP proposed later (POPIA review) |

---

## U7-4 Evidence chain, mentors and moderation

### Scope
- **Chain with send-backs.** Learner → mentor → assessor → internal moderator → (reports) → external. Each level
  can send back to any earlier level with a reason; the item returns to that person's to-do list.
- **Completeness gate.** Logbooks, checklists and assessment records cannot be signed with blank fields,
  signatures or dates. Simulator and workbench results are attached as evidence automatically.
- **Mentor checklists weekly.** Mentors sign on their phone; overdue checklists turn the learner amber for the TC.
- **Moderation.** 25% sample (configurable), **stratified** by centre, assessor, gender, race (where captured
  for SETA reporting), disability and result; plus every "not yet competent", new assessor and appeal.
  **Interim moderation per module**, not only at the end. Moderator report generated from the decisions.
- **Attendance and stipends.** Signed registers (existing attendance sessions) and bank statement proof per
  month; stored encrypted, visible to finance and auditors only.
- **AI query desk.** Assessors and moderators can ask questions about a portfolio; documents are redacted first
  (names and ID numbers replaced). AI never decides competence.

### What leaders do / weaknesses
Online PoE and moderation roles exist; moderation is usually end-of-programme with a hand-picked sample;
mentor sign-off is on paper.

### What we add
Send-backs at every level, a gate against incomplete records, stratified and interim moderation, mentor sign-off
on the phone, simulator evidence attached automatically.

### Ease of use
- Mentor: "Sign this week's checklist" from one WhatsApp/email link.
- Assessor/moderator: one queue across centres, keyboard-friendly, side-by-side evidence and criteria.
- Learner: sees exactly what was sent back and why.

### Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| Blank fields, missing signatures | Completeness gate before sign-off | This sprint |
| Mentor checklists incomplete | Weekly phone sign-off with reminders | This sprint |
| Moderation only at the end | Interim per module | This sprint |
| Sample ignores demographics | Stratified sample, shown with its spread | This sprint |
| Evidence typed in by hand | Simulator/workbench results attached | This sprint |
| Stipend proof scattered | Monthly register plus bank proof, finance-only | This sprint |
| External moderator visit prep | One-click visit pack per sample | Proposed later |

---

## U7-5 Reports, tranche claims and exit

### Scope
- **Monitoring reports** generated from live data on the SETA template (U7-1), due dates from the project SLA,
  reminder 14 and 3 days ahead; late ones are red on the board.
- **Tranche claims.** For each milestone the system lists the evidence required and shows what is ready; the
  claim pack is generated when complete.
- **Exit by route** (from U7-0):
  - *Legacy:* exit verification application (ETQA-EX02 style) with the portfolio list and achievement matrix,
    then record the SETA's verification outcome and corrections.
  - *QCTO:* Statement of Results and Statement of Work Experience, EISA registration with the programme's
    assessment centre or Quality Partner, then record the result and certificate.
- **SETA queries.** Each correction raised on the SETA system is logged against the learner, assigned, and
  closed with evidence; the AI query desk (redacted) helps draft answers.
- **Termination.** Termination report generated with reason and date; replacement rules from U7-3 applied.
- **HQ view.** Counts only across TPs (no learner data).

### What leaders do / weaknesses
MIS exports and SoR generation exist; reports are assembled by hand from several places, and SETA corrections
are tracked in email.

### What we add
Reports and claims generated from the same data, an exit path chosen by the route, and a SETA query tracker.

### Ease of use
- TP admin: "Reports due" list with a Generate button and what is missing.
- TC manager: "Ready for exit" list per class.

### Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| Late reporting | SLA-driven reminders and red flags | This sprint |
| Claims missing evidence | Evidence checklist per tranche | This sprint |
| Registration forms not filed | Exit blocked until the file is complete | This sprint |
| Corrections lost in email | SETA query tracker | This sprint |
| Direct upload to SETA systems | API where the SETA offers one | Proposed later |
| QCTO MIS export files | QCTO01/02-style exports | Proposed later |

---

## U7-6 Apply-to-exit billing and add-ons

### Scope
- **LMS package** (unchanged): courses, simulators, quizzes, assessments, presenter videos per learner seat.
- **Apply-to-exit package:** fixed fee per training centre per month plus a fee per active learner per month;
  extra centres add the fixed fee.
- **Add-ons**, metered and switchable by the TP: Home Affairs live ID check (per check), SMS (per message),
  WhatsApp (per message).
- HQ sets prices; invoices use the existing billing (invoices, credit notes, gateways).

### Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| Hidden per-message costs | Usage meter and monthly cap per TP | This sprint |
| Paying for idle centres | Centre billing starts on its first active learner | This sprint |
| Annual SETA contract pricing | Price per project term | Proposed later |

---

## 5. Non-negotiables (all sub-sprints)

- Locked footer on every tenant page and generated PDF.
- Tenant isolation by PostgreSQL row-level security; centre and company scope tested.
- POPIA: consent at apply, minimal data, encrypted ID numbers and bank details, audit log for every view of a
  sensitive document, retention per document type. No biometrics. Only redacted text goes to AI.
- API under `/api/v1`; thin controllers; strict types; web shell ≤ 170 KB gzip.

## 6. Still to come from Muzi (none of it blocks the build)

- Official forms (some tomorrow, the rest from the SETA): they replace starters in U7-1.
- Tranche milestones per project: entered as data in U7-2.
- EISA assessment centre / Quality Partner: entered on the programme route card.

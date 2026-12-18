# U7 Apply to exit: recap of every sub-sprint, for one approval

18 Dec 2026. Done: **U7-0** route to certification (#225), **U7-1a** template library (#226), **U7-1b** fields,
filled PDFs and the completeness gate (#227). In progress: **U7-2a** (approved).

Each sub-sprint below: what we build, what the leaders do and miss, ease of use by role, and my recommendations
(marked **now** = in that sprint, **later** = proposed). Every sub-sprint is one PR, merged only when CI is fully
green, with a report after.

Leaders referred to: **Wemasoft** (paperless registration to PoE, online moderation, invoicing), **skillSYMS /
eduSYMS** (digital PoE, QCTO exports, Statements of Results), **aNewSpring / New Leaf** (SETA moderation role),
**SETA systems** such as Services SETA LMIS (the SETA's side: enrolment, monitoring, exit).
Their shared gap: they put paper online but still let incomplete paper through; contracts, tranches and companies
live in spreadsheets; moderation happens at the end.

---

## U7-2 Projects, centres and contracting companies (2 PRs)
**U7-2a Projects and tranches.** A project is one SETA contract: funding SETA, contract number, type, programmes,
intake target, dates, allowance, centres, SLA dates (registration, quarterly reports, exit) and tranches (MICT
defaults: 3 for internship/WIL, 5 for learnerships and skills programmes; all editable). Classes belong to a
project. Board per project: intake, next SLA date, next tranche with its evidence ticked (agreements, registration
and results counted from the records; the rest ticked by hand), per-centre totals, and red flags (SLA within
14 days or late, intake short, mentor over 1:5, tranche evidence incomplete). Emails 14 and 3 days before each date.
**U7-2b Contracting companies.** Company records (fill the employer fields in templates); a company contact is
invited per project with access that ends on a date (warned 14 days ahead, extendable); a phone-friendly back
office with only their learners, placements and mentors; ratio warning; every view audited.
- Leaders: no contract object; companies outside the system or given open-ended access.
- Roles: TP admin one wizard and one board; centre manager sees their centre's share; company one link and a code.
- Recommendations: **now** tranches with evidence, SLA reminders, time-limited company access, centre totals.
  **later** expected tranche cash per month; Muzi's MICT milestone wording loaded as data when it arrives.

## U7-3 Apply, interview, contract and enrol (3 PRs)
**U7-3a Apply.** The applicant photographs their ID; the form fills itself (names, ID number, date of birth,
gender); unreadable photos are refused at upload with a retake tip; edits that no longer match the ID block
submission; SA ID checksum always. Certified copies: up to 3 months accepted, 3–6 months warned, over 6 blocked;
upload time, IP and (with consent) location recorded. Duplicate applicant within the provider caught by ID.
**U7-3b Invite-only interviews.** The company or centre shortlists and invites; each link opens only with a one-time
code sent to the applicant's own phone, so a shared link is useless. The applicant picks a slot; reminders;
outcome in one tap (appoint, reserve, decline). Optional short screening test per project.
**U7-3c Contract and enrol.** Learnership agreement and employment contract filled from the records (U7-1) and
signed online by learner, employer and provider (typed name plus a one-time code, with time and IP). Enrolment is
blocked until every signature is in. Mentor ratio warning at assignment. Replacement allowed only within 3 months
of the start. Bank details for stipends collected at contract, encrypted, finance-only.
- Leaders: forms filled by hand and checked later; interviews arranged by phone.
- Roles: applicant 3 steps on a phone; centre applicants board (New → Shortlisted → Interviewed → Contracted); company
  calendar and one-tap outcomes.
- Recommendations: **now** ID read-and-block, certified-copy age rule, OTP interview links, online signing,
  3-month replacement rule. **now (add-on, off by default)** live Home Affairs ID check, switched on per provider
  and billed per check (needs a verification provider account: HQ chooses one, e.g. a SA KYC service; the key is
  typed into HQ Integrations). **later** cross-provider duplicate check after a POPIA review.

## U7-4 Evidence chain, mentors and moderation (3 PRs)
**U7-4a Evidence chain.** Learner → mentor → assessor → internal moderator → (reports) → external, with send-backs
to any earlier level with a reason; the item lands on that person's to-do list. Nothing signs with a blank field,
signature or date. Simulator and workbench results attached as evidence automatically.
**U7-4b Mentors, registers and stipends.** Weekly mentor checklist signed on the phone (overdue turns the learner
amber). Monthly signed registers (from attendance) and bank-statement stipend proof, encrypted, finance and
auditors only. Repeating rows (registers, matrices) filled per learner/day in the templates.
**U7-4c Moderation.** 25% sample (configurable), stratified by centre, assessor, gender, equity (as captured for
SETA reporting), disability and result, plus every "not yet competent", new assessor and appeal. Interim
moderation per module, not only at the end. Moderator report generated. AI query desk on redacted documents
(names and IDs replaced); AI never decides competence.
- Leaders: online PoE and moderation exist, but at the end and on a hand-picked sample; mentors on paper.
- Roles: mentor 2 taps; assessor/moderator one queue across centres with evidence beside the criteria; learner sees
  exactly what was sent back.
- Recommendations: **now** completeness gate, interim and stratified moderation, phone sign-off, auto evidence.
  **later** one-click external moderator visit pack.

## U7-5 Reports, tranche claims and exit (2 PRs)
**U7-5a Reports and claims.** Monitoring reports generated from live data on the SETA template, due dates from the
project; claim pack per tranche when its evidence is complete; late items red on the board.
**U7-5b Exit by route.** Legacy: exit verification application (ETQA-EX02 layout), achievement matrix, then the
SETA's outcome and corrections. QCTO: SoR and SoWE, EISA registration with the programme's assessment centre /
Quality Partner, then result and certificate. SETA query tracker (each correction logged, assigned, closed with
evidence). Termination report. Exit blocked until the learner's file is complete. HQ sees counts only.
- Leaders: MIS exports and SoR exist; reports assembled by hand; corrections tracked in email.
- Roles: TP admin "Reports due" with Generate and what is missing; centre manager "Ready for exit" per class.
- Recommendations: **now** SLA-driven reports, claim packs, exit by route, query tracker. **later** QCTO01/02-style
  MIS export files; direct upload where a SETA offers an API.

## U7-6 Apply-to-exit billing and add-ons (1 PR)
LMS package unchanged (per learner seat). Apply-to-exit package: fixed fee per training centre per month plus a fee
per active learner per month; billing for a centre starts with its first active learner. Add-ons metered and
switchable by the provider: Home Affairs check (per check), SMS and WhatsApp (per message), with a monthly cap.
HQ sets every price; invoices use today's billing.
- Recommendations: **now** usage meter and caps, centre billing from first active learner. **later** price per
  project term for annual SETA contracts.

---

## Order and size
U7-2a → U7-2b → U7-3a → U7-3b → U7-3c → U7-4a → U7-4b → U7-4c → U7-5a → U7-5b → U7-6 (11 PRs).

## Decisions I need from you (with my recommendation)
1. **E-signature:** typed name plus a one-time code to the signer's phone, with time and IP stamped
   (recommended). SA's ECTA generally accepts electronic signatures where a law does not demand an "advanced"
   one; ask the SETA (via Muzi) to confirm they accept them on agreements. Alternative: a drawn signature too.
2. **Home Affairs check:** build it as an add-on now, with the provider HQ chooses; off until HQ adds the key.
3. **SMS / WhatsApp:** use the gateways already set up in HQ Integrations for codes and reminders; email stays free.
4. **Prices:** HQ enters them in Packages; nothing hard-coded.

## Decisions (Srini, 18 Dec 2026)
All 11 PRs approved. E-signature: typed name plus one-time code **and mandatory location** (no location, no
signature; POPIA consent shown; rounded to about 100 m; visible to provider admins and auditors). A location
outside South Africa or far from the centre or workplace **does not block signing**: it is marked on the record and
the provider is alerted at once. Learners whose device gives no location sign in person at the centre, confirmed
by a centre manager with their own location and code. Home Affairs check as an add-on; SMS/WhatsApp through HQ
Integrations; all prices set by HQ.

## Still to come from Muzi (none blocks the build)
Official forms (replace the starters), MICT tranche milestones (entered on the project), EISA centre / Quality
Partner (on the programme route card).

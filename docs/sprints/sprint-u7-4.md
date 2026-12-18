# Sub-sprint U7-4: Evidence chain, mentors and moderation

Status: approved with the U7 recap (Srini, 18 Dec 2026). Three PRs.

## What already exists (built in earlier sprints)
Assessor decisions with the simulator run or observation checklist as evidence (fingerprinted); internal moderation
sampling (every not-yet-competent, a new assessor's first judgements, and a share of the rest), appeals within 14
days, moderator send-back to the assessor; mentor confirm/query of logbook days by code-gated link; attendance
registers with geofence.

## What the leaders do / weaknesses
Online PoE and a moderator role exist (Wemasoft, aNewSpring); moderation is at the end of the programme, on a sample
picked by hand that ignores demographics; mentors sign on paper; stipend proof is collected in email.

## What we build
- **U7-4a Moderation to SETA standard.** Sample at least **25%** (configurable upwards), **stratified**: per class
  and module, coverage by centre, assessor, gender, equity group, disability and result; strata with no moderated
  judgement are flagged and **Top up the sample** adds judgements from them. **Interim moderation per module** (not
  only at the end). The **moderation report** is generated on the SETA template (U7-1) for the class and module.
- **U7-4b Mentors, registers and stipends.** Mentors get the link again automatically when days wait more than 7
  days, and the learner turns amber for the centre. **Monthly stipend proof** per project: the signed register and the
  bank statement (encrypted, finance only), uploaded by the provider or the company. Tranche evidence for registers
  and stipend proof is then counted for the months elapsed.
- **U7-4c Send-backs and the query desk.** The assessor can **send back to the learner** ("more evidence", with what
  is needed) and **to the mentor** (re-confirm days); every level now sends back with a reason. **Completeness gate**:
  a competent judgement also needs feedback and the assessor's declaration. **AI query desk**: the assessor or
  moderator asks about a learner's evidence; names and ID numbers are replaced before anything is sent, and the AI
  only explains; it never decides competence.

## Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| Sample ignores demographics | Stratified coverage and top-up | U7-4a |
| Moderation only at the end | Interim per module | U7-4a |
| Moderation report by hand | Generated on the SETA template | U7-4a |
| Mentor checklists late | Automatic re-send after 7 days; amber learners | U7-4b |
| Stipend proof in email | Monthly upload, finance only, counted for tranches | U7-4b |
| One-way corrections | Send-back at every level | U7-4c |
| Assessors stuck on a portfolio | Redacted AI query desk (explains, never decides) | U7-4c |
| External moderator visit pack | One-click pack per sample | Proposed later |

# Sprint CW1: content wave 1, Technical Support and Cellphone Repair at full coverage

## Why
Srini (9 Dec 2026): "for many programmes it's not complete 100%; at least a couple of programmes should be 100% production ready." The Production board counts, for every QCTO outcome, whether it has a lesson, a simulator and assessment questions, and whether those have passed every gate (SME review, all four languages, plain words).

## What "100%" can honestly mean in this sprint
- **Coverage (built here):** every outcome of both programmes has a published lesson, a published simulator step and assessment questions.
- **Ready (needs people):** the board's "Fully ready" also needs a subject expert's review on record and reviewed isiZulu, isiXhosa and Afrikaans. Those are sign-offs by people. MCS must not record them on an expert's behalf.
  - New lessons and simulators are published *without* a review on record, like the demo simulators. They show as "Published", waiting for SME review.
  - Question banks are saved as **drafts**. The platform already refuses to publish a knowledge test until an SME has reviewed it, and that rule stays.
  - When the SMEs sign off in Studio, the board moves to "Fully ready" outcome by outcome.

## What market leaders do
- **Content libraries (Cengage, Pearson):** expert-written but static. There's no link from an outcome to a simulator step, and no local languages.
- **AI course builders:** fast, but they publish unreviewed content straight to learners as final.

**Our approach:** drafted by MCS against each outcome and the plain-words gate, published so the demo and the pilot can use it, and flagged clearly for SME review.

## What we build
1. **A content pack and importer:** `php artisan content:wave1`, idempotent; it skips codes that already exist. `./deploy.sh artisan content:wave1` puts it on a server. The demo seeder runs it too.
2. **Technical Support (24 outcomes):**
   - 7 new lessons (TS-L04 to TS-L10), so every duty area has one;
   - 6 new simulators (TS-S04 to TS-S09): the helpdesk desk (VPN escalation, a locked account, a printer with no network), the office desk (phishing and malware), the laptop bench (replace a failing drive safely), and a conversation (a new starter's first day);
   - families and difficulty set;
   - a 4-question draft bank per outcome (96 questions), one knowledge test per duty area.
3. **Cellphone Repair (27 outcomes):** lessons for every duty area, new simulators for the outcomes the five flagship scenarios don't reach (board-level basics, software services, IMEI checks, workshop operations), and 3 draft questions for every outcome (81 questions). It ships in the same PR.

## Gaps we fill and best recommendations
| Gap | What we build | When |
|---|---|---|
| Two programmes far from full coverage | Lessons, simulators and question drafts for every outcome | **CW1** |
| "100%" could hide that no expert has looked | Published or drafted, never marked as reviewed; the board says what waits for an SME | **CW1** |
| Translations of the new content | AI drafts into isiZulu, isiXhosa and Afrikaans through Studio once the AI key is set, then a reviewer per language | Next (needs the key and reviewers) |
| Pictures and presenter videos for the new lessons | Studio's avatar and image blocks once the keys are set | Later |
| The next programmes | Same pack format: Laptop and PC Repair and Systems Support next | Later |

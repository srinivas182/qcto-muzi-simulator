# Report U7-3c: Contract, signing with location, and enrol

Spec: [sprint-u7-3.md](sprint-u7-3.md). Decisions (Srini, 18 Dec 2026): location mandatory to sign; far away or
abroad signs and alerts the provider (not blocked); no location on the device: in person with a centre manager.

## What was built
- **Accepting into a SETA project's class starts the contract** instead of inviting the learner: the learnership
  agreement, plus the fixed-term employment contract (not for skills programmes), from the templates in force
  (U7-1), filled from the records (learner, class, programme, project, company). The company that appointed the
  applicant at interview (U7-3b) becomes the learner's company. Contracting is refused with a list of what is
  missing (empty required fields, no company, a signer without a cell number); the learner stays in the class and
  the provider presses **Start contract** once fixed.
- **Three signers**: learner, employer (the company's contact) and provider (the person who started it). Each gets
  their own link; the page shows nothing until the **one-time code** sent to that signer's phone is entered.
- **Signing**: read the documents (drafts made fresh), tick the POPIA consent, **share location** (required: the
  Sign button stays off without it), type the full name as on the documents. Name mismatches are refused.
  Learners on a project with an allowance add their **bank account** (encrypted; finance only).
- **Location checks**: stored to about 10 m (shown rounded); distance from the centre computed. **Outside South
  Africa** or **further than the provider's limit** (default 50 km; Academy add-ons) still signs, is marked on the
  record, and the provider's people are emailed at once.
- **In person**: for a signer whose device gives no location, a centre manager sends the signer's code, the signer
  reads it out, and the manager confirms with their own location. Marked "in person".
- **All signed**: final documents are made with every signature ("Signed electronically by … on …, one-time code;
  location recorded"), the enrolment is marked signed, and only now is the **learner invited** to the app.
- **Contracts card** on each project: every learner, every signer's state, flags, locations, Send again, Copy link
  (when SMS is not set up), Sign in person, and the replacement deadline.
- **Replacement**: a learner can be replaced only within the project's window (default 3 months from the class
  start); after that it is refused with the date. The replaced learner is withdrawn, the new one accepted (and
  contracted).
- **Home Affairs add-on switch** (Academy add-ons): can be switched on only once HQ has chosen a verification
  service and added its key (`HOME_AFFAIRS_PROVIDER` and `HOME_AFFAIRS_KEY`); billing per check comes in U7-6.
- **Stipend bank account**: `stipends.manage` (finance) only; each look audited.

## Checks
API ContractsTest (3 tests, 74 assertions: contract on accept, company from the interview, code-gated link,
documents readable only by that signer, location required, bank required, name mismatch, far-away alert, in-person
signing, final PDFs with signatures, learner invited only at the end, finance-only bank, missing-details path,
replacement window, add-on switch). Full API suite. Web 466 tests. First load 159.6 KB; play part 13.8 KB; flow part
4.3 KB. Mobile 71 tests.

## Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| Unsigned or undated contracts | Online signing; learner starts only when all have signed | Done |
| Proxy or remote signing | Code to own phone + mandatory location + alerts | Done |
| No location on the device | In person, confirmed by a centre manager | Done |
| Late replacements | Window enforced | Done |
| Stipend details on paper | Encrypted at signing, finance only | Done |
| Live Home Affairs check | Switch ready; connect once HQ picks a service | When HQ chooses |
| Drawn signatures | Optional drawn signature in addition | Proposed later |
| The public language part is near its budget (13.8 KB) | Move public pages' words to their own part | Next public page |

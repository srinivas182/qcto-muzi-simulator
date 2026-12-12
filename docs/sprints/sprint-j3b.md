# Sprint J3b: Ask for the business: providers, HQ and assessors, with confirmed actions

Status: **approved** (Srini, 12 Dec 2026: "j3a, j3b and any other recommendations").

## Why
J3a answers learners, trainers and "how do I…" questions. Provider owners, HQ and assessors also need answers
about their own work: seats, invoices, applications, provider health, the content pipeline and what is waiting to
be assessed. They also need help acting on the answer, never acting by itself.

## What market leaders do, and where they fall short
| Product | What it does | Weakness for our users |
|---|---|---|
| HubSpot / Salesforce AI assistants | Business questions over CRM data | Generic; no QCTO, seats or assessment concepts |
| Docebo / Absorb admin AI | Report questions in an LMS | Admin-only; no assessor or HQ view; English only |
| Intercom Fin actions | Runs actions for customers | Acts automatically; risky for learner data |

## What we build
**Business facts, each only for the permission that already opens that screen**
- Seats (licences.manage or billing.tenant): per programme, seats bought, used, free, renewal date and
  whether it renews.
- Invoices (billing.tenant): open and overdue invoices with amounts and due dates.
- Applications (learners.manage): new and contacted applications, the oldest waiting, per programme.
- Assessments (assessments.review): what is waiting to be marked, judged or observed, the oldest waiting, and
  the first few items (learner names replaced, as in J3a).
- Moderation (moderation.perform): open moderation samples and the oldest.
- HQ (platform): providers with status, active learners and seats (providers.view); drafts waiting for expert
  review per programme, AI-made and with open comments (content.author / content.review); overdue invoices
  across providers (billing.view). Counts only, never learner names.

**Confirmed actions**: Ask can suggest an action card. Nothing happens until the person presses Confirm. First action:
send a learner a reminder (the existing "Nudge" message, by SMS or WhatsApp in the learner's language), for
staff who may already nudge learners (learners.manage).

**Trainer "My classes" page** (recommended in J3a): the page was still a placeholder. It now lists the classes
you facilitate (or, for managers, the running classes), with progress, quiet learners, where learners are on the
path, and buttons for Class mode, the progress grid and the class.

## Security and POPIA
Same rules as J3a: permission-checked facts, row-level security, names replaced, nothing stored except the
audit entry. An action card names the real learner only on the person's own screen. The action goes through
the existing endpoint with its own permission check and audit entry.

## Gaps we fill and best recommendations
| Gap against the leaders | Our answer | When |
|---|---|---|
| Generic business assistants | Seats, invoices, applications and QCTO assessment work in plain words | This sprint |
| Admin-only AI | The same Ask for owners, assessors, moderators and HQ | This sprint |
| AI that acts on its own | Action cards with a Confirm button, through the normal permission checks | This sprint |
| Trainers had no "My classes" page | Built, with path, quiet learners and quick buttons | This sprint |
| More actions (enrol from an application, book a class, chase an invoice) | Add one at a time, each with Confirm | Later |
| Weekly summary by email or WhatsApp for owners | "Your week" digest from the same facts | Later |

## Report (12 Dec 2026)

**Built**
- Ask now knows the business, each part only for the permission that opens the matching screen: seats per
  programme, open and overdue invoices, website applications, assessment work waiting (names replaced),
  open moderation samples; for HQ, providers' health, the expert review queue per programme and overdue
  invoices across providers (counts only).
- Action cards: Ask may suggest "Send {learner} a reminder" (staff with learners.manage). Nothing is sent until
  the person presses "Yes, send it"; it goes through the existing nudge endpoint, with its own permission check
  and audit entry. Unknown learners and any other kind of action are dropped on the server.
- "My classes" (`/teach`): the trainer's classes (managers see the running classes) with average progress,
  quiet learners, where learners are on the path, and buttons for the class, Class mode, the progress grid and
  attendance. API `GET /teach/classes`.
- Hotfix (separate PR): the class page read the J1 per-unit path in the wrong shape and would not open.

**Checks**: API 376 tests, PHPStan, Pint; web tests, lint, build, first load 165.6 KB; mobile 65 tests,
bundle 3.49 MB.

## Gaps we fill and best recommendations (after the build)
| Item | Status |
|---|---|
| Business, assessor, moderator and HQ answers | Done |
| Confirmed reminder action | Done |
| My classes page | Done |
| More actions: accept an application and enrol, chase an overdue invoice, book a class | Proposed, one at a time |
| Weekly "your week" digest for owners by email or WhatsApp | Proposed |
| Streaming answers; speaking in the app (needs the microphone decision) | Proposed |

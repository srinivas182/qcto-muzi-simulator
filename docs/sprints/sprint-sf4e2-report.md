# SF-4e-2 report — the learner's document wallet

Spec: `sprint-sf4e.md` (SF-4e). Built 20 Dec 2026.

- `App\Documents\LearnerWallet`: the learner's documents class by class: the acceptance letter, the induction checklist
  (with a "Read and sign" link while unsigned, "being prepared" until the academy countersigns), the Statement of Work
  Experience (confirmed days, signed by the mentor or not) and the Statement of Results once issued.
- API: `GET /learn/documents` and `POST /learn/documents/link` (learner). The app opens a document through a one-time
  link (`GET /learn/documents/file/{token}` on the academy's own domain) that works once and lasts five minutes, so the
  phone's own viewer shows the PDF without the sign-in token. Downloads reuse the existing endpoints, which only serve
  the learner their own documents; opening by link is audited as `wallet.document_opened`.
- Web: **My documents** page (`/learn/documents`) with a link on the learner home.
- App: **My documents** screen, opened from the Me tab.
- Strings in en/af/zu/xh (prefix `wal`, in the "play" part every learner already loads; 14.1 KB of 15 KB).
- Tests: LearnerWalletTest (states, one-time link, another learner sees nothing), documents.test.tsx (web) and
  test/documents.test.tsx (app). All checks pass: 543 API, 501 web, 73 app tests; first load 161.2 KB.

## Gaps we fill and best recommendations
| Gap / recommendation | Status |
|---|---|
| Learners download their own letters and statements on the phone, without asking the academy | delivered |
| Every document carries a number and a QR check | delivered (from SF-3a) |
| Sign the induction checklist inside the app (today: on the website) | proposed for later |
| Notify the learner when a new document is ready | proposed for later |

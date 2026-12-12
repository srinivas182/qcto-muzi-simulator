# Sprint C5 — the service desk, cinematic

Part of `programme-technical-support.md` (approved 12 Dec 2026).

## Leaders, and their weaknesses

- **Contact-centre call simulators:**
  - Strengths: good soft-skills practice.
  - Weaknesses: they start mid-conversation, with no sense of the agent's desk; heavy video for every call; nothing on
    identity checks for account recovery.
- **ITSM vendor training (ServiceNow, Jira Service Management):**
  - Strengths: tool training.
  - Weaknesses: they teach the tool's buttons rather than the judgement: when to refuse, when to escalate, how to write
    an article others can use.

## What we build

1. **The agent's desk before every customer call:**
   - The phone rings on a photo of the 3D desk: the headset, IP phone and laptop models; a 10–11 KB still, nothing to
     download on a slow line.
   - The learner taps **Put on your headset and answer**, and the customer's first words play after that. It isn't
     graded.
   - During the call, the headset-on desk heads the conversation.
   - Rush hour (calls back to back on one clock) goes straight in.
2. **TS-S32 "A new phone, no codes"** (Accounts and access), with two causes:
   - The call-back confirms the caller: remove the lost authenticator, send the enrolment link, and test a sign-in
     together.
   - The call-back reaches the real person, who lost nothing: change nothing and report to the security lead.
   - Outcomes: TS-5.2, TS-5.3, TS-6.2.
3. **TS-S33 "Write it up once"** (Service desk tickets): a knowledge article for a recurring fault, written either for
   the IT team or as a plain-words guide for staff.
   - A searchable title, the right content for the reader, escalation with evidence, sent for review, linked to the
     tickets.
   - Outcomes: TS-6.3, TS-1.4, TS-1.3.
4. **The service desk gets:**
   - a **Knowledge base** window (in every job: real desks have one);
   - **multi-factor tools** in the Directory, hidden unless the job opens a case, so the other service-desk jobs look
     as before.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Calls start cold | The phone rings at the agent's desk; the learner answers | **This sprint** |
| Account recovery without an identity check | A call-back is required before any change; the attacker variant is reported, not obeyed | **This sprint** |
| Knowledge articles not practised | Title, reader, steps, escalation, review | **This sprint** |
| The same desk for every call | Desk props per job (sales, finance, a branch) | Later |
| A live 3D desk on strong devices | Render the agent's desk live where the device can, instead of the still | Later |

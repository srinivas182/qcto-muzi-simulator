# Sprint W11 spec: HQ set-up made easy, and AI simulator authoring with feedback

## Why
Srini (9 Dec 2026):
- Set the email provider in HQ Settings rather than in `.env`.
- Give HQ hint steps on what to configure.
- In the demo, show Muzi how to create a simulator for a use case, then give feedback that makes it better instead of recreating it.
- "Muzi should feel wow."

## What market leaders do
| Leader | What they do | Weakness for us |
|---|---|---|
| Moodle / Totara | Email over SMTP from the admin screen; a long settings tree | No guidance on what to set up first; no Brevo API; no test button in the same place |
| TalentLMS, Docebo | An onboarding checklist for admins; AI course drafts from a prompt | Drafts are slides and quizzes, not hands-on simulators. "Regenerate" throws the draft away and starts again |
| Labster, Immerse, Transfr | High-end 3D simulations built by their own studios | Customers can't make a new scenario themselves; a new one takes the vendor months |
| Articulate Rise / Storyline AI | AI assistant inside the authoring tool | Branching sims are built by hand; there's no "apply this feedback to the whole scenario" step |

## What we build
1. **HQ → Settings → Email.**
   - Choose Brevo (API), SMTP, or "log only".
   - Set the key or password, and the sender address and name.
   - Values are stored encrypted and are write-only (only the last four characters are shown).
   - They win over `.env` at runtime; clearing them falls back to `.env`.
   - Queue workers restart on save.
   - "Send a test email" goes to the signed-in HQ user and carries the locked MCS footer.
2. **HQ set-up checklist** on the HQ home: email, AI key, an academy, a published academy website, 25 simulators per programme, the SME review queue, voices and the avatar.
   - Each step shows done or not done, why it matters, and a link to where you do it (deep links straight to the right Settings card).
   - The next step is highlighted.
   - It shows counts only.
3. **Create a simulator from a description** (Scenario Studio home).
   - Choose a programme, describe the job in a few sentences, or start from a ready example.
   - The AI chooses the scene (from the scenes the programme already uses), outcomes, title, skill family, difficulty, customer brief and steps.
   - It is saved as an unpublished **AI draft** and the studio opens on it with the live 3D preview.
4. **Improve with feedback** in the Scenario Studio.
   - Write what to change, or tap a quick suggestion such as "Add one more safety step" or "Make it harder".
   - The AI revises the same simulator: same code and id, same scene, the rest kept.
   - The studio shows the original description and a history of the feedback applied.
   - The English review resets, so an expert must check it again before it is published.

## Safety and compliance
- Only programme content and HQ's own description or feedback go to the AI, never learner data (POPIA).
- AI drafts never count as reviewed. Publishing still needs an SME's review, as before.
- Secrets are never returned or audited. Only setting names are audited, and every AI creation or improvement is audited.

## Gaps we fill and best recommendations
| Gap | What we build | When |
|---|---|---|
| A new HQ admin doesn't know what to set up | Set-up checklist with deep links | **W11** |
| Email needs server access to change | Email provider in Settings, test button | **W11** |
| New simulators need a developer or a vendor | Describe a job and get a draft simulator in about a minute | **W11** |
| "Regenerate" loses good work | Improve the same draft with feedback, with history | **W11** |
| Academies can't ask HQ for a simulator | "Request a simulator" from the academy, shown in an HQ queue with one-click "Draft it with AI" | Proposed W11b |
| Learner feedback isn't connected to authoring | "This step was confusing" from learners, grouped per step in the studio | Proposed later |
| Batch growth to 25 per programme | "Draft the missing families" for a programme, one family at a time, each needing review | Proposed later |

# Sprint V1 — expert review and sign-off of simulators

Part of the Technical Support programme plan (`programme-technical-support.md`). Approved by Srini, 12 Dec 2026.

## What leaders do, and their weaknesses

- **TestOut and similar lab vendors:**
  - Review is internal, and the buyer sees a finished product with no expert trail.
  - Providers cannot show QCTO who checked the practical content.
- **LMS review tools (Articulate Review, Moodle workflows):**
  - Comments on slides or pages, but not on a simulator's step while it is being played.
  - No picture of what the reviewer actually saw in 3D.

## What we build

1. **Statuses:** every published simulator has one: not reviewed, in review, changes asked, or validated (for this content
   version). The status comes from a new `simulator_reviews` record plus the open reports.
2. **Report a problem while playing:**
   - The report is tied to the step the expert is on.
   - It can carry a JPEG of the 3D view, taken in the same frame so no drawing buffer is kept. JPEG and PNG only, at
     most 1.5 MB, stored privately, and checked by its file signature.
3. **Validate:**
   - Only an expert (permission `content.review`) can validate, and only with no open reports.
   - It writes "Validated by [name]" on the live simulator, which is the same `review.en` sign-off the studios and the
     provider gallery already show.
   - A later content change, or a new report, reopens it.
4. **Ask for changes:** the expert sends it back with the reports and an optional note. MCS authors fix the simulator
   and mark each report fixed.
5. **Gallery for HQ content staff:**
   - Status badges, progress per programme ("9 of 25 validated") and a status filter.
   - Providers see only the expert's name, never HQ's review workings.
6. Audit entries: `simulators.reported`, `simulators.validated`, `simulators.changes_requested`.

## V1b — inviting reviewers

HQ had no screen to add a person; the only way was a server command that printed a password. Now:
- "Roles & staff" shows the **HQ team** (name, email, HQ roles, joined or invited).
- **Invite a person** takes a name, an email and an HQ role only. It creates the account with a random password that
  nobody knows, and emails a link valid for 7 days (`PasswordResetService::welcome`) to choose their own password.
- **Send again** works for people who have not joined yet.
- Audit entries: `platform.staff_invited`, `platform.staff_invite_resent`.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| No expert trail a provider can show QCTO | "Validated by [name], [date]" on each simulator, audited | **This sprint** |
| Comments without context | Reports tied to the exact step, with a picture of the 3D view | **This sprint** |
| Validation going stale after edits | A content-version check reopens a validated simulator | **This sprint** |
| Experts outside HQ | Provider-side reviewer access, scoped to that provider's programmes | Later |
| Email nudges | A weekly email to reviewers listing what is waiting for them | Later |

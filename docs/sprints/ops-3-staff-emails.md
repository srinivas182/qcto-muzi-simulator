# OPS-3: HQ corrects staff emails (22 Dec 2026)

Pending since the Brevo invitation issue (an academy admin's invitation went to a mistyped address and never arrived).
Today HQ can only invite again; the wrong invitation stays open, and a staff member's wrong address can't be changed.

## What leaders do

Google Workspace and Microsoft 365 admins can change a user's address and resend an invitation from the admin
console. Weakness: in multi-tenant LMSs (TalentLMS, Docebo) the platform owner usually has to impersonate the
customer's admin to do it.

## What we built

- **HQ → Providers → an academy → People** (`providers.manage`):
  - **Correct email** on each staff member (unique within the academy; the address must be confirmed again).
  - **Invited, not yet joined**: open staff invitations with "Email not delivered" when the send failed, and
    **Correct email → Save and send again**: the old link stops working and a new invitation goes to the right address.
- Both are audited (`staff.email_corrected`, `staff.invitation_email_corrected`) without the addresses.
- Tests: StaffEmailsTest, providers.test.tsx (OPS-3).

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| A wrong invitation can't be fixed by HQ | Correct and resend in one step, old link revoked | This sprint |
| HQ can't see that an invitation bounced | "Email not delivered" on the invitation | This sprint |
| Academy admins fixing their own staff's address | The same action in Admin → Team | Proposed later |

# MENTOR-1: the mentor's link and one-time code also go by email

Approved by Srini, 29 Dec 2026. Why: testers (and many real mentors) can't receive the SMS/WhatsApp on the
mentor's phone; with email the whole flow can be tested and, live, the mentor gets both.

## What changes
- Placing a learner (Classes → class → learner → **Workplace**): **Mentor's email** is required for a mentor who
  confirms by link, unless the provider ticks **"This mentor has no email"** (then WhatsApp/SMS only, as before).
  Stored in lower case; shown to staff only.
- **Send mentor link** (and the weekly automatic link) goes to the cell number **and** the email: the same link, a
  short professional email with an **Open** button; the learner's first name only.
- **Send me a code** on the mentor's page sends the one-time code to the cell **and** the email; the page shows both,
  masked ("••• 101 and t•••@khanya.example"). Codes are still single-use, time-limited and rate-limited.
- Mentors with an account (confirm by account) are unchanged.

## Market leaders
Workplace logbook tools (for example e-portfolio and SETA logbook apps) either require the mentor to have an account
and password, or send only email links. Weakness: mentors without email or data can't take part, and accounts are
forgotten. We keep no account and no password, and offer both channels.

## Gaps we fill and best recommendations
| Gap / recommendation | When |
|---|---|
| Mentor gets the link and code by email and cell | This sprint |
| Provider can place a mentor who has no email | This sprint |
| Testers can test the mentor flow with their own email | This sprint |
| Mentor chooses their preferred channel on first open | Proposed for later |

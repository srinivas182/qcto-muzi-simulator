# Security incident plan (SEC-7)

What to do when something looks wrong: a blocked attack that keeps coming back, an account taken over, a virus
found in stored files, data seen by someone who should not see it, or the server misbehaving. Print it, and keep a copy
outside the platform. This is an operating plan, not legal advice: for any real breach of personal information, also
speak to a POPIA lawyer.

## Who

Fill in before go-live and keep it current.

| Role | Person | Phone |
| --- | --- | --- |
| Incident lead (decides, keeps the timeline) | | |
| Technical lead (server, code) | | |
| Information Officer (POPIA, Regulator, people affected) | | |
| Academy contact list (for notices) | HQ → Providers | — |

## The first hour

1. **Write down the time** and what was seen, by whom. Keep a timeline from now on (a shared document outside the
   platform).
2. **Contain, don't destroy.** Do not delete logs, users or files: they are the evidence.
   - Account taken over: HQ → Roles & staff → reset two-step; the person uses "This wasn't me" or "Forgot password"
     (this signs out every device). For an HQ admin, also change the HQ API keys they could see.
   - An address attacking: HQ → Security shows it; it is usually blocked already. For a wider attack, turn on
     Cloudflare's "Under Attack" mode.
   - A harmful stored file: `./deploy.sh artisan uploads:rescan --quarantine` (moves, never deletes).
   - Keys or passwords may have leaked: change them where they were issued (AI, email, payment gateways,
     WhatsApp, DigitalOcean, Cloudflare, GitHub), then in HQ → Integrations or `.env.production`, then
     `./deploy.sh update`.
   - The server itself may be compromised: take a DigitalOcean snapshot first (evidence), then build a fresh droplet
     from the repository and the last backup that is known to be good (`./deploy.sh install`, then `restore`).
3. **Look** at what happened: HQ → Security (events, blocks), HQ → Audit log (who did what), `./deploy.sh logs app`.
4. **Tell the incident lead** and agree the next check-in time.

## Was personal information reached?

If there are **reasonable grounds to believe** that someone without permission accessed or acquired personal
information (POPIA section 22), notification is mandatory:

- **The academy's learners and staff** are the academy's data: Mayura Consultancy Services processes it for the
  academy (an operator, section 21). Tell the academy at once, with what is known. The academy, as the responsible
  party, notifies the Information Regulator and the people affected. Help them with facts and wording.
- **HQ's own data** (academy contacts, billing, HQ staff): HQ is the responsible party and notifies itself.
- The Information Regulator is notified **only through its eServices portal** (eservices.inforegulator.org.za), as
  soon as reasonably possible after the discovery. Email or the old SCN1 form no longer count.
- The people affected are told in writing (email, or on the platform), with enough detail to protect themselves
  (change a password, watch for phishing in the academy's name), and who to contact.

What to collect for the notice: when it started and was found, what kind of information (names, ID numbers, contact
details, results), how many people, how it happened, what has been done, and what people should do.

## After

1. Fix the cause, with a test so it cannot come back (like the guards in `tests/Feature/Security`).
2. Restore drill if data was restored (`./deploy.sh drill`).
3. A short written review within a week: timeline, cause, what worked, what changes. No blame; the aim is the fix.
4. Update this plan and `docs/security/cloudflare-and-server.md` with what was learnt.

## Practise

Twice a year, walk through one made-up incident in 30 minutes (for example: "an academy admin's laptop was stolen
while signed in"). Check that the people and numbers above are still right.

# Sprint CW2 report: shipped as specified below

## Why
Srini (9 Dec 2026):
- "Make sure each programme has 25 simulators." The W9 rotation needs at least three different jobs per skill family.
- "The hero box changes for all programmes, under 'Become job-ready in IT': it would confuse visitors."
- "Wherever there is a password, give an eye icon."

## What we build
1. **Technical Support from 9 to 25 simulators** (TS-S10 to TS-S25), in **five skill families of five**: Hardware, Service desk tickets, Networks and connectivity, Accounts and access, and Security and data. Every family has easy, medium and tough jobs. They use all the kits:
   - laptop and PC benches;
   - the server-room rack;
   - the helpdesk, office and security-operations desks;
   - phone conversations.

   The two network jobs from wave 1 (TS-S04 and TS-S08) move to the new Networks family, only where HQ has not changed their family.
2. **Content packs per programme in waves:** `content:wave1` (also callable as `content:load`) loads every pack in order and stays idempotent.
3. **The hero carousel explains itself.** Each slide says "Programme 1 of 3", the programme's name and how many job simulators it has. The card is labelled "A job you'll practise". There are two links: "Try this job, guided" and "About this programme". Simulator counts on the site now count all of a programme's simulators, not just the 6 shown.
4. **An eye icon on every password and secret field.** It's on web sign-in, HQ's AI, voice and avatar key fields, the payment-gateway secret keys, and app sign-in. It's labelled "Show password" / "Hide password" in all four languages.

## Gaps we fill and best recommendations
| Gap | What we build | When |
|---|---|---|
| Families too small for the rotation | Technical Support: 25 jobs, five families of five | **CW2** |
| The hero looked like one job was the whole offer | Programme-labelled slides with counts and links | **CW2** |
| Passwords and keys couldn't be checked before submitting | An eye toggle everywhere | **CW2** |
| The other 12 programmes below 25 | Cellphone Repair next, then the workbench programmes, then desk and conversation | Next |
| More 3D parts on the PC bench for more varied jobs | New props as jobs need them | With each programme |
| The hero headline is the academy's own text | The academy edits it in Account → Website, for example "Become job-ready on real-work simulators" | Academy |

## Checks
- API: Sites and Content tests pass. The content test now checks 25 Technical Support simulators in five families of five. PHPStan and Pint are clean.
- Web: 216 unit tests pass (sign-in now checks the eye toggle). Types, lint and build pass. The shell is 167.0 KB of 170 KB.
- Mobile: 62 tests and types pass.
- e2e: 9 journeys pass.

# OPS-5: a fresh start for the demo, HQ kept (22 Dec 2026)

Srini, 22 Dec 2026: "once all done, so we can reset full demo data except HQ and do fresh demo". Every academy goes
(Muzi Academy, Mayura Academy, Ubuntu and all test sign-ups); HQ keeps its own work. Srini asked for a recommendation
on HQ's lists; since everything is still test data, they are cleared too, and the audit log stays.

## What leaders do

Moodle Workplace, TalentLMS and Docebo offer a sandbox reset or a new trial portal from support; LearnWorlds and
Thinkific let a school delete itself. Weakness: none clears a multi-tenant platform's test academies while keeping the
platform owner's catalogue, prices and settings; it is a support ticket or a database restore.

## What we built

The existing clean start (`providers:clean-start`, CP-0) is extended rather than adding a second command:

- **Removed:** every academy with its people, learners, applications, signatures, classes, documents, invoices and
  uploaded files (as in CP-0); and HQ's test lists: academy **sign-ups**, **Book a Demo requests**, **Ask Julo
  questions** and **payment gateway events**.
- **Kept:** HQ staff, programmes, courses, simulators, templates, the **price list** (now kept by default; CP-0
  replaced it), settings, integration keys, AI usage and the **audit log**, which records the clean start with counts.
- `--fresh-packages` keeps CP-0's behaviour (one default package per live programme), only if asked.
- `--demo` seeds the Ubuntu sample academy again afterwards. It is refused on a production server before anything is
  deleted (the sample academy's accounts share one demo password).
- Without `--yes` it only lists what would go; `--providers=N` must match the number listed.

## How to run it (on the server, by Srini)

```
./deploy.sh backup
./deploy.sh artisan providers:clean-start
./deploy.sh artisan providers:clean-start --yes --providers=N
```

Then sign up a fresh academy at admin.<domain>/start for the demo (or add `--demo` on a demo server).

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Test academies and test traffic mixed with a real launch | One command clears them; HQ's work and prices stay | This sprint |
| A reset could lose HQ's prices | Price list kept unless `--fresh-packages` | This sprint |
| A mistaken run | Lists first, count check, backup first, audit entry | This sprint |
| Invoice numbers continue after the reset | Keep: numbers stay unique across the platform's life | Decided |
| A one-click "fresh demo" button in HQ | Not proposed: a destructive action stays on the server, with a backup | — |

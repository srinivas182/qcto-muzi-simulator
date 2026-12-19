# CP-0 report: clean start

Spec: `sprint-cp.md`. Asked for by Srini (19 Dec 2026): "delete existing TP account, existing plans and create new
default plans, so i will create one more TP and test end to end … no need to take back up".

## What we built
`providers:clean-start`, a command Srini runs on the server when he chooses (it never runs by itself).

**Listing (deletes nothing):**
```
./deploy.sh artisan providers:clean-start
```
It shows every training provider with its number of people, the packages that will be deleted, and the fresh packages
that will be made.

**Running it:**
```
./deploy.sh artisan providers:clean-start --yes --providers=N
```
N is the number of providers listed, as a check against a slip. It:
1. deletes every training provider with everything that belongs to it: people, learners, classes, projects, documents,
   invoices and their uploaded files (ID copies, statements, agreements);
2. deletes every package and its prices;
3. creates and publishes one fresh package per live programme: "<Programme>: simulators and courses, 12 months",
   12-month term, at least 10 seats, R2,500 / R2,100 / R1,800 per seat from 10 / 50 / 200 seats;
4. records the clean start in HQ's audit log.

**HQ keeps:** programmes, courses, simulators, quizzes, templates, HQ staff, billing settings and integrations.

Invoices, credit notes and published packages stay locked against deletion at all other times. Only this command's
own transaction sets `app.clean_start`, which lets the delete through (migration `2027_01_20_000001_allow_clean_start`).

## Tests
`ProvidersCleanStartTest`: listing deletes nothing; a wrong count stops it; then providers, people, invoices and files
go while HQ staff and programmes stay; old packages go; one fresh published package per live programme, with the bands.

## Gaps we fill and best recommendations
| Gap | What we do | When |
|---|---|---|
| Test data mixed with real providers | One clean start before the centre plans | This sprint |
| A slip deleting real providers | Lists first; needs the exact count | This sprint |
| Default plans for the new model | Fresh per-programme seat packages now; the centre plan and price list follow | CP-2 |

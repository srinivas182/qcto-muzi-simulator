# Sprint 7: Go live for the demo

Status: **proposed 29 Nov 2026, awaiting approval** · Owner: Mayura Consultancy Services

## Goal
Run SimuWork on a real server in South Africa, so Srini can show Muzi the **whole journey end to end**:
1. HQ sells a package.
2. A provider signs in.
3. Learners learn and practise in the simulators.
4. Assessors and moderators sign off results.

The server must be safe to keep running: HTTPS, backups, monitoring and one-command updates.

Decisions (Srini, 29 Nov 2026):
- **Deploy first**, before attendance (Sprint 8) and provider websites (Sprint 9).
- **A VPS with Docker.** MCS prepares the package and Srini runs it.

## Where we start
- All features from Sprints 1–6 are merged, and CI is green.
- **The deploy guide** (`docs/deploy.md`) describes a hand-built server, which is slow and easy to get wrong.
- **Docker** exists for local development only. The API image says "production uses Octane (FrankenPHP), added in the deployment sprint": this is that sprint.
- **Tests:** there is no test that walks the whole journey across HQ, provider, learner and assessor. Each part is tested on its own: API 304, web 145, mobile 49.
- **Demo data** exists (`DemoSeeder`), but there is no way to reset it after a demo.

## What market leaders do, and where they fall short
| Leader | What they do well | Weakness for us |
|---|---|---|
| **Docebo, TalentLMS** (hosted LMS) | Fully hosted, regular backups, public status page, trial sandboxes for buyers | Hosted mainly in the EU and US: SA providers must check POPIA cross-border rules, and pages are slower from SA |
| **Moodle Workplace** (common with SA providers, often self-hosted) | Can be hosted anywhere, including SA | Self-hosting is manual: updates, backups and cron are often done by hand, and they break |
| **Transfr, Interplay** (simulation vendors) | Polished guided demos for buyers | Demos run on the vendor's showroom setup, not on the buyer's own branded site with their own data |

**Our approach:**
- Hosting in South Africa.
- One command to install or update.
- Automatic HTTPS for every provider subdomain.
- Encrypted nightly backups with a **tested restore**.
- A demo that resets itself, so every showing starts clean.

## Gaps we fill and best recommendations
| Gap | Our answer | When |
|---|---|---|
| Self-hosting is manual and fragile | `./deploy.sh` installs or updates everything: images, migrations, caches, queue restart and health check, with **automatic rollback** if the health check fails | In this sprint |
| Data leaves South Africa | The guide recommends a VPS in South Africa (AWS Cape Town, Xneelo, Afrihost, or another SA host); backups go to SA storage too | In this sprint |
| Backups exist but are never restored | Nightly encrypted database and file backups, a `restore.sh`, and a CI job that restores a backup into a fresh database and checks it | In this sprint |
| HTTPS for every provider subdomain | Caddy issues certificates automatically per subdomain on demand (only for subdomains that belong to a real provider); custom domains work the same way | In this sprint |
| Demos drift and get messy | `php artisan demo:reset` restores the demo provider to a clean state, nightly on staging | In this sprint |
| No proof the whole journey works | An automated **end-to-end journey test** in a real browser, run in CI against the Docker stack | In this sprint |
| Nobody notices when the server is down | `/up` health check, a queue heartbeat, disk and backup alerts by email; optional uptime monitor | In this sprint |
| A public status page | A status page for providers, once there are paying providers | Proposed for later |
| Zero-downtime blue/green releases | Two app containers behind Caddy, swapped after the health check | Proposed for later (Sprint 10) |

## Sub-sprints
| # | What | Done when |
|---|---|---|
| **7.1** | **Production Docker.** Images: API on Octane (FrankenPHP), web served by Caddy, worker, scheduler, PostgreSQL 16, Redis 7. `compose.prod.yml` with health checks, volumes and limits. Caddy routes `/api` and serves the web app and the offline embeds. Automatic HTTPS: HQ, wildcard provider subdomains (on demand, checked against the database) and custom domains | `docker compose -f compose.prod.yml up` on a clean VPS serves HQ and the demo provider over HTTPS; images build in CI |
| **7.2** | **One-command install and update.** `deploy.sh` first run creates `.env` (asks for the domain and email, generates secrets), migrates, imports the 13 programmes and optionally seeds the demo. Updates pull new images, migrate, warm caches, restart workers and run a health check, **rolling back to the previous images if it fails**. GitHub Actions builds versioned images on every merge to `main` | A fresh Ubuntu VPS goes from nothing to running in one command; an update with a broken health check rolls itself back (tested) |
| **7.3** | **Backups and monitoring.** Nightly encrypted `pg_dump` and upload of files, kept 7 days locally and 30 days on SA object storage (any S3-compatible). `restore.sh`. A CI job restores a backup and runs checks. Email alerts for a failed backup, a stalled queue, low disk and a failed health check | A restore drill passes in CI; an alert email arrives when the worker is stopped |
| **7.4** | **End-to-end journey test and demo reset.** Playwright in a real browser against the Docker stack, through the whole journey:<ul><li>HQ signs in and opens a programme</li><li>the provider admin enrols a learner</li><li>the learner does a lesson, a 3D simulator and a call simulator in real-job mode</li><li>the assessor opens the run replay and signs off</li><li>the moderator samples it</li><li>the result shows</li><li>the Mayura footer is checked on every provider page</li></ul>`demo:reset` restores the demo provider | The journey test passes in CI on every PR to `main`; `demo:reset` brings the demo back in under a minute |
| **7.5** | **Demo readiness and report.** Update the demo script for the live server. Run batch 1 drafting on staging, once the key is saved. Speed check from SA: API p95 under 150 ms for standard reads, measured. Sprint 7 report | Srini can follow the demo script on the live server; the report has the measured speed and the gaps table |

## Budgets and non-negotiables
- No change to the web or mobile budgets.
- **API p95 under 150 ms** for standard reads, measured on the server from SA.
- **Locked footer** on every provider page, now also checked by the journey test in a real browser.
- **Tenant isolation:** PostgreSQL row-level security stays on in production. The app connects as a non-owner database role, so RLS can't be bypassed, and this is checked at deploy.
- **POPIA:**
  - data and backups stay in SA;
  - backups are encrypted;
  - `APP_KEY` and the backup key are kept outside the server too, with instructions;
  - every admin action stays in the audit log.

## What Srini needs to provide
1. **A VPS in South Africa.** Ubuntu 24.04, 4 vCPU, 8 GB RAM and 80 GB SSD are enough for the demo and a pilot. Options include AWS Lightsail or EC2 in Cape Town, Xneelo, Afrihost, or another SA host.
2. **A domain**, with DNS records pointing at the server:
   - one for HQ (for example `admin.simuwork.co.za`);
   - a wildcard for provider subdomains (`*.simuwork.co.za`).
3. **An email account for alerts and sign-in codes** (SMTP details).
4. **Optional: S3-compatible storage in SA** for off-server backups. Without it, backups stay on the server, which is less safe.
5. **The Anthropic key**, saved in HQ → Settings after deploying.

## Honest limits
- I can't reach your server from here. I prepare and test the package (CI runs the same Docker stack), and you run `deploy.sh` on the VPS. I'll guide you through the first run step by step.
- **Batch 1 content** is drafted on the server, needs the key, and still needs Muzi's SMEs before learners see it. For the demo, the AI drafts are shown as drafts in the review queue.

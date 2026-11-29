# Sprint 7 report: Go live for the demo

Status: **done, 29 Nov 2026** · PRs #61, #62, #64, #65, #66 and 7.5 · Owner: Mayura Consultancy Services

SimuWork is ready to run on a server in South Africa. One command installs it. Updates back up first and roll themselves back if anything fails. Backups are encrypted and the restore is proven. The server watches itself and emails alerts. The journey Muzi will see is checked in a real browser on every change.

## What was delivered

| # | What | Proven by |
|---|---|---|
| 7.1 | **Production Docker stack.** One image (FrankenPHP with Caddy) serves the API, the web app and the offline embeds, with a worker and a scheduler, plus PostgreSQL 16 and Redis 7. HTTPS is automatic: HQ, every provider subdomain (issued on demand, only for real providers) and custom domains. Security headers are set, and the internal domain check is blocked from outside | The CI "Production stack" job builds the image, installs it and checks over HTTPS on every change |
| 7.2 | **`./deploy.sh`**: install (asks 3 questions, generates every secret), update with an automatic backup and **automatic rollback**, rollback, status, logs, artisan and check. `ops:check` refuses an unsafe server: a superuser database role, row-level security not forced, debug on, no HTTPS | CI installs exactly as on a server, then deploys a broken release and proves it rolls back |
| 7.3 | **Backups and monitoring.** Encrypted nightly database and file backups, an optional off-site copy (S3-compatible, in SA), and `restore`. Every 5 minutes the server checks containers, disk, backup age, the queue (through a heartbeat job) and failed jobs, and emails alerts at most once an hour per problem | CI backs up, damages the database, restores and checks the data and its ownership; CI stops the worker and checks the alarm |
| 7.4 | **End-to-end journey test** in a real browser against the production stack:<ul><li>HQ opens the production board;</li><li>the provider admin and learner sign in;</li><li>the learner plays *A caller can't print* as a real job and passes;</li><li>the assessor finds the run in **To review** and replays it;</li><li>the locked footer is checked.</li></ul>`demo:reset` puts the demo academy back to fresh, and can reset nightly | CI runs the journey on every change, then resets the demo under the app's own restricted database role |
| 7.5 | **Demo readiness.** New deploy guide and demo script for `muzhi.co.za`. **A private demo password** on every demo server: none of the docs' passwords work on the internet, and `ops:check` enforces it. The speed was measured | `DemoPasswordTest`; CI checks that the install produced a private password and signs in with it |

## Problems the sprint found and fixed
- **The assessor's screen would have been empty in the demo.** No assessment tasks were seeded. The demo now has two practical tasks played as a real job: the call and the PC repair.
- **The published demo password would have opened HQ on the internet.** Once the AI key is saved, anyone who read the docs could have spent the AI credits. Demo servers now get a private password.
- **Big question banks were cut off by the AI answer limit** (#62). The answer size now scales with the number of questions, and a cut-off is reported clearly instead of saving half a bank.
- **`db:seed` used Laravel's stub user,** which row-level security rightly refused. It now loads the demo, and does nothing in production.

## Quality and speed

| Check | Result |
|---|---|
| API tests | 308 passed (Pint and PHPStan clean) |
| Web | 145 tests, lint, types and build pass; no change to the shell budget |
| Mobile | 49 tests, unchanged |
| Production stack in CI | HTTPS, health, provider host, blocked internal route, redirects and headers; worker and scheduler running; the browser journey; demo reset; rollback of a broken release; backup and restore round trip; monitoring alarm |
| **API p95, standard reads** (budget 150 ms) | Tenant 26 ms · learner home 51 ms · learner programme 48 ms · learner assessments 49 ms · admin learner list 44 ms |

**About the speed numbers:** they are measured on the build machine, with production caching (OPcache plus cached config and routes), one client and 200 requests each. After deploying, run `deploy/speed-check.py` from SA against the server (deploy guide, section 8) to confirm the numbers with the real network. Load testing at scale is in Sprint 12.

## Changes from the plan
- **Octane worker mode is deferred.** The stack runs FrankenPHP in classic mode. Worker mode keeps PHP in memory between requests, so first every place that holds the current provider must be checked to reset between requests: a leak there would cross tenants. The speed is already well within budget without it. Proposed for Sprint 12, with that audit.
- **The browser journey is shorter than specified.** It covers HQ, sign-in, the call simulator as a real job, and the assessor's replay. Not yet in it:
  - enrolling a learner;
  - a lesson;
  - the 3D bench;
  - the assessor's sign-off;
  - moderation.

  Those parts are covered by API tests. The 3D bench joins the journey in W1, and the rest in Sprint 9.
- **Images are built on the server,** not pushed to a registry from CI. That's simpler for one VPS, and CI still builds and tests the same Dockerfile. A registry is worth it when there are several servers.
- **Batch 1 drafting on staging** waits for the server and the saved AI key.
- **`restore.sh`** became `./deploy.sh restore`: one tool instead of two.

## Gaps we fill and best recommendations

### Gaps against the leaders (Docebo, TalentLMS, Moodle Workplace, Transfr, Interplay), filled in this sprint
| Gap | What we did |
|---|---|
| Hosted LMSs keep data in the EU or US (Docebo, TalentLMS) | A VPS in South Africa, with backups encrypted and kept in SA |
| Self-hosted Moodle is updated by hand and breaks | One command updates, with a backup first and automatic rollback |
| Backups are made but never restored | A restore round trip runs in CI on every change |
| Vendors demo on a showroom setup (Transfr, Interplay) | Muzi sees the demo on a branded academy on the real platform, reset to fresh before each showing |
| Nobody notices a stalled server | A queue heartbeat, disk, backup and container checks, with email alerts |
| Demo credentials leak into production use | A private demo password per server, enforced by `ops:check` |

### Recommendations for interactivity and ease of use
| Recommendation | Why | When |
|---|---|---|
| Add the 3D bench and a phone-sized screen to the browser journey | Proves the flagship 3D and the budget-phone experience on every change | W1 and W6 |
| Run the browser journey on the VPS after every update | Catches a broken server before Muzi or a learner does | Proposed for Sprint 12 |
| A "Reset demo" button in HQ for demo servers | Srini can reset before a meeting without a server shell | Proposed for W6 |
| A public status page | Providers see uptime without asking | Proposed for later (paying providers) |
| Zero-downtime releases (two app containers, switched after the health check) | No 20-second gap during an update | Proposed for Sprint 10 |
| Octane worker mode, after the tenant-reset audit | Faster responses under load | Proposed for Sprint 12 |

## Open items for Srini
1. **Deploy:** set the two DNS records, then run `./deploy.sh install` on the VPS (guide, sections 1 and 2). I'll guide you through the first run.
2. **Copy `APP_KEY` and `BACKUP_PASSPHRASE`** to a password manager, off the server.
3. **Save the Anthropic key** in HQ → Settings → AI provider, then press **Test the key**.
4. **SMTP details**, so alerts reach your inbox. Enter them on the server only, never in chat.
5. **Optional:** S3-compatible storage in SA for off-site backups.
6. **Still open from earlier:**
   - Azure Speech and ReadSpeaker trials (W2);
   - a 3D artist for hero models (W1);
   - PRD v1.2, the mock-ups and the 72-sprint plan, for a full reconciliation;
   - Muzi's SMEs per programme.

## Proposed next: W1, detailed 3D (Cellphone Repair flagship)
As agreed, the order is: W1, W2 sound and voice, W3 learner delight, Sprint 8 attendance and the staff app, Sprint 9 reports, and so on. The W1 spec comes first for approval.

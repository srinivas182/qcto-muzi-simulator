# Deploying SimuWork

One server, Docker, and one command: `./deploy.sh`. The same steps run in CI on every change ("Production stack" workflow), so what you install here is what was tested.

The examples use the demo domain **`muzhi.co.za`**. Use your own domain later; nothing else changes.

| Name | What it is |
|---|---|
| `admin.muzhi.co.za` | HQ (Mayura): programmes, content, providers, packages, billing |
| `<provider>.muzhi.co.za` | Each training provider, for example `ubuntu.muzhi.co.za` for the demo academy |

## 1. What you need

- **A VPS** with Ubuntu 22.04 or newer: 2 vCPU and 4 GB RAM for the demo and a pilot; 4 vCPU and 8 GB for a few hundred active learners. Use 40 GB of disk or more, and a data centre in South Africa (POPIA).
- **Docker Engine with the Compose plugin**, plus `git`, `openssl` and `cron` (`sudo apt install git openssl cron`). Install Docker from https://docs.docker.com/engine/install/ubuntu/.
- **Ports 80 and 443 open** to the internet. HTTPS certificates are issued automatically.
- **DNS at your domain host.** Point two A records at the server's IP address, before you install:

  | Type | Name | Value |
  |---|---|---|
  | A | `admin.muzhi.co.za` | server IP |
  | A | `*.muzhi.co.za` | server IP |

  Check with `dig +short admin.muzhi.co.za` and `dig +short ubuntu.muzhi.co.za`. Both must show the server IP.

## 2. Install (about 10 minutes)

```bash
git clone https://github.com/srinivas182/qcto-muzi-simulator.git simuwork
cd simuwork
./deploy.sh install
```

The repository is private, so give the server read access first: a GitHub deploy key (read-only) is the safest option.

It asks three things:
1. **The domain:** `muzhi.co.za`.
2. **An email address** for HTTPS certificates and alerts.
3. **Whether this is a demo server.** Answer **y** to show Muzi.

Then `deploy.sh` does the rest:
- writes `.env.production` with new random secrets;
- builds the image and starts the app, worker, scheduler, PostgreSQL and Redis;
- runs the migrations and loads the 13 programmes;
- on a demo server, adds the demo academy;
- runs the safety checks;
- schedules the nightly backup and the 5-minute monitoring.

At the end it prints the addresses, and on a demo server, **the private demo password**.

> **Do these two things straight away**
> 1. Copy `APP_KEY` and `BACKUP_PASSPHRASE` from `.env.production` to a password manager, **off the server**. Without them, encrypted learner details, the saved AI key and the backups can't be read.
> 2. Sign in at `https://admin.muzhi.co.za`, then go to **Settings → AI provider**, save the Anthropic key and press **Test the key**. The key is stored encrypted, and no screen can show it again.

The first visit to each address takes a few seconds while its certificate is issued.

## 3. The demo academy

A demo server has one provider, **Ubuntu Skills Academy**, with a person for each role. Every demo account uses the **demo password printed at install**. It is also `DEMO_PASSWORD` in `.env.production`. Share it privately: the HQ demo account can spend your AI credits.

| Where | Sign in as | To show |
|---|---|---|
| `admin.muzhi.co.za` | `srini@hq.demo` | HQ: programmes, production board, review queue, Settings |
| `admin.muzhi.co.za` | `content@hq.demo` | Content manager: studios, AI drafting |
| `ubuntu.muzhi.co.za` | `admin@ubuntu.demo` | Provider admin: learners, seats, Academy settings, AI roleplay switch |
| `ubuntu.muzhi.co.za` | `facilitator@`, `assessor@`, `moderator@ubuntu.demo` | Facilitation, assessment and moderation |
| `ubuntu.muzhi.co.za` | `learner@ubuntu.demo` | The learner: lessons and simulators (bench, call, counter) |

The demo also has two practical tasks played as a real job: "Take a service-desk call" and "Fix a PC that won’t boot". A learner's real-job run then shows up in the assessor's **To review** list.

**Start each demo clean.** This puts the demo academy back to fresh and never touches HQ or other providers:

```bash
./deploy.sh artisan demo:reset --force
```

To reset automatically every night at 03:40 (Johannesburg time), set `DEMO_NIGHTLY_RESET=true` in `.env.production` and run `./deploy.sh update`.

**Your own HQ account.** Make a personal one instead of using the demo account; it prints a one-time password:

```bash
./deploy.sh artisan platform:staff-create "Srini" srini@mayuraconsultancy.com --role=super_admin
```

A **production** server (answer **n** at install) has no demo data and refuses `demo:reset`. Create the first HQ account the same way.

**A fresh start, HQ kept** (OPS-5). To remove every academy and HQ's test lists (sign-ups, demo requests, website questions) while keeping HQ's programmes, simulators, price list, settings and staff: `./deploy.sh backup`, then `./deploy.sh artisan providers:clean-start` (it lists), then `./deploy.sh artisan providers:clean-start --yes --providers=N`. Add `--demo` on a demo server to seed the sample academy again.

## 4. Everyday commands

| Command | What it does |
|---|---|
| `./deploy.sh update` | Gets the latest code, builds, backs up the database, migrates, restarts and checks. **If anything fails, it rolls back by itself.** It then loads any new content waves (`content:wave1`, all or nothing, idempotent); no command to run by hand. |
| `./deploy.sh rollback` | Goes back to the previous release. |
| `./deploy.sh status` | Shows the containers and the current release. |
| `./deploy.sh logs [app\|worker\|scheduler]` | Follows the logs. Sign-in codes appear here while `MESSAGING_DRIVER=log`. |
| `./deploy.sh check` | Runs the safety checks: database role, row-level security, HTTPS, debug off, demo password. |
| `./deploy.sh backup` | Makes an encrypted backup now. It also runs nightly at 01:30. |
| `./deploy.sh artisan <command>` | Any Laravel command, for example `content:draft --batch=1 --dry-run`. |

### Automatic deploys (Sprint D1)

After this one-time setup, every merge to `main` deploys by itself. The GitHub workflow `deploy` signs in with a key
that can only run `./deploy.sh update`, so it gets the same backup, health checks and automatic rollback as running it
by hand. Changes to `docs/`, `mobile/` or `e2e/` alone don't deploy. To deploy on demand, open GitHub → **Actions** →
**deploy** → **Run workflow**. A failed deploy shows red in Actions, and GitHub emails you.

**On the server** (`ssh julo`), once:

```bash
# 1. A key just for GitHub; it can only run the update.
ssh-keygen -t ed25519 -N "" -C github-deploy -f ~/.ssh/github_deploy
echo "command=\"cd $HOME/simuwork && flock -w 1800 /tmp/simuwork-deploy.lock ./deploy.sh update\",no-port-forwarding,no-X11-forwarding,no-agent-forwarding,no-pty $(cat ~/.ssh/github_deploy.pub)" >> ~/.ssh/authorized_keys

# 2. Show the two values GitHub needs (copy each one).
cat ~/.ssh/github_deploy                 # → secret DEPLOY_SSH_KEY (all lines, BEGIN to END)
ssh-keyscan -t ed25519 206.189.115.210   # → secret DEPLOY_KNOWN_HOSTS (the line starting with the address)

# 3. Delete the private key from the server: only GitHub keeps it.
rm ~/.ssh/github_deploy
```

**On GitHub:** go to the repository → **Settings** → **Secrets and variables** → **Actions** → **New repository secret**, and add:

| Secret | Value |
|---|---|
| `DEPLOY_HOST` | `206.189.115.210` |
| `DEPLOY_USER` | `root` |
| `DEPLOY_SSH_KEY` | the private key from step 2 |
| `DEPLOY_KNOWN_HOSTS` | the `ssh-keyscan` line from step 2 |

Test it: **Actions** → **deploy** → **Run workflow**. The run's summary shows the last lines of the update.

To switch it off, delete the `github-deploy` line from `~/.ssh/authorized_keys` on the server (or delete the secret
on GitHub). `flock` makes a GitHub deploy wait while you run `./deploy.sh update` by hand, and the reverse, so two
updates never run at once.

## 5. Settings to add when you are ready (`.env.production`, then `./deploy.sh update`)

- **Email (SMTP).** Until it's set (`MAIL_MAILER=smtp` and `MAIL_HOST`, `MAIL_USERNAME`, `MAIL_PASSWORD`), emails go to the server log. **This includes monitoring alerts**, so set it before real learners arrive.
- **WhatsApp and SMS sign-in codes.** Set `MESSAGING_DRIVER` and the WhatsApp or Clickatell keys once Meta approves the templates. Until then codes go to the log, and staff sign in with email and password.
- **Voices (Azure Speech and ReadSpeaker).** These go in HQ → Settings → **Voices**, not in `.env.production`:
  - the Azure Speech key and region (South Africa North if possible);
  - the ReadSpeaker key.

  Press **Test** for each language, then **Make voices for published simulators**. From then on, new content gets its voices when it is published. Without keys, the app reads with the phone's own voice.
- **Off-site backups.** Set `BACKUP_S3_BUCKET`, `BACKUP_S3_ENDPOINT`, `BACKUP_S3_KEY` and `BACKUP_S3_SECRET`. Any S3-compatible storage works; keep it in South Africa.

Never paste these values into chat or email, and never commit `.env.production`.

## 6. Backups and restore

- **Backups:** nightly at 01:30, before every update, and on demand. They are encrypted with `BACKUP_PASSPHRASE` and kept in `backups/`.
- **Restore:** this asks to confirm, then replaces the database:

```bash
ls -t backups/*.sql.gz.enc | head          # pick one; after a failed update, the newest *-before-<release>
./deploy.sh restore backups/<file>.sql.gz.enc
```

To restore on a new server, install it first, put the old `APP_KEY` and `BACKUP_PASSPHRASE` into `.env.production`, run `./deploy.sh update`, then restore.

## 7. Monitoring

Every 5 minutes, `./deploy.sh monitor` checks:
- the containers;
- the disk;
- the age of the last backup;
- the queue, which a heartbeat job proves is moving;
- failed jobs.

Problems are emailed to `ALERT_EMAIL`, at most once an hour per problem. Without SMTP, alerts only reach `backups/monitor.log`.

### Disk space (OPS-1, 25 Dec 2026)

`./deploy.sh cleanup` frees disk space and also runs after every update and every nightly backup. It keeps the running
release and the one before it (for rollback), the build cache of the last 3 days, the last 5 pre-deploy dumps and the
nightly backups (7 days). It removes older release images, older build cache and very long `monitor.log` /
`backup.log` files. It never touches the database, uploads, volumes or running containers. Container logs are capped at
3 × 20 MB per service (applied when a service is next recreated, for example on the next update).

If the 85% disk alert still comes: `docker system df` and `sudo du -xh / --max-depth=2 | sort -h | tail -20` show
what is using the space. On a shared server (for example with CloudPanel sites) the other sites count too.

## 8. Check after deploying

1. `https://admin.muzhi.co.za/up` returns 200, and `./deploy.sh check` says **All checks passed**.
2. Every provider page shows the footer **"Developed and Maintained by Mayura Consultancy Services"**, linking to mayuraconsultancy.com.
3. HQ → Settings → AI provider → **Test the key** succeeds.
4. As the demo learner, play *A caller can't print* as a **Real job**. As the demo assessor, find it in **To review**. CI runs this same journey in a browser on every change.
5. **Speed, from South Africa.** Run this from your laptop or the server; it only reads. Every line should say `ok` (p95 under 150 ms):

   ```bash
   python3 deploy/speed-check.py --host ubuntu.muzhi.co.za --password '<the demo password>'
   ```

## 9. Draft the batch 1 content (option A)

```bash
./deploy.sh artisan content:draft --batch=1 --dry-run   # lists the gaps and the number of AI calls; no key needed
./deploy.sh artisan content:draft --batch=1 --queue     # one job per duty area; watch HQ → programme → Production
```

Everything made is an **AI draft**. It waits in HQ → Review queue for Muzi's SMEs, and nothing is published until they sign it off. Batch 2 works the same way with `--batch=2`.

## Curriculum imports (C6c)

Importing a curriculum in HQ → Build a programme and publishing it needs **no server command**:
- the new version's outcomes are numbered by module (`TS-M1.1`), so no code means two things;
- every simulator, lesson and assessment task comes across, keeping its earlier outcome codes;
- in HQ → Programme → Coverage → *Earlier outcomes → this curriculum*, press **Propose links with AI**, then an expert
  confirms each link; confirmed links reach the content and the coverage map;
- new content waves load on the next deploy and link through the confirmed crosswalk.

`./deploy.sh artisan programmes:carry-across <programme> [--from=<version>]` is only a repair for the 13 Dec 2026 state
(a curriculum published before C6c). `--from` puts that version's originals back in place of untouched, unused copies
and brings across anything missing.

## Story runs on the live test server (30 Dec 2026)

Every story (Story 2, 3, …) is played in a real browser on the live test server before its PDF goes to the tester.
After each successful deploy, the GitHub workflow **Story run (live)** plays the stories against the demo academy
(`https://ubuntu.julocodesimulators.com`) and pushes the screenshots to the branch `story-shots`.

One-time setup (test server only, never a live server with real learners). The server runs with `APP_ENV=production`;
the demo reset is allowed there only with `STORY_RUNS=true` and a private `DEMO_PASSWORD`, and it only ever replaces the
demo academy (slug `ubuntu`). Every other academy (for example test-academy-2) is never touched (`App\Platform\DemoGuard`).

1. On the server, in `~/simuwork`:
   - `grep -c '^DEMO_PASSWORD=' .env.production` — if it prints `0`, run
     `echo "DEMO_PASSWORD=demo-$(openssl rand -hex 6)" >> .env.production`
   - `echo 'STORY_RUNS=true' >> .env.production`
   - `./deploy.sh update` (or wait for the next deploy): the demo academy is reset to a fresh copy at the end of every update.
2. In GitHub → the repository → Settings → Secrets and variables → Actions:
   - **Secret** `STORY_DEMO_PASSWORD`: the value of `DEMO_PASSWORD` from `.env.production` (copy it yourself; it is never printed).
   - **Variable** `STORY_MENTOR_EMAIL`: a real mailbox for the mentor emails the run sends (2–3 per run, through Brevo).

The reset touches only the demo academy (its registers, records and demo invoices); other academies are never changed.
Without the secret and the variable the workflow does nothing.

# Deploying SimuWork (staging or production)

This checklist covers everything Sprints 1–6 need. Run it in order on a fresh server, and repeat steps 3–6 on every update.

## 1. Server

| Need | Version | Why |
|---|---|---|
| PHP | 8.3, with `pgsql`, `redis`, `intl`, `gd`, `zip`, `bcmath` | API |
| PostgreSQL | 16 | Data; row-level security keeps providers apart |
| Redis | 7 | Cache, sessions, queues |
| Node | 22 (build only) | Builds the web app and the offline 3D, desk and lesson views |
| A queue worker | Always running | Batch AI drafting, WhatsApp and email, PDFs |
| Cron | Every minute | Daily billing run (02:15) and learner reminders (09:12 SAST) |

**DNS**: a wildcard record `*.<PLATFORM_DOMAIN>` pointing at the server, so that:
- **HQ** is at `admin.<PLATFORM_DOMAIN>`;
- each training provider gets its own subdomain, for example `ubuntu.<PLATFORM_DOMAIN>`.

TLS must cover the wildcard.

## 2. Environment (`api/.env`)

Copy `api/.env.example` and set at least:

- `APP_ENV=production`, `APP_DEBUG=false` and `APP_URL`.
- `APP_KEY`. Run `php artisan key:generate` once.
  > **Keep `APP_KEY` safe and never change it.** It encrypts learner ID numbers, personal details and the AI key saved in HQ Settings. If you change it, they can no longer be read.
- `PLATFORM_DOMAIN`, for example `simuwork.co.za`.
- `DB_*`, `REDIS_*`, `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis` and `SESSION_DRIVER=redis`.
- `MAIL_*`, for sign-in codes and receipts.
- `OTP_CHANNELS` and `MESSAGING_DRIVER`, plus the WhatsApp or Clickatell keys once Meta approves the templates. Until then, use `MESSAGING_DRIVER=log`.
- **The AI key does not need to be here.** Save it in HQ → Settings → AI provider instead. `ANTHROPIC_API_KEY` still works as a fallback.

## 3. Install and migrate

```bash
cd api
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan event:cache
```

## 4. First time only: programmes and demo data

```bash
php artisan programmes:import --publish     # the 13 Services SETA programmes, with outcomes
php artisan db:seed --class=DemoSeeder      # the demo provider, staff of each role and sample content
```

The demo seeder makes one provider, Ubuntu Skills Academy, and a person for each role. Every demo account's password is `demo-password-2026`.

| Where | Sign in as | To show |
|---|---|---|
| `admin.<domain>` (HQ) | `srini@hq.demo` | Everything at HQ: programmes, production board, review queue, Settings |
| `admin.<domain>` | `content@hq.demo` | Content manager: studios, AI drafting |
| `ubuntu.<domain>` | `admin@ubuntu.demo` | Provider admin: learners, seats, Academy settings, AI roleplay switch |
| `ubuntu.<domain>` | `facilitator@ubuntu.demo`, `assessor@ubuntu.demo`, `moderator@ubuntu.demo` | Facilitation, assessment and moderation |
| `ubuntu.<domain>` | `learner@ubuntu.demo` | The learner: lessons and simulators (bench, desk, call) |

Don't run the demo seeder on a production database that has real providers.

The demo also has two practical tasks played as a real job ("Take a service-desk call" and "Fix a PC that won’t boot"), so a learner's real-job run shows up in the assessor's **To review** list.

To start a demo clean, put the demo provider back to fresh. This works on a staging server only and never touches HQ or other providers:

```bash
./deploy.sh artisan demo:reset --force    # on a server installed with deploy.sh
php artisan demo:reset                     # anywhere else
```

Set `DEMO_NIGHTLY_RESET=true` in `.env.production` to do this every night at 03:40 (Johannesburg time).

## 5. Build the web app

```bash
cd web
npm ci
npm run build      # the app, plus dist/embed/sim-3d.html and sim-desk.html for the phone app's offline packs
```

Serve `web/dist` for every host, falling back to `index.html`, and send `/api/*` to Laravel (`api/public`). The two embed files must be at `https://<host>/embed/…`, because phones download them into offline packs.

## 6. Keep things running

**Queue worker** (Supervisor example):

```ini
[program:simuwork-worker]
command=php /var/www/simuwork/api/artisan queue:work redis --sleep=3 --tries=1 --timeout=900
autostart=true
autorestart=true
stopwaitsecs=900
numprocs=2
```

`--timeout=900` matters: one duty area of batch AI drafting makes several AI calls. After every deploy, run `php artisan queue:restart`.

**Cron**:

```cron
* * * * * cd /var/www/simuwork/api && php artisan schedule:run >> /dev/null 2>&1
```

## 7. Check after deploying

1. `https://admin.<domain>/up` returns 200.
2. Open any provider page and check the footer reads **"Developed and Maintained by Mayura Consultancy Services"** and links to mayuraconsultancy.com.
3. HQ → Settings → AI provider: save the Anthropic key, then press **Test the key**.
4. Sign in as the demo learner and run *A caller can't print* (TS-S02). The call, the drawn face and the moments in the debrief should all work.
5. Optional AI checks:
   - On the provider, turn on Academy → **AI customer roleplay**, then type a reply in TS-S02.
   - On HQ, open a programme → **Production** and press "Draft the gaps with AI" for one duty area. It should appear in **Review queue** within a few minutes.

## 8. Draft the batch 1 content (option A)

```bash
php artisan content:draft --batch=1 --dry-run   # lists the gaps: 232 AI calls today; no key needed
php artisan content:draft --batch=1 --queue     # one job per duty area; watch HQ → programme → Production
```

Everything made is an **AI draft**. It waits in HQ → Review queue for Muzi's SMEs and nothing is published until they sign it off. Batch 2 works the same way: `--batch=2`, 261 calls.

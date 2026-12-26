# SEC-2 to SEC-7: from 7/10 to 9/10 before go-live

Approved by Srini on 26 Dec 2026 ("yes, continue from sec-2 and complete one after other and wind up all till sec-7").
Follows SEC-1 (sign-in protection). Goal: defence in depth. No system is 100% safe; each layer stops a class of
attack outright, makes the rest slow and noisy, catches misuse fast, and limits the damage.

## What market leaders do, and their weaknesses

| Leader | What they do | Weakness for our providers |
| --- | --- | --- |
| Moodle Workplace, Totara | Plugins for MFA, lockout, CSP via admin; security bulletins | Most protections are optional and off; each provider must harden its own server |
| Canvas, D2L Brightspace (hosted) | WAF, per-account lockout, SOC 2, pen tests, session timeouts | Not built for SA (POPIA, local hosting); providers can't see attacks on their own academy |
| Docebo, TalentLMS | SSO, MFA, IP allow-lists, audit logs | Alerts go to the vendor only; uploads rarely virus-scanned on lower plans |

## Gaps we fill and best recommendations

| Gap | What we do | Sprint |
| --- | --- | --- |
| Known-vulnerable packages slip in | Dependabot weekly; composer and npm audit in CI block the merge | SEC-2 |
| Guesses spread over many IPs | A limit per account (10 in 15 min), 15-minute password pause, email to the owner, no hint which emails exist | SEC-2 |
| Stray files in git (Redis dumps) | Removed and blocked in .gitignore | SEC-2 |
| Injected scripts if a bug slips | Content security policy and stricter headers on the web app | SEC-3 |
| Sessions that never end | Idle expiry (shorter for HQ and academy admins) | SEC-3 |
| A stolen session doing damage | Re-confirm before risky actions (bank details, exports, roles, keys) | SEC-3 |
| Attacks nobody sees | Detect floods, scans, unusual countries; temporary blocks; email alert; HQ security page | SEC-4 |
| Malware in uploads | Virus scan every upload, real-content check, quarantine | SEC-5 |
| Exposed server | Firewall to Cloudflare only, SSH to named IPs, automatic security updates, fail2ban; Cloudflare checklist | SEC-6 |
| Untested assumptions | OWASP Top 10 and API Top 10 review with tests, restore drill, incident plan | SEC-7 |
| Outside view | Independent pen test before go-live (Srini books it) | Proposed for later |

## SEC-2 report (26 Dec 2026)

- `league/commonmark` 2.11.5 and `nesbot/carbon` 3.17.0: `composer audit` is clean.
- Mobile: `npm audit fix` cleared the critical `cross-spawn` item. One high item remains with no fix yet
  (`react-native-svg` → `css-select` → `domutils`, slow parsing of hostile SVG); the app only draws our own SVGs, so the
  risk is accepted and noted. CI blocks on critical for the app, on high for the web and on any for the API.
- `.github/dependabot.yml`: composer, npm, GitHub Actions and Docker updates.
- `App\Identity\AccountLock` in password sign-in: 10 wrong passwords in 15 minutes (any IP) pause password sign-in for
  that account for 15 minutes; the owner gets one email (`SignInAttemptsLocked`); audit `auth.account_locked`. Phone
  codes and passkeys still work, so the owner is never shut out. Unknown emails are counted the same way.
- `dump.rdb` and `api/dump.rdb` removed from git; `.gitignore` blocks `*.rdb`, `*.pem`, `*.key`.
- Owner tasks: make the GitHub repo private (the dumps stay in old history until then); set `SECURITY_ALERT_EMAIL`.

## SEC-3 report (26 Dec 2026)

- **Content security policy** for the web app (`web/csp.json`, sent by `deploy/Caddyfile`, also by `vite preview`;
  a test keeps them equal): scripts only from this site, no inline scripts, no eval, no plugins, no framing by other
  sites, forms only to this site and the payment gateways. The dark-mode starter moved to `/theme.js`. The learner's
  JavaScript now runs in its own worker file (`codeWorker`), the only script (with the Python worker) allowed to
  evaluate code. Checked in Chrome: sign-in, phone check (3D) and academy set-up load with no violations; an
  injected inline script is blocked; the code worker still runs learners' code. Also `Permissions-Policy` and
  `Cross-Origin-Opener-Policy`.
- **Idle sign-ins end by themselves** (`IdleSessions`, via Sanctum's token check): HQ staff and academy managers after
  2 hours unused, other staff after 12 hours, learners after 14 days. The token is deleted. Settable with
  `IDLE_PRIVILEGED_MINUTES`, `IDLE_STAFF_MINUTES`, `IDLE_LEARNER_DAYS`.
- **"Confirm it's you"** (`confirmed` middleware, 428 `confirm_needed`) when the last confirmation is over 15 minutes
  old, for: roles and people's roles, two-step resets, adding or changing academy staff and HQ team, HQ settings with
  keys (AI, email, avatar, two-step, test codes, address, pictures, voices), payment gateways and billing (bank)
  settings, changing the sign-in email, adding or removing a passkey, turning off the authenticator. Confirm with the
  password, the authenticator code or a code to the phone; 5 wrong tries wait 5 minutes; audited (`auth.confirmed`,
  `auth.confirm_failed`). Signing in counts as a confirmation. The web app shows the dialog and sends the change again
  by itself; its code loads only when needed (first load 169.6 KB).
- Not in this sprint: CSV exports are downloads (links), so they stay audited and rate-limited; re-confirming before
  bulk exports is proposed for SEC-7.

## SEC-4 report (26 Dec 2026)

- **The visitor's real address.** Found while planning: the edge server and Laravel trusted only private networks, so
  behind Cloudflare's proxy every visitor would have looked like a Cloudflare address. Rate limits, blocks and the IP
  stamps on evidence and sign-offs would have been wrong. Now `App\Security\TrustedProxies` (Laravel) and the
  `Caddyfile` trust Cloudflare's published ranges (cloudflare.com/ips-v4 and /ips-v6, 26 Dec 2026) and private
  networks only. A test keeps the two lists equal. A forwarded address from anyone else is ignored, so nobody can get
  someone else blocked or hide behind a made-up address. Add more with `TRUSTED_PROXIES_EXTRA`.
- **Attack watch** (`App\Security\Threats`, table `security_events`, blocks in `ip_blocks` and the cache):
  - well-known attack paths (`/.env`, `/.git/`, `/wp-login.php`, `/phpmyadmin`, `/vendor/phpunit/` …) are sent by the
    edge server to `/api/v1/trap`: the address is blocked for a day at once;
  - 50 wrong sign-ins (password, phone code, two-step code, "confirm it's you") from one address in 10 minutes: blocked
    for an hour. The line is high because a whole class shares one school address; each account also has its own lock
    (SEC-2);
  - 120 "not found" answers from one address in 5 minutes (a scan): blocked for an hour. Signed-out answers (401, 403)
    are not counted, so expired sign-ins on a school's shared address never block it;
  - a sign-in from a country this person has not used in 90 days is noted; two countries within two hours is
    "impossible travel" and raises an alert. The country comes from Cloudflare only.
  - Blocks end by themselves. `SECURITY_ALLOW_IPS` lists addresses that are never blocked (the office, monitoring).
    Limits can be changed with `SECURITY_LOGIN_FAILED_MAX` and `SECURITY_REFUSED_MAX`.
- **Alerts** (`SecurityAlert` email to `SECURITY_ALERT_EMAIL`, at most one per kind and address an hour): an address
  blocked, an account paused after many wrong passwords, impossible travel.
- **HQ → Security** (`/hq/security`, HQ admins): counts for 24 hours and 7 days, blocked addresses with "Lift block"
  (asks "Confirm it's you"; audited `security.block_lifted`), the most refused addresses today and the last 100
  events. Account emails are masked (s***@domain): enough to recognise a person, not a list of learners' addresses.
- Dependabot: minor and patch updates now come as one grouped pull request per ecosystem; major versions are upgraded
  by hand with their own testing. The 11 pull requests it opened on its first run are handled after SEC-7.

### Gaps we fill and best recommendations (SEC-4)

| Gap against the leaders | What we do | When |
| --- | --- | --- |
| Providers can't see attacks on their own academy | HQ sees all; an academy view of its own sign-in events | HQ now; academy view proposed for later |
| A shared school address blocked by one bad actor | High per-address line, per-account lock, allow list, Lift block | This sprint |
| Floods before they reach the server | Cloudflare rate-limit and bot rules on sign-in paths | SEC-6 checklist |
| Alerts only by email | WhatsApp or SMS alert for impossible travel on HQ accounts | Proposed for later |

## SEC-5 report (26 Dec 2026)

- **Every upload is checked before any controller sees it** (`ScanUploads`, global, with `App\Security\UploadScanner`).
  There are more than 30 upload points (evidence, practical photos, logbooks, ID copies, payment proofs, letterheads,
  SETA documents, curricula, presenter videos …), so no single point can forget the check:
  1. never accepted, whatever the contents: programs and scripts (.exe, .php, .html, .js, .sh, .apk …) and macro
     Office files (.docm, .xlsm);
  2. contents that are a program (Windows, Linux or Mac executables, scripts) or PHP code hidden in a picture or PDF;
  3. the contents must match the name. Pictures may be any picture and recordings any recording (phones call a HEIC
     "photo.jpg"; Safari records MP4 where Chrome records WebM), but a .pdf must be a PDF and a .docx an Office file;
  4. Office files with macros, PDFs that launch programs or carry embedded files, and SVG pictures with scripts;
  5. a virus scan with ClamAV when the server runs it. If the scanner is set up but not answering, uploads are refused
     with "try again in a minute" (fail closed) and HQ is emailed. Files over 100 MB: recordings and 3D models pass after
     the checks above; other files that big are refused, since they cannot be scanned.
- A refused file gets a plain reason under its own field and is recorded for HQ → Security (extension, size and
  fingerprint only: **the file and its name are never kept**). Ten refused uploads from one address in 10 minutes, or
  three viruses in an hour, block the address. Viruses and a silent scanner raise an email alert.
- **ClamAV on the server** (`compose.prod.yml`, profile `antivirus`, about 1.5 GB memory, signatures update by
  themselves, no published ports). HQ → Security shows whether the virus scan is on.
- **Files already stored** are scanned again weekly with the latest signatures (`uploads:rescan`, Sunday 03:30). It
  only reports and alerts. `./deploy.sh artisan uploads:rescan --quarantine` moves harmful files to
  `storage/app/quarantine` (not served); nothing is deleted.
- Tests: real pictures, PDFs, Office files and recordings pass; disguised programs, web shells in JPEGs, macro Office
  files, launching PDFs and scripted SVGs are refused; a stand-in scanner speaking ClamAV's protocol finds the EICAR
  test file; a silent scanner refuses uploads; any upload point answers with the reason, and HQ sees the event.
- Owner task: turn on the virus scan when the droplet has the memory (`COMPOSE_PROFILES=antivirus` and
  `CLAMAV_HOST=clamav` in `.env.production`, then `./deploy.sh update`).

### Gaps we fill and best recommendations (SEC-5)

| Gap against the leaders | What we do | When |
| --- | --- | --- |
| Lower plans of Docebo and TalentLMS don't scan uploads | Every upload checked and scanned, every plan | This sprint |
| Moodle checks the extension only | Contents must match the name; programs and macros refused | This sprint |
| Refusals are a dead end | A plain reason and what to do ("save it as .docx without macros") | This sprint |
| Old files never re-checked | Weekly rescan with the latest signatures | This sprint |
| Uploaded PDFs can still carry tracking links | Rebuild PDFs and strip picture metadata (GPS) on upload | Proposed for later |

## SEC-6 report (27 Dec 2026)

- **`./deploy.sh harden`** (run by the owner on the server). `--check` only reports; without it, it shows the plan and
  asks before changing anything. It never deletes data and always keeps SSH open for the address it is run from.
  - firewall (ufw): only 80, 443 and SSH come in; SSH rate-limited, or limited to `SSH_ALLOW_IPS` (which also closes
    the CloudPanel admin to everyone else);
  - checks that containers publish only 80 and 443 (Docker's ports go around ufw);
  - SSH by key only, root by key only, 4 tries per connection. This happens only when a key is already in place, and
    the settings are checked with `sshd -t` before they are applied;
  - fail2ban on SSH; automatic security updates; `.env.production` readable by root only;
  - reports what only the owner can do: `SECURITY_ALERT_EMAIL`, the virus scan, `SSH_ALLOW_IPS`.
- **Checklist** `docs/security/cloudflare-and-server.md`: Cloudflare (proxied DNS, Full (strict), TLS 1.2, Free
  Managed Ruleset, one sign-in rate limit set high enough for a school's shared address, Bot Fight Mode, DNSSEC),
  DigitalOcean Cloud Firewall, two-step sign-in on every provider account, and **SPF, DKIM and DMARC** so phishing
  emails in our name are rejected by mail providers.
- Not done on purpose: limiting 80 and 443 to Cloudflare. Academies' own domains and Let's Encrypt reach the server
  directly, so it would take their sites and certificates down.
- Tests: `harden` asks first, keeps the current SSH session, checks SSH settings before applying them, and removes no
  file but its own settings file.

### Gaps we fill and best recommendations (SEC-6)

| Gap against the leaders | What we do | When |
| --- | --- | --- |
| Self-hosted Moodle leaves hardening to each provider | One command, safe to run, reports what is left | This sprint |
| Phishing in the platform's name | SPF, DKIM, DMARC checklist; codes say "never share" | Checklist now; owner sets DNS |
| One server, one region | A second region or managed database with point-in-time recovery | Proposed for go-live (Azure) |
| No outside view | Independent penetration test before go-live | Owner books it |

## SEC-7 report (27 Dec 2026)

- **OWASP review** (`docs/security/owasp-review.md`): every risk in the OWASP Top 10:2025 and the API Security Top
  10:2023, what protects us, and the test that keeps it so. New standing guards (`OwaspGuardsTest`):
  - every API route needs a sign-in unless it is on the reviewed public list (64 routes: sign-in steps, links with
    their own secret token, the public website);
  - every public route is rate-limited;
  - no SQL built by pasting values (it found one, in `CohortUpgrade`: now quoted);
  - models never accept any field from a request (only the audit log, written by code alone, is open);
  - addresses someone typed in are fetched only from the public internet (`SafeUrl`: https, no private or cloud
    metadata addresses, no redirects, pinned address). The letterhead's logo fetch now uses it;
  - a crash on the live site shows a plain message, never code or settings.
- **Bulk exports of people's details** (marks, applications, attendance, exit-verification sheets and pack, project
  claim packs) ask "Confirm it's you" when the last confirmation is over 15 minutes old. The web app asks, then
  downloads by itself; the attendance export is now a download button, so it can ask too. Counts-only reports (HQ
  and provider reports) do not ask.
- **Restore drill** `./deploy.sh drill`: decrypts the newest database backup into a throwaway database with no network,
  checks tables and rows (academies, people, enrolments, audit entries) against the live counts, checks that the newest
  files backup decrypts, then removes the throwaway container. The live database is never touched.
  `./deploy.sh harden --check` reminds when the last drill is over three months old.
- **Sign-in page speed:** the dark-mode starter is inline again, allowed by its exact hash in the policy (no other
  inline script can run; a test checks the hash). That saves a render-blocking request: first paint 1.0 s → 0.9 s in
  Lighthouse, which had dropped to 0.93 against the 0.95 budget in CI.
- **Incident plan** (`docs/security/incident-plan.md`): who does what, the first hour (contain, don't destroy),
  POPIA section 22 (the academy, as responsible party, notifies; the Information Regulator only through its eServices
  portal), after-action review, and practice twice a year.

### Gaps we fill and best recommendations (SEC-7)

| Gap against the leaders | What we do | When |
| --- | --- | --- |
| Security reviews that age | Each OWASP risk has a test that fails when new code reopens it | This sprint |
| Backups never restored until the bad day | One-command drill, reminder every three months | This sprint |
| Breach steps worked out under pressure | Written plan with POPIA steps; practice twice a year | This sprint |
| Self-reviewed security | Independent penetration test before go-live | Owner books it |
| Academies can't see their own sign-in risks | An academy security view (its own events only) | Proposed for later |

## Status after SEC-2 to SEC-7

Score against the plan: **about 9/10 in code**. The rest is the owner's: make the repository private, set
`SECURITY_ALERT_EMAIL`, run `./deploy.sh harden`, turn on the virus scan when memory allows, set SPF/DKIM/DMARC and the
Cloudflare settings, run the first drill, fill in the incident plan's names, and book a penetration test.

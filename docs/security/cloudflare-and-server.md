# Server and Cloudflare checklist (SEC-6)

For the owner (Srini) and whoever runs the server. Each item says what it stops. Tick them before go-live and check
them again every quarter. Menu names in the Cloudflare dashboard change from time to time: search the dashboard for
the setting's name if it has moved.

## 1. The server (run `./deploy.sh harden`)

`./deploy.sh harden --check` only reports. `./deploy.sh harden` shows what it will change and asks first. It never
deletes anything, and it keeps SSH open for the address you are connected from.

| What | Stops | How |
| --- | --- | --- |
| Firewall: only 80, 443 and SSH come in | Attacks on other services that start by mistake | `harden` (ufw) |
| Containers publish only 80 and 443 | Database or Redis reachable from the internet | `harden` checks it (Docker's ports go around ufw) |
| SSH by key only, root by key only, 4 tries per connection | Password guessing on SSH | `harden`, after your key is in `/root/.ssh/authorized_keys` |
| fail2ban on SSH (5 failures in 10 minutes: 1 hour ban) | Slow, steady SSH guessing | `harden` |
| Automatic security updates | Known holes in the operating system staying open | `harden` (unattended-upgrades) |
| `.env.production` readable by root only | Secrets read by another account on the server | `harden` |
| `SSH_ALLOW_IPS` in `.env.production` | Anyone reaching SSH and the CloudPanel admin (8443) | Your office/home addresses, comma-separated, then `harden` |
| DigitalOcean Cloud Firewall with the same rules | A firewall that holds even if the server is misconfigured | DigitalOcean → Networking → Firewalls |
| Two-step sign-in on DigitalOcean, Cloudflare, GitHub and the domain registrar | Someone taking over the accounts that control the platform | Each provider's security settings |
| GitHub repository private | Code and history (including old Redis dumps) open to everyone | GitHub → Settings → Danger zone |

**Not done on purpose:** limiting ports 80 and 443 to Cloudflare's addresses. Academies' own domains point straight at
the server, and Let's Encrypt checks certificates directly, so that would take their sites and certificates down. The
attack watch (SEC-4) uses the real visitor address either way.

If CloudPanel's own Firewall page is in use, check that its rules and `ufw status` agree after running `harden`.

## 2. Cloudflare (platform domain)

| Setting | Stops | Where |
| --- | --- | --- |
| DNS records for the platform domain and `*.` (academy subdomains) **proxied** (orange cloud) | The server's address being known and attacked directly; floods | DNS |
| SSL/TLS mode **Full (strict)** | Traffic between Cloudflare and the server being read or changed | SSL/TLS → Overview |
| Always Use HTTPS; minimum TLS 1.2 | Sign-ins over plain HTTP; old, weak encryption | SSL/TLS → Edge Certificates |
| HSTS: leave to the server (already sends it); do not add preload until every academy subdomain is on HTTPS | Lock-out of subdomains that are not ready | — |
| WAF: Free Managed Ruleset on | Known attacks on common software (Cloudflare's own rules) | Security → WAF → Managed rules |
| One rate limiting rule (the free plan has one): path contains `/auth/` and method POST, per IP, about 60 requests per 10 seconds (use the window the plan offers). Not lower: a whole class signs in from one school address | Sign-in floods before they reach the server | Security → WAF → Rate limiting rules |
| Bot Fight Mode on; check the sign-in pages still work on a phone afterwards | Simple bots and scrapers | Security → Bots |
| DNSSEC on (and the DS record added at the registrar) | Someone faking the domain's DNS answers | DNS → Settings |
| Registrar lock on the domain | The domain being moved away | At the registrar |

## 3. Email (phishing in our name)

Phishing works best when an email looks like it came from us. These three DNS records let mail providers check that it
really did. Brevo's domain set-up page gives the exact SPF and DKIM values to copy.

| Record | Stops | Value |
| --- | --- | --- |
| SPF (TXT on the sending domain) | Others sending as `no-reply@<domain>` | As Brevo shows; one SPF record only, ending `~all` (then `-all` once reports are clean) |
| DKIM (TXT, from Brevo) | Changed or forged emails passing as ours | As Brevo shows |
| DMARC (TXT on `_dmarc.<domain>`) | Mail providers delivering forged emails | Start `v=DMARC1; p=quarantine; rua=mailto:<security inbox>`; move to `p=reject` after a month of clean reports |

The platform itself never asks for a password or code by email or WhatsApp. Sign-in codes say "never share this code".
Tell academies and learners so in onboarding.

## 4. After any change

1. `./deploy.sh harden --check`: nothing left to change.
2. Open the HQ sign-in, an academy site and an academy's own domain on a phone.
3. HQ → Security: the virus scan line says "on" (if turned on) and no unexpected blocks.

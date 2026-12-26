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

# OWASP review (SEC-7, 27 Dec 2026)

Checked against the OWASP Top 10:2025 (web) and the OWASP API Security Top 10:2023. For each risk: what protects
us, the test that keeps it that way, and what is left. Tests live in `api/tests/Feature/Security` unless named.
No review replaces an outside penetration test: book one before go-live.

## OWASP Top 10:2025

| Risk | What protects us | Standing test | Left / next |
| --- | --- | --- | --- |
| A01 Broken access control (now includes SSRF) | Permissions on every route; PostgreSQL row-level security per academy; centre scoping; signed-in by default; typed-in addresses fetched only to public internet | `OwaspGuardsTest` (every route needs sign-in unless reviewed; SSRF), RLS and access tests in `tests/Feature/Access`, `Tenancy` | Pen test of cross-academy access |
| A02 Security misconfiguration | Debug off in production; content security policy, HSTS, frame and permission headers; server hardening | `OwaspGuardsTest` (a crash shows no internals), `csp.test.ts`, `ServerHardeningTest` | Run `./deploy.sh harden` on the server |
| A03 Software supply chain failures | Locked versions; `composer audit` and `npm audit` block merges; Dependabot weekly | CI audit steps | Make the GitHub repository private |
| A04 Cryptographic failures | HTTPS only (HSTS); passwords hashed (bcrypt); keys encrypted at rest and write-only; backups AES-256 | Settings and backup tests | Keep `APP_KEY` and the backup passphrase copied off the server |
| A05 Injection | Query builder with bindings; React escapes output; no inline scripts (CSP); uploads checked | `OwaspGuardsTest` (no pasted SQL), `UploadScanTest` | — |
| A06 Insecure design | Specs with threat notes per sprint; POPIA minimal data; no learner data to AI | Sprint specs | Threat model per new module |
| A07 Authentication failures | Breached-password check; per-IP and per-account limits; two-step; passkeys; new-device alerts; idle sign-out; "Confirm it's you" | `PasswordAndTwoFactorTest`, `SessionSafetyTest`, `AttackWatchTest` | Two-step required for all academy admins (setting exists) |
| A08 Software or data integrity failures | Models list fillable fields; signed webhooks for payments; release images built on the server from git | `OwaspGuardsTest` (mass assignment), payment notify tests | Signed release tags |
| A09 Logging and alerting failures | Audit log for sensitive actions; security events; email alerts; monitor every 5 minutes | `AttackWatchTest`, audit tests | Off-server copy of logs |
| A10 Mishandling of exceptional conditions | Fail closed: scanner down refuses uploads; cache down pauses the watch but the site works; generic error pages | `UploadScanTest`, `OwaspGuardsTest`, health tests | — |

## OWASP API Security Top 10:2023

| Risk | What protects us | Standing test |
| --- | --- | --- |
| API1 Broken object level authorisation | Row-level security per academy; route model binding inside the tenant; centre scoping | Access and tenancy tests |
| API2 Broken authentication | As A07; tokens expire and end when idle | `SessionSafetyTest` |
| API3 Broken object property level authorisation | Validated input fields; fillable lists; resources choose what is returned | `OwaspGuardsTest` (mass assignment) |
| API4 Unrestricted resource consumption | Rate limits on every public route and on heavy reads; upload size limits; attack watch | `OwaspGuardsTest` (public routes rate-limited) |
| API5 Broken function level authorisation | Permission middleware per route; HQ routes only on the HQ host | Role and permission tests |
| API6 Unrestricted access to sensitive business flows | Sign-up, codes and payments rate-limited; bulk exports of people's details need "Confirm it's you" | `OwaspGuardsTest` (exports) |
| API7 Server-side request forgery | `SafeUrl`: https, public addresses only, no redirects, pinned address | `OwaspGuardsTest` |
| API8 Security misconfiguration | As A02 | As A02 |
| API9 Improper inventory management | One versioned API (`/api/v1`); the public route list is reviewed in a test | `OwaspGuardsTest` |
| API10 Unsafe consumption of APIs | Outside answers (AI, HeyGen, payment gateways) validated; payments confirmed server-to-server | Payment and AI tests |

## Fixed in this review

- One query pasted a value into SQL (`CohortUpgrade`, an ID already checked as a UUID): now quoted properly. A test
  keeps any new pasted SQL out.
- The letterhead fetched an academy's logo URL without checking where it pointed: now through `SafeUrl`.
- Bulk exports of people's details (marks, applications, attendance, exit-verification sheets and pack, claim packs)
  now ask "Confirm it's you" when the last confirmation is over 15 minutes old. The web app asks and then downloads.

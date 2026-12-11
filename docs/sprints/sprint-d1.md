# Sprint D1: Automatic deploys on merge

**Asked for (Srini, 11 Dec 2026):** "Can we make deploys from GitHub, so when changes are merged it auto-deploys, like Soldly or Charm Network?"

## What leaders do
- **GitHub Actions and SSH, or GHCR images pulled by the server:** the common setup for single-server Docker apps. Charm Network uses GHCR images.
- **Platforms (Laravel Forge, Ploi, Render):** deploy on push, but they add a monthly cost and a second control panel.
- **Weakness of a plain "SSH in and run commands" workflow:** a stolen CI key can run anything on the server.

## What we build
- `.github/workflows/deploy.yml`:
  - runs on every push to `main` (skipping changes only to docs, mobile or e2e), or on demand;
  - one deploy at a time, in order;
  - fails red, with GitHub's email, if the update fails;
  - shows the last 25 lines of the update in the run summary.
- **The server runs the deploy itself.** The key's `authorized_keys` line forces `./deploy.sh update`. GitHub's key can't open a shell or run anything else, and the host key is pinned (`DEPLOY_KNOWN_HOSTS`).
- **No overlaps:** `flock` makes an automatic deploy and a manual one wait for each other.
- **Same safety as by hand:** the build, encrypted database backup, migrations, health checks and **automatic rollback**.
- **Before the secrets are added:** the workflow ends quietly with "Auto-deploy is not set up yet" instead of failing.
- **Setup:** `docs/deploy.md` → "Automatic deploys" (about 5 minutes).

## Gaps we fill and best recommendations
| Gap | Status |
|---|---|
| Deploy on merge, with automatic rollback | **Done (D1)** |
| CI key limited to the deploy command | **Done (D1)** |
| Build images on GitHub (GHCR) so the server only pulls them, for faster and lighter deploys | Proposed (as CNG does; worth it once deploys get slow or the server busy) |
| A staging server that deploys first, with production after a click | Proposed |
| A Slack or WhatsApp message on each deploy | Proposed |

## Checks
- The workflow YAML parses, and it is quiet until the secrets exist.
- Tested end to end after Srini adds the secrets (Actions → deploy → Run workflow).

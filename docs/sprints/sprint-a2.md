# Sprint A2 spec and report: Synthesia beside HeyGen for presenter videos

## Why
Srini (11 Dec 2026) asked for Synthesia support too, and which is more cost-effective.

## Leaders
| Service | How it charges | Notes |
|---|---|---|
| **HeyGen** | Pay-as-you-go API wallet, per second of video | Avatar III is about $0.60/min; Avatar IV $2.31–4.83/min |
| **Synthesia** | Monthly or yearly plan; API usage comes out of the plan's minutes | Pro is about $89/month, or $708/year for up to about 720 minutes; check the API minute limit on the plan |

## What we build
1. **A provider choice.** HQ → Settings → Presenter videos lets HQ pick HeyGen or Synthesia, each with its own key (encrypted, write-only) and each presenter's look:
   - HeyGen: `avatar|voice`;
   - Synthesia: `avatar|background`.
2. **Synthesia client.** It creates a private portrait (9:16) video at `POST /v2/videos`, then polls `GET /v2/videos/{id}` until it is `complete` and has a download link. "In progress" covers moderation; rejected videos are treated as failed.
3. **Shared by everything.** The lesson video job, "Build a programme", and the HQ set-up checklist all use the chosen provider. A video started before a switch still finishes at its own service.

## Gaps we fill and best recommendations
| Gap | Status |
|---|---|
| Not being locked to one avatar vendor | **Done (A2)** |
| Side-by-side sample (the same lesson from both services) for Muzi to choose | Proposed |
| A monthly video budget cap and usage report in HQ | Proposed |

## Report
- **Tests:** the existing HeyGen test, plus a new Synthesia test: settings, write-only key, request shape, in-progress polling and the video landing in the draft.
- **Checks:** PHPStan, Pint, the API suite and the web checks.

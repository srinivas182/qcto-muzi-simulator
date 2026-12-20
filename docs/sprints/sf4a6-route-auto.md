# SF-4a-6: automatic route to certification (Srini, 20 Dec 2026)

> "Instead of setting the route, when the programme curriculum is added, you can set it automatically."

## What leaders do, and their weaknesses
Learning platforms and SDP management systems (e.g. the common SETA/QCTO admin tools) ask the provider or the
administrator to tick "QCTO" or "legacy" and type the ETQA by hand per programme. It is easy to leave blank or get
wrong, and nothing checks it against the qualification itself.

## What we do
- The import already recognised the route (Occupational Certificate or KM/PM/WM modules → QCTO; FETC/NC or unit
  standards → legacy). That recognition now **sets** the route on publish, recorded as `programme.route_auto`.
- For legacy, the SETA comes from the curriculum's quality assurance body when named (MICT, Services SETA, ETDP SETA,
  INSETA, BANKSETA, CETA, merSETA, W&RSETA), otherwise from the field (IT and computers → MICT SETA, banking →
  BANKSETA, construction → CETA …). If neither tells, the route is left for HQ (the SETA cannot be guessed safely).
- Existing programmes with no route got theirs when this deployed (migration 2027_02_04_000001).
- HQ's own choice is never overwritten. The route card says "Set automatically from the curriculum" with the reason,
  and no longer opens for editing by itself; **Change** is still there for a teach-out date or a different SETA.

## Gaps we fill and best recommendations
| Gap / recommendation | When |
|---|---|
| No manual route step for normal imports | this sprint |
| SETA read from the curriculum, field as fallback | this sprint |
| Teach-out (last enrolment) date read from the SAQA record when present | proposed for later |
| A weekly check that flags legacy qualifications reaching their teach-out date | proposed for later |

## Report (delivered)
- `ProgrammeRoute::setaFor()` and `ProgrammeRoute::autoSet()`; called from `ProgrammeVersions::publish()`.
- `present()` returns `automatic`; web RouteCard shows it and stays closed.
- Tests: RouteAutoTest (publish sets QCTO; legacy-only curriculum → legacy + MICT SETA; HQ's choice kept; SETA from
  text before field), ModulePackTest updated, route.test.tsx.

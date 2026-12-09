# Sprint W8 report

Shipped as specified in `sprint-w8.md`: guided mode on the 3D, computer and conversation kits; a guided taster on every programme (`/try/<programme>`, chosen per programme in Account → Website); a guided-first Try page that ends with a recap and invites a scored run and an application; applications tagged "I tried a simulator"; and the platform name taken from `APP_NAME`.

## Checks
- API: the Sites tests pass (14), including a new test covering per-programme tasters, the academy's pick, an unknown programme, and an application after a try. Pint and PHPStan are clean.
- Web: 211 unit tests, types, lint and build pass. The embed budgets are kept (148.3 KB of 160 KB, 88.6 KB of 100 KB).
- e2e: 9 journeys pass. The website taster now checks the guided instructions, and a new journey goes from a programme page to its own guided taster.

## Gaps we fill and best recommendations
| Gap | Status |
|---|---|
| A visitor lost in 3D on a phone | Done: outline, camera follow, Show me, plain instructions |
| One taster per academy | Done: one per programme |
| Trying not linked to applying | Done: tagged in Applications |
| The same scenario in every mode | W9: skill families and rotation |
| Count taster starts, finishes and applications per programme | Proposed for later |

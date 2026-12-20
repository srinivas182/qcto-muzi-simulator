# Polish — South African date, time and number formats (20 Dec 2026)

Found while writing the user-journey guide: the web app and the phone app formatted dates the American way
("Feb 1, 2027", "2/1/2027", "11:30 AM"), because the app's language code `en` is US English to browsers and phones.

## What we built
- `intlLocale(locale)` in `@simuwork/core`: `af` → af-ZA; `en`, `zu`, `xh` → en-ZA (the zu and xh locale data in browsers
  and phones falls back to the US order). Used by every date, time and number format in the web app (60 files) and the
  phone app (6 files); the few calls without a locale now use en-ZA too.
- Result: "01 Feb 2027", "2027/02/01", 24-hour times "11:30", numbers "1 234" (as on the price screens). Afrikaans:
  "1 Feb. 2027". Input values that need ISO dates keep `en-CA` (yyyy-mm-dd) as before.
- Printed documents already use South African time (journey fixes, #270).

## Gaps we fill and best recommendations
| Gap / recommendation | Status |
|---|---|
| Dates read the South African way everywhere on screen | this PR |
| Month names in isiZulu and isiXhosa on screen (needs our own month list, as browsers lack the data) | proposed for later |

Checks: web 503 tests (one number expectation updated to "1 234"), app 73 tests, types, lint, build (161.2 KB).

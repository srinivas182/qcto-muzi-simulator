# Polish — "website not published yet" page (20 Dec 2026)

Found while writing the user-journey guide: a new academy's `/apply` and programme pages answered with a bare
framework "404 NOT FOUND" until the academy published its website.

## What leaders do / weaknesses
Website builders show a branded "coming soon" page; SA learner-management systems usually show the platform's error page,
which looks broken to a learner who was sent the link.

## What we built
- `/apply`, `/apply/{programme}` and `/programmes/{slug}` on an academy that has not published show a page on the academy's
  own branding (logo or initial, colour): "<Academy>'s website is not published yet", that applications open there once it
  is published, and **Sign in** for its learners and staff. Locked MCS footer. en/af/zu/xh from the browser or `?lang=`.
- Still status 404 with `noindex` and `no-store` (search engines skip it; it changes the moment the academy publishes).
- An address that belongs to no academy keeps the plain 404. The root still goes to sign-in, as before.

## Gaps we fill and best recommendations
| Gap / recommendation | Status |
|---|---|
| A learner sent an early link sees the academy's name and a way in, not an error | this PR |
| "Publish your website" reminder on the academy dashboard until it is published | proposed for later |

Tests: ProviderSiteTest (branded page, language, sign-in link, footer, noindex, unknown address still plain 404).

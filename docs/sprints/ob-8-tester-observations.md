# OB-8: tester observations (23 Dec 2026)

Srini shared "Observations for JuloCode Simulators" (eight points with screenshots) from a tester going through HQ,
the academy sign-up, the admin tour and the academy website. Each was reproduced, then fixed or answered.

| # | Observation | Cause | What changed |
|---|---|---|---|
| 1 | Reset password should say "Your email is not registered, please sign up" | By design we never say whether an email has an account: that would let anyone check whose email is registered (POPIA, account enumeration). | The message stays neutral, and now says what to do when nothing comes: check spam; then sign in with the mobile number, or ask the academy (HQ: ask the Super Admin; academies sign up at /start). |
| 2 | "Sign in with my mobile number" asks for email again | The tester was on HQ (admin.…), which signs in with email only; the hint was shown there too. | HQ no longer shows the phone hint. On academies it opens sign-in on the phone tab (and `?with=email` opens the email tab). |
| 3 | Not clear which code has expired at sign-up | The server said "That code…" for the mobile code, and the message showed only as a toast on step 5. | The message names the code ("The code sent to your mobile number…" / "…to your email…"), and the person goes back to step 1 with the message under that exact field. |
| 4 | Tour: Attendance not highlighted | The tour measured the menu item before scrolling it into view, so the spotlight stayed where the item had been. | Scroll first, then measure; measure again on any scroll. |
| 5 | Tour: Reports highlights the academy name | Same cause (the menu had scrolled back up). | Same fix. |
| 6 | Landing page in isiZulu: the hero text stays English | A new site's starter words (hero, why-us cards, the two questions) were stored in English. | Starter words the academy has not changed now show in the visitor's language (af, zu, xh); words the academy wrote show as written. |
| 7 | Website preview: header button and Programme box show no text | Night design only: on its light inner pages the header link colour also hit the Apply button (white on white), and form fields kept the dark-page colours. | Fixed in the Night design's styles. |
| 8 | "Read my ID" does nothing in the preview, no error | The preview is a picture of the page: it cannot send forms (by design, so a preview never creates an application). | The preview's banner now says: "Buttons and forms (like 'Read my ID') work on your live site, not here." |

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Unclear what to do when a reset email doesn't come | Say what to do, without revealing accounts | This sprint |
| Errors far from the field they're about | Go back to the step and show the message under the field | This sprint (sign-up); proposed for other long forms |
| Tour spotlights wrong item when the menu scrolls | Scroll, then measure | This sprint |
| Starter website in one language | Starter words in all four languages | This sprint |
| Testers can't tell a preview from the live site | Banner in the preview | This sprint |
| A tester's run catches design-specific bugs (Night) | Screenshot each design's inner pages in CI | Proposed |

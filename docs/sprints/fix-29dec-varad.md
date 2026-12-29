# Fixes from Varad's observations, 29 Dec 2026 (Scene 3, part 1)

1. **"Send now" did nothing; photos saved with no signal never sent.** The saved photo was turned back into a file
   with `fetch(data:…)`, which the site's security policy (`connect-src 'self'`) blocks. The send failed as if
   there were no signal, so the queue stopped at the first photo every time. Now decoded in the browser without
   fetch. This also fixes the learner's offline check-in selfie and offline logbook photo, which used the same code.
   A damaged saved photo no longer blocks everything behind it. (The count was fixed in PE-1d.)
2. **The tour showed at every sign-in.** It was remembered per browser only, and Incognito forgets on close. Now it
   is remembered for the person (`users.tour_done_at`, `PATCH /auth/preferences {tour_done: true}`), as well as in
   the browser. "Take the tour" in the account menu still replays it.
3. **Mrs Botha (assessor) had no notification.** The bell now shows "N practical record(s) from class to sign off"
   for whoever the academy lets sign off practical work, linking to the class review.

Also: the tour now loads after the shell, freeing 1.1 KB of the 170 KB first-load budget (168.9 KB).

## Gaps we fill and best recommendations
| Gap / recommendation | When |
|---|---|
| Offline photos (practical, check-in selfie, logbook) really send | This fix |
| Tour once per person, any browser or phone | This fix |
| Assessor told in the bell when work waits | This fix |
| End-to-end browser test with the real security policy for offline sending | Proposed for later |

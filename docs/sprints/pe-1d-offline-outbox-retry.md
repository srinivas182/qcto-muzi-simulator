# PE-1d: practical work saved with no signal sends itself, and the count is right

Varad, 28 Dec 2026 (Story 2, test C9): after the signal came back the page still said "4 saved on this phone" and
only **Send now** sent them; he had recorded 2 learners with one photo each.

## Why
- The count added photos and records (2 photos + 2 records = 4).
- Sending was tried only at the browser's "online" moment, which can come before the network really works; one
  failed try and nothing was tried again until Send now.
- A server error while sending (for example during a deploy) dropped the record instead of keeping it.

## What changes
- The count is learners' records waiting ("2 saved on this phone"); a record's photos are part of it.
- While something waits, the page tries again every 10 seconds, when it opens, and when it comes back to the front,
  as well as at the "online" moment. **Send now** stays for impatient facilitators.
- No signal, a timeout, too many requests or a server error (5xx) keep the record on the phone; only a real refusal
  (for example the class window has closed) drops it, as before. Still never sent twice (each has its own id).

## Gaps we fill and best recommendations
| Gap / recommendation | When |
|---|---|
| Records send by themselves when the signal is back | This sprint |
| The waiting count matches what the facilitator recorded | This sprint |
| Nothing lost if the server is busy or being updated | This sprint |
| Background sync even with the page closed (service worker) | Proposed for later |

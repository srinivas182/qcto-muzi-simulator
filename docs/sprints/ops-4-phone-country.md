# OPS-4: country picker for learner and mentor phone numbers (22 Dec 2026)

Pending since the sign-in country-code fix (21 Dec 2026): sign-in and academy sign-up pick the country and read a
number the same way, but adding a learner and a workplace mentor still took free text, which is how numbers like
"+913511765" were saved.

## What we built

- The same phone field (country, then number, checked for that country's length) in:
  - Admin → Learners → Add a learner (optional there);
  - the workplace placement drawer (mentor's number);
  - the host company's placement form (mentor's number).
- The field sends the full international number; the server still checks every number (PhoneNumber).
- Tests: learners.test.tsx (the learner is saved with +27…).

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Free-text numbers saved wrong | One phone field with the country everywhere a number is typed | This sprint |
| Numbers already saved wrong | OPS-2: phone numbers to fix | Done (OPS-2) |
| Centre and website WhatsApp numbers | The same field | Proposed later |

# OB-5c-2: learner side menu, required details, My details

Requested by Srini on 20 Dec 2026:
- "Learner design also, instead of top horizontal, can it be side menu like other roles?"
- "Until they complete their details we should block with a non-dismissable pop-up."
- "It says 1 more detail is needed but doesn't say what (maybe highlight)."
- "The address can be typed or OpenStreetMap integrated, so it shows suggestions."
- "After I save details it stays there; no success message and redirect."

## What market leaders do
- **Moodle Workplace and Docebo:** a side menu for everyone. Required profile fields are enforced at sign-in ("complete your profile"), and the missing field is shown.
- **Banking apps' KYC flows:** one blocking step listing exactly what is missing, with a progress count, and a form that opens at the field.

## Their weaknesses
- Profile walls often ask for things the learner cannot know (codes only the provider has), so learners get stuck.
- Gates that cannot be closed lock people out: no sign-out, no help.

## What we built
1. **Learners get the same side menu as everyone else** on a computer, with a "My file" group: My documents, My details, Sign-in and security. On phones they keep the bottom bar (the four Learn pages), and the menu button opens the full side menu.
2. **Details gate:** a window that cannot be closed until the details QCTO needs are given.
   - It names each missing detail ("Home language", "Home address", …) with a count.
   - **Complete my details** goes to the form.
   - **Sign out** still works, and so do My details, My documents and Sign-in and security.
3. **My details:**
   - each missing field has a red outline and a "Needed" label, and the page opens at the first one
   - home address suggestions while typing (the same OpenStreetMap / HQ lookup as sign-up) fill street, suburb, town, postal code and province
   - **home language** and, for passport learners, **date of birth** are now on the form; before, they were missing with nowhere to fill them in
   - the existing success message and return to Home after saving stay
4. **The Stats SA area code never blocks a learner.** It is the academy's job, and the learner form says "Your academy adds this code". Staff still see it in QCTO readiness.
5. **POPIA agreement:** saving their own details records the POPIA agreement the learner gave when joining. This was another missing item a learner could not fix.
6. **Language parts:** the QCTO details text (`qd`) moved to the small "account" part, so the learner part dropped from 14.5 KB to 13.3 KB.

## Gaps we fill and best recommendations
| Gap / recommendation | Status |
|---|---|
| Learners' horizontal menu | **This sprint**: side menu |
| "1 more detail" with no name | **This sprint**: named, outlined, opens at the field |
| Fields a learner could not fill (Stats SA code, home language, date of birth, POPIA date) | **This sprint** |
| Address suggestions | **This sprint** |
| Staff "let them start while we collect the rest" | Proposed **5c-3** |
| Stats SA code worked out from the address (mainplace lookup) | Proposed later (needs the Stats SA mainplace data) |
| Country picker on phone boxes | Proposed **5c-3** |

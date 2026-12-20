# OB-3: Centre map, academy details and professional documents

Srini's test notes on pages 12–17 of the user journey (20 Dec 2026), in his order.

## What we built

1. **Centre location on a map.** The centre's address field suggests real addresses as you type (the same
   lookup as sign-up: Geoapify or LocationIQ when HQ adds a key, otherwise OpenStreetMap Photon). Picking one
   drops a pin on an OpenStreetMap map. The pin can be dragged onto the entrance, or the map tapped. "Use my
   location" uses the phone's GPS when the admin is standing at the centre. The circle shows the attendance
   check-in radius and follows the radius field. Latitude and longitude are saved and must be inside South Africa.
   Leaflet (the map) loads only when a centre is edited, with its own 50 KB budget (it is 41.9 KB).
2. **Centre email and phone are checked.** An email must have a real domain ("name@academy.co.za"): the domain
   must have mail (MX) or address records. `kaiwara-center@mayura-academy.julocodesimulators` is now refused.
   The same rule covers the academy's contact and billing emails. Phones accept 9–20 digits, spaces, brackets
   and "+".
3. **Academy details.**
   - a. The academy edits its own legal name, CIPC registration (checked format), VAT number (starts with 4,
     10 digits), accreditation number and expiry, SDP code, contacts and address. Payment terms stay with HQ.
   - b. The signature can be uploaded, **drawn** on screen, or **typed** (shown in a handwriting style).
   - c. The logo and signature say what to upload: PNG or JPG up to 1 MB; logo about 600 × 200 px on a clear
     background; signature dark ink on white.
   - c1. The uploaded logo and signature are previewed on the page.
   - d. The camera check now says plainly what it does, before anyone switches it on: photos come from the
     learner's own device camera, only during tests marked "camera check"; no camera or a "no" does not block
     the test (the learner carries on and the assessor sees no photos, or a supervised sitting is offered).
   - e. Every save on the academy page shows "Saved" or the reason it failed.
4. **Document templates.**
   - **Preview on the page:** each template has "Preview", which shows the form filled for a sample learner in
     a panel, with "Download PDF". The letterhead preview opens the same way.
   - **Letterhead and footer on every page:** starter templates are printed on the academy's letterhead (logo,
     legal name and trading name, registration, accreditation, SDP code, SETA line, VAT, address and contacts;
     a centre's contacts when the document is for a centre). Every made document, starters and official forms,
     gets a footer with what it is, its number and date, **"Page n of N"**, and the locked "Developed and
     Maintained by Mayura Consultancy Services" line.
   - **Starter layout redesigned:** a navy band per section, label/value tables, a signature table (who signs,
     signature, date), Calibri, a section heading never left alone at the bottom of a page. Existing starters
     get the new layout as a new version automatically (never over an official form HQ uploaded).

## What market leaders do

- **Moodle Workplace / Totara**: certificates and documents from templates with a logo and fixed text; no SETA
  forms, no letterhead shared across documents, page numbers only if the template author adds them.
- **SkillsMS / SDP-focused tools (South Africa)**: SETA forms filled from learner data, usually as Word mail-merge;
  the provider adds its own header by editing each template.
- **Google Maps-based attendance apps** (e.g. Connecteam, Deputy): a geofence set by dropping a pin; no tie to a
  training centre's documents or QCTO records.

## Their weaknesses

- Headers are edited per template, so a change of address means editing every form.
- Previews mean downloading a file; on a phone that is several taps and a viewer app.
- Geofences are a separate setup step, often typed as coordinates.
- Free-text emails and VAT numbers are accepted as typed, so letters bounce and invoices fail.

## Gaps we fill and best recommendations

| Gap for our providers and learners | Recommendation | When |
| --- | --- | --- |
| Letterhead typed into every form | One letterhead printed on every starter page automatically | This sprint |
| No page numbers or document number on filled forms | Footer on every page: document, number, date, Page n of N, locked MCS line | This sprint |
| Previews are downloads | Preview panel on the page with a download button | This sprint |
| Geofence typed as coordinates | Address suggestions + draggable pin + "Use my location" + radius circle | This sprint |
| Bad emails saved | Domain must exist and accept mail | This sprint |
| Signature needs a scanner | Draw or type a signature | This sprint |
| Camera check unclear | Plain explanation before switching on | This sprint |
| Official forms keep their own header | Keep the SETA's layout; only the footer is added | This sprint (by design) |
| The downloaded starter Word file has no letterhead (it is shared by every academy) | Offer "Download with our letterhead" that writes the academy's details into the Word header | Proposed |
| Centre photos for learners finding the venue | A photo and "directions" link on the learner's class page | Proposed |
| Attendance radius tuned to real check-ins | Show the spread of check-in distances so the admin can tighten the radius | Proposed |

## Notes

- Map tiles come from tile.openstreetmap.org with the required attribution. Use is light (admins editing a
  centre). If use grows, switch to a hosted tile provider with a key in HQ Integrations.
- Only the typed address text goes to the address lookup; nothing about learners.
- The email DNS check can be switched off with `EMAIL_DNS_CHECK=false` (tests do this).

## Checks

Pint, PHPStan, the full API suite, web lint, types, tests and build, the size budgets, mobile types.

# OB-5c-S: the signing record on every signature

Requested by Srini on 20 Dec 2026: "Wherever there is a signature from anyone, it's very important to know the date, time, seconds, IP and location, mentioned below it … the same for the countersign, and a map link on the online check page."

## What market leaders do
- **DocuSign and Adobe Acrobat Sign:**
  - a "certificate of completion" per envelope: each signer's time, IP and authentication method
  - optional geolocation
  - a document hash for tamper evidence
- **SA e-signature practice (ECTA s13):** an "advanced electronic signature" needs strong identity proof. For ordinary contracts, a record of identity, intent and integrity is what holds up.

## Their weaknesses for our users
- The certificate is a separate page that nobody reads. The evidence is not under the signature itself.
- Geolocation is usually off, so there is no proof of where.
- Nothing ties the learner's own phone code to the signature in plain words.

## What we built
- **`SigningEvidence`, one record for every signature:**
  - the moment to the second (UTC stored, shown in SAST)
  - IP address (masked as 102.xx.xx.10 in print, kept in full)
  - device ("Chrome on Android")
  - location from the phone's GPS with accuracy, or "not shared by the signer" / "not available"
  - how the signer proved who they are (one-time code to +27 •• ••• 4567, signing link and code, signed in as …), and the app used
- **Location is asked for at every signature and never required.** GPS indoors can fail, and a signature must not. The contract signing page keeps its existing requirement.
- **Where it applies:**
  - induction checklist: learner and academy countersign
  - learnership contracts: each signer, including in-person signing with the confirming manager
  - workplace mentor's Statement of Work Experience: link and account
  - the academy's signature on every issued document (who issued it, when, from where)
- **Printed under each signature:** contracts, the induction PDF, the mentor statement and every issued document. The contract dates were shown in UTC before; they are now in SAST, to the second.
- **The QR check page:**
  - everyone sees each signature's role and time to the second (no personal data)
  - academy staff who are signed in see the full record and a "View on map" link (OpenStreetMap)
- **"Check a copy":** anyone can upload the PDF they were given. Its fingerprint (SHA-256) is compared with the document as issued, so they see "matches exactly" or "was changed after signing".
- **POPIA notice:** now says what the signing record keeps.

## Gaps we fill and best recommendations
| Gap / recommendation | Status |
|---|---|
| Seconds, IP, device and location under every signature | **This sprint** |
| Countersign with the same record | **This sprint** |
| Map link for staff on the check page | **This sprint** (public sees no personal data, as POPIA requires) |
| Tamper check of a copy | **This sprint** |
| Assessor, moderator and logbook sign-offs with the full record | Proposed next (they are audited today) |
| Attendance check-ins with the same record, one phone per learner, same-phone alert, faces in the register | **5c-4** |
| Advanced electronic signature (ECTA) through an accredited provider | Later, if a SETA asks for it |

# OB-5c-3: induction first, induction page, My documents, name correction, clear topic steps

Requested by Srini on 20 Dec 2026:
- "First one should sign induction before starting."
- "The induction checklist page should be professional."
- "My documents: make it more professional, now it's a plain download box."
- "Student Srini is not my name."
- "Lesson, guided, practice, real job … repeated many times: what does it mean? It confuses the end user."

## What market leaders do
- **LMS onboarding (Docebo, TalentLMS):** prerequisite rules ("complete orientation before course X").
- **Document wallets (banking apps, government e-services):** cards with type, status chip, View and Download.
- **Duolingo and Khan Academy:** one plain sentence about the unit and a progress bar, not a chip per exercise.

## Their weaknesses
- Prerequisite gates usually have no staff override, so a learner waits a week for an induction day.
- Name changes are either free (identity drift) or impossible (stuck with a typo).

## What we built
1. **Induction first:**
   - a programme's lessons and simulators open only once its induction checklist is signed; the gate says "Sign your induction first" and links to the checklist
   - the server refuses `start` until then (422 `induction`)
   - **"Let them start"** in the class lets staff waive it, with a reason; it is audited (`induction.waived`), shown as "Started before signing", and removed from the learner's to-sign list
2. **Induction page:**
   - a short explanation and a progress bar ("6 of 11 confirmed")
   - large tick cards that turn green
   - **"Not covered yet"** on each item, which tells the learner to ask the facilitator first
   - the name check and Home/Download from 5b stay
3. **My documents:**
   - a card per document with a type icon and a status chip (Ready / Sign now / Waiting / Withdrawn)
   - number and date, **View** (opens the PDF), **Download** and **Sign**
   - a summary line ("2 ready · 1 to sign · 0 waiting") and a note on the QR check
4. **Name correction:**
   - My details has "Your name" with **My name is wrong**: first names and surname as on the ID, and the reason
   - the academy's admins get an email
   - the learner's page shows the request; staff **approve** (name updated on learner and account, audited) or **decline** with a note the learner sees
   - one open request at a time
5. **Topic steps:**
   - "1 lesson · 8 workplace jobs · topic quiz", a progress bar and "x of y steps done"
   - "How a topic works", which explains Guided, Practice and Real job in one paragraph
   - this replaces the 24 chips on Home and in the course
6. **Sign-in country code:** a country picker (🇿🇦 +27 first; neighbours, India, UK, US). A number typed with its own + wins.
7. **Language parts:** `wal` and `nr` text is in the small account part (the play part was at 14.3 KB).

## Gaps we fill and best recommendations
| Gap / recommendation | Status |
|---|---|
| Learners starting without induction | **This sprint**, with a staff waiver |
| Plain induction and documents pages | **This sprint** |
| Wrong names stuck forever | **This sprint**: request and approval |
| Confusing step chips | **This sprint** |
| Drawn signature on the induction | Proposed later (typed name and signing record are legally sufficient) |
| "Not covered yet" notifying the facilitator directly | Proposed with 5c-4's facilitator alerts |

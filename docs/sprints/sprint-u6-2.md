# Sprint U6-2: Pack check, one-click fixes and Enrich (report)

Part of U6 (`sprint-u6.md`). Srini: "how do we make sure import works the BEST: a second try, or enrich to the most
extent; HQ should feel it's so easy to import the QCTO curriculum docs".

## What leaders do, and their weaknesses
- **LMS course import (Moodle, TalentLMS) and Rise AI:**
  - **Weaknesses:**
    - One file at a time, or all or nothing.
    - No view of which module is missing its workbook or memo.
    - A scanned PDF or an old Word file just fails.

## Built
- **Pack check card** on Build a programme. For each module it shows:
  - which of the documents everything is built from were found: guide, workbook, practical, summative, memo;
  - what each kind of module needs: a knowledge module needs a guide, a workbook and the summative with its memo; a
    practical module needs the practical;
  - how many outcomes have class tasks.
- **Add a document** to one module. A file with the same name is replaced, and nothing else is imported again.
  - The module's class tasks are read again on the next build, so **Generate missing** ("Enrich") builds what the new
    material now covers.
  - Nothing an expert edited is changed.
  - The action is audited (`programmes.source_added`).
- **Fewer "Could not read":**
  - Old Word files are tried with catdoc when antiword fails.
  - Scanned PDFs (almost no text) are read with OCR (pdftoppm and tesseract, up to 40 pages). `tesseract-ocr` is added
    to the image.
  - The message for a file that still can't be read now says how to fix it, and where (the Pack check).
- **Workplace modules:** a WM module with nothing to read becomes the workplace experience: one outcome (`…-WE01`),
  evidenced by the workplace logbook and the mentor's observation. It no longer shows as "no topics or activities
  could be read". This was the Cyber Security Analyst WM-01 to WM-03 case.
- **Tests:** API `ModulePackTest::test_u6_2_…`; web `packImport.test` (U6-2).

## Gaps we fill and best recommendations

| Gap | What we do | When |
|---|---|---|
| All-or-nothing imports | Add or replace one document per module | In this sprint |
| No view of missing documents | Pack check per module and per kind, showing what each module needs | In this sprint |
| Scans and old Word files fail | OCR and the catdoc fallback; a message that says how to fix it | In this sprint |
| Workplace modules shown as errors | Workplace experience with logbook and observation | In this sprint |
| Re-building everything after a fix | Only the module's class tasks are read again; Generate missing fills the gaps | In this sprint |
| Muzi's team adds files themselves | Give the provider a document inbox that HQ approves | Proposed |

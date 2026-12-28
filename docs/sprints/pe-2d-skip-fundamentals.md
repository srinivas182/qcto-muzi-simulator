# PE-2d: no practical checklists for fundamentals (unit-standard curricula)

Approved by Srini, 28 Dec 2026.

## Why
Technical Support moved to curriculum v4, built from SAQA unit standards. The automatic practical checklists gave
every unit standard a checklist, including the communication and maths fundamentals (for example US 119472, 119459,
9015, 9016, 7468). Those are not hands-on work a facilitator observes in a workshop, so they lengthened the task list
for nothing.

## What changes
- In a unit-standard curriculum (modules titled "US <SAQA ID> …"), a fundamental gets no checklist. A unit standard is
  a fundamental when:
  1. HQ keeps it as fundamental in the programme's unit standards, or
  2. the module pack's outline marked it F (the outcome says "…, fundamental, N credits"), or
  3. its title is one of the communication or maths fundamentals (oral/signed communication, texts, language and
     communication, comprehension, mathematics, statistics and probability, shape and motion, numeracy).
- A checklist already added from the curriculum for a fundamental is **retired** by `practical:checklists --apply`
  (which every `./deploy.sh update` runs). Retired means hidden from new classes; open classes using it drop it;
  practical records already made stay. Academy-made tasks are never touched. Each retirement is in the audit log.
- Unit standards read from a curriculum now keep the pack's kind (fundamental, core, elective) instead of always
  "core", so the SETA sheets are right too.
- QCTO occupational curricula (KM/PM/WM) and workplace guides are unchanged.

## Market leaders
Leaders in learning management for SA providers (for example the SETA-aligned LMS products) list every unit standard
the same way and leave the provider to hide what does not apply. Their weakness: long, noisy task lists for
facilitators.

## Gaps we fill and best recommendations
| Gap / recommendation | When |
|---|---|
| Facilitators only see practical tasks they can actually observe | This sprint |
| Fundamentals keep their kind for SETA transcripts | This sprint |
| HQ names untitled unit standards (Technical Support v4 has "Unit standard 14941") | Owner task for HQ |
| HQ screen to switch a unit standard's checklist on or off by hand | Proposed for later |

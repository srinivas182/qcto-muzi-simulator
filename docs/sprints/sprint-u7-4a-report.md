# Report U7-4a: Moderation to the SETA standard

Spec: [sprint-u7-4.md](sprint-u7-4.md).

## What was built
- **25% at least**: the moderation rate now starts at 25% and can only be raised (Academy → assessment settings).
  Every not-yet-competent result and a new assessor's first judgements are still always sampled.
- **Sample coverage** (Moderation → Sample coverage): choose a class and, for interim moderation, a module (KM/PM/WM
  number, unit standard, or the task's component). It shows judgements and moderated share overall and per centre,
  assessor, gender, equity group (code), disability status and result. Groups below the rate are flagged.
- **Top up the sample**: adds judgements (chosen by a fixed hash, so nobody can pick them) from every short group
  until each group and the whole class or module reach the rate. With a module chosen, they are marked **Interim**,
  so moderation happens as each module finishes, not only at the end. Audited.
- **Moderation report** made on the SETA template (U7-1) for the class or module, with the moderator and the
  assessors filled in; listed missing fields if the template needs more.
- **POPIA**: equity and disability are read only to count; the screen shows group codes and numbers, never names.

## Checks
API ModerationTest 5 tests (84 assertions; new: 8 judgements across 2 assessors, genders, equity groups and a
not-yet result; coverage before and after top-up; every group covered; interim adds nothing more when covered;
report document; assessors cannot see coverage). Full API suite. Web 467 tests. First load 159.6 KB; flow part 4.6 KB.
Mobile 71 tests.

## Gaps we fill and best recommendations
| Gap | Recommendation | When |
|---|---|---|
| Sample ignores demographics | Coverage per group and top-up | Done |
| Moderation only at the end | Interim per module | Done |
| Report written by hand | Made on the SETA template | Done |
| Sample and decisions as table rows in the report | Repeating rows in templates | U7-5 |
| External moderator visit pack | One-click pack per sample | Proposed later |

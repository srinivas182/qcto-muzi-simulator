# PE-2c (proposed): the academy adds its own practical task

Srini, 28 Dec 2026, on a class whose programme showed "no practical tasks": "if class doesn't have practical, how to
sync practical or facilitator add practical".

## Already done (PE-2a follow-up, 28 Dec 2026)

Workplace guides (duty areas without QCTO KM/PM/WM codes, such as Technical Support) now get one observation
checklist per duty area, copied from the guide, exactly as coded curricula get one per practical module. Existing
programmes are filled on the next `./deploy.sh update` (it runs `practical:checklists --apply`); new programmes when
they are published. Nothing existing is changed.

## Proposal: a practical task of the academy's own

For practical work that is in no checklist (an extra job the academy teaches, a local tool, a site visit):

1. On **Practical work in class**, under the task list: **Add a practical task of your academy's own**: a title, the
   module or duty area it belongs to (chosen from the programme), and 2 to 15 checklist items.
2. It is visible to this academy only (tenant-scoped table, row-level security), marked "academy task" everywhere,
   and listed after the curriculum's tasks. Other academies and HQ content never see it.
3. Records, photos, flags, the assessor's sign-off and the learner's portfolio work exactly as for curriculum tasks.
   It does **not** count toward QCTO readiness or the assessment plan (those use the curriculum only), and the PoE
   marks it "academy task, not in the curriculum".
4. The facilitator who made it, or an academy manager, can edit its items until the first record, then only add items
   (as for academy items today) or retire the task.
5. HQ sees, per programme, which academy tasks are used most, as a hint for the next curriculum update (counts only).

## What market leaders do

| Product | Own practical tasks | Weakness |
| --- | --- | --- |
| Moodle (Checklist / Workshop plugins) | Teachers build any checklist | Not linked to the curriculum; no evidence stamps |
| Pathway / CloudAssess (RTO tools) | Custom observation forms per provider | Paid form builder; forms drift from the curriculum |
| Paper observation sheets | Anything | No photos, no time or place, lost easily |

## Gaps we fill and best recommendations

| Gap | What we do | When |
| --- | --- | --- |
| Workplace guides had no practical tasks | One checklist per duty area, from the guide | Done (28 Dec) |
| Academy work outside the checklists can't be recorded | Academy's own task, same evidence and sign-off | Proposed (PE-2c) |
| Own tasks drift from the curriculum | Must be filed under a module or duty area; never counts for QCTO readiness | Proposed (PE-2c) |
| HQ doesn't learn from academies | Most-used academy tasks shown to HQ | Proposed (PE-2c) |

## Report (28 Dec 2026). Approved by Srini: the whole academy sees the task, with the centre it came from

- On **Practical work in class**: "+ Add a practical task of your academy's own" (title, module or duty area, 2–15
  items, one per line). It becomes today's task at once. Its maker or an academy manager can change it (once work is
  recorded, items only at the end) or retire it (records and sign-offs stay).
- Stored with the programme's tasks, marked with the academy: row-level security (an academy reads and writes only
  its own; curriculum tasks unchanged) plus a model scope so HQ screens leave them out. Never required, so never
  counts for QCTO readiness. Code `AC-xxxx-nn`.
- Records, photos, flags, the assessor's class review and sign-off, and the PoE work as for curriculum tasks.
- When classes move to a newer programme version, the academy's tasks and its own checklist items move with them,
  and class records, sessions and decisions follow (records recorded before a move can still be signed off).
- Assessor queue: a checklist with no simulators before it is "ready" only once the work was done in class.

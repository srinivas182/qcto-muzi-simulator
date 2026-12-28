# PE-2: Practical checklists for every module, and the academy's own items

Approved by Srini on 25 Dec 2026 ("Yes agreed and proceed to complete it"). Follows PE-1 (practical evidence from
the live class).

## 1. Why

PE-1 lets the facilitator record real work in class against today's practical task. A programme had at most one
observation task (the AI-drafted "Final practical: workplace observation"), and only after HQ ran Launch or Final
practical. So Technical Support and JavaScript Programmer could have no checklist at all for a practical module, and a
facilitator could not add something they also watch for.

## 2. What market leaders do

| Product | What it does | Weakness for our learners and providers |
| --- | --- | --- |
| OneFile, Smart Assessor, Aptem (UK e-portfolios) | Standards mapped to criteria; assessors tick criteria against evidence | Mapping is set up by hand per standard; providers cannot add their own checks without changing the standard |
| Moodle / Totara (rubrics, checklists plugin) | Course builders create checklists and rubrics | Nothing comes from the curriculum; every provider builds the same list again; no link to outcome codes |
| SETA paper PoE guides | Observation sheets per practical module | Paper, copied by hand, drifts from the curriculum; the provider's extra checks are not recorded consistently |

## 3. What we build

- **PE-2a: a checklist for every practical module, automatically.** When a programme version is published, each
  practical module (QCTO code `PM-nn`; in a curriculum without codes, every duty area) gets an observation task
  `Practical: <module>`. Items are copied from the curriculum: the module's observation criteria (two or more), else
  its outcomes, up to 30. The task is linked to the module's outcome codes, goes live, and is marked
  `from the curriculum, expert review pending`; nobody is recorded as having reviewed it. Running again only adds
  what is missing. `practical:checklists` (dry run; `--apply` adds) runs on every update, so the live Technical Support
  and JavaScript Programmer programmes are filled in without a hand-run step.
- **PE-2b: the academy's own items.** On the Practical page, under today's checklist, the facilitator of the class (or
  the academy admin) taps **Add an item**. It belongs to that academy only (HQ's checklist and other academies are not
  changed), is labelled "added by the academy" with who and when, is audited, and can be removed by whoever added it
  or an academy manager. Records keep the items they were ticked against. For competent, every curriculum item **and**
  every academy item ticked in class must be met: the academy can raise the bar, never lower it. Evidence per learner
  stays as in PE-1 (note, photos, Done with help).

## 4. Gaps we fill and best recommendations

| Gap against the leaders | What we do | When |
| --- | --- | --- |
| Checklists typed by hand per module | Copied from the curriculum on publish, linked to outcome codes | PE-2a |
| Live programmes with no checklist | Filled in on the next update, only what is missing | PE-2a |
| Provider cannot add its own checks | Academy items on top of the curriculum, audited, academy only | PE-2b |
| Extra checks could lower the standard | Curriculum items always required; academy items add to them | PE-2b |
| AI-written criteria with no source | No AI: verbatim curriculum text, marked "expert review pending" | PE-2a |
| Expert review of the copied items | HQ's expert confirms or edits in the assessment plan | Proposed for later |
| Share a good academy item with HQ | "Suggest to HQ" on an academy item | Proposed for later |

## 5. Sub-sprints (one PR each, merged only when CI is fully green)

- PE-2a: `App\Assessment\PracticalChecklists`, hook in `ProgrammeVersions::publish`, `practical:checklists` command,
  deploy step, tests.
- PE-2b: `practical_checklist_items` (tenant, task, item, added_by, removed_at/by; RLS), add/remove endpoints on the
  Practical page, records and the assessor review include academy items, web UI, tests. Then Story 2 is regenerated.

## Build notes (25 Dec 2026)

- PE-2a merged (#337): checklists per PM module on publish; `practical:checklists --apply` on every update. A curriculum
  without QCTO module codes (the workplace practical guide) gets none, and the command says so.
- PE-2b: `practical_checklist_items` (RLS, audited add/remove); the Practical page shows **Checklist (n items)** with
  the curriculum's items and the academy's own (who added it), **Add an item** (max 10 per checklist, no repeats), and
  "Academy" labels in the record panel. Only live (published) checklists are offered. The assessor review shows the
  items each record was ticked against; competent needs the academy's items met too; the decision's observation holds
  the curriculum's items and the class record keeps the academy's.

## Follow-up (28 Dec 2026)

Srini found a class with "no practical tasks to observe": its programme is a workplace guide (duty areas, no QCTO
KM/PM/WM codes), which PE-2a skipped on purpose. Now each duty area of such a guide gets its own checklist from the
guide, the same way (from the curriculum, waiting for an expert's review, not required). Coded curricula are
unchanged (practical modules only). Existing programmes are filled by the next `./deploy.sh update`.
The academy adding whole tasks of its own is PE-2c (`pe-2c-academy-practical-tasks.md`).

# P4: content per programme, with fresh practice made by our engines

From the plan: "the AI writes the scenario; our engine proves it correct before any learner sees it". For
Cybersecurity, the engine makes the logs (a real attack trail plus noise). For Technopreneur, it makes the business
numbers. For Spatial, it makes the datasets.

## P4-1: Cybersecurity Defender, log investigations
**What the leaders do**
- **TryHackMe, LetsDefend and Blue Team Labs:** SOC analyst labs with real log files and alert queues. Excellent
  for practice, but each lab is fixed. Once solved, its answers are online.
- **Splunk BOSS of the SOC:** one large dataset with many questions. Heavy, needs Splunk, and assumes English and
  strong networks.
- **Course platforms:** multiple-choice questions about logs, without the logs.

**Their weaknesses for us:** fixed labs leak answers and run out. Large tools need data and powerful machines.
Learners rarely practise the whole flow (find it, prove it, respond, write it up) mapped to the QCTO activities
(PM-02 detect threats; PS04 respond to a breach).

**Built**
- **Log engine** (`web/src/sim/soc/engine.ts`): from a seed, a morning of logs at a small South African company
  (logins, website, firewall, web proxy, mail). About 70 normal lines, plus one attack trail:
  - password guessing that ends in a break-in;
  - SQL injection, after the attacker first browses like a customer;
  - a port scan;
  - a fake SARS or bank refund email, then the click and the download.
- **Answers worked out by the engine:** attacker IP, technique, first line of the attack, one detail (the account,
  the page, the number of ports, the user who clicked) and the right first response. The engine is deterministic
  on every browser (seeded generator and Fisher–Yates shuffle).
- **Log desk player:**
  - logs filtered by source and searchable;
  - a click on an IP fills it in and shows only that IP's lines;
  - a click on a line, then "Confirm this line", answers the first-line question;
  - then the technique, the detail, the response, and an incident note (15 characters or more, for the assessor);
  - hints in practice; a "Not right yet" nudge after a wrong answer.
- **Scoring through the normal steps:** each case is a variant with six steps, so practice, real jobs, mastery and
  reports work as for every simulator. The answers stay on the server; learners get the seed.
- **"New logs" in practice:** a fresh seed and attack, played on the spot and never reported. Practice never runs
  out, at no AI cost.
- **Six jobs** for PM-02, with 4 cases each and outcomes on the practical activities: failed logins, website
  attack, noisy firewall, refund email, mixed shift, and "after the break-in". Loaded on deploy and not marked as
  expert-reviewed.
- **CI proves every stored case:** the engine works out the answers again from the seed and they must match
  (`UPDATE_SOC=1` writes them). The engine checks itself too: the same seed gives the same logs, and nothing before
  the first line is harmful.
- **On the phone:** coding, Git and log investigations show "open it in the web app on a computer or tablet"
  instead of a broken view.

**Gaps we fill and best recommendations**
| Gap against the leaders | Recommendation | Status |
|---|---|---|
| Fixed labs run out and answers leak | Engine-made logs per seed; "New logs" in practice | P4-1 |
| Answers written by hand can be wrong | Answers worked out by the engine and proven in CI | P4-1 |
| Only multiple choice about logs | Real logs: filter, search, click, confirm | P4-1 |
| The response and the write-up are not practised | Response choice and incident note in every job | P4-1 |
| An AI story per case | AI writes the ticket and story around engine-made logs, proven like coding jobs | Proposed (P4 follow-up) |
| Phone-sized log work | A compact phone layout for the log desk | Proposed |

## P4-2: Technopreneur, business numbers
**What the leaders do**
- **Business simulations (Capsim, Cesim, Marketplace):** rich team games with many decisions. They are expensive,
  run for weeks, and are built for university settings and corporate markets, not township micro-enterprises.
- **Spreadsheet templates (SEDA, bank start-up kits):** useful forms, but nothing checks the learner's sums or
  explains the break-even.
- **Course platforms:** worked examples with one fixed business; once solved, there is nothing new.

**Their weaknesses for us:** learners rarely practise the numbers the curriculum asks for (capital needs, initial
budget, profit potential, worst case, break-even: PM-01 PS03 and PM-03 PS03) on businesses like the ones they will
start. There is no fresh practice, and no honest "rethink the idea" outcome.

**Built**
- **Business engine** (`web/src/sim/biz/engine.ts`): from a seed, a township business (car wash, spaza, hair
  salon, food stall or phone repair stand) in a real township, with:
  - the price, the cost of each sale and the expected sales;
  - three monthly fixed costs and four start-up items, all in whole rands;
  - a mix of comfortable, tight and not-viable cases.

  It works out the fixed costs, the contribution per sale, the break-even (rounded up), the worst-case profit (sales
  at 70%, rounded down, with integer arithmetic), the capital needed, and the advice: start, start with changes, or
  rethink.
- **Business desk player:**
  - the case card (sales, fixed costs, start-up items);
  - the questions step by step, with rands read the way people type them ("R 12 500" is 12500);
  - advice from three choices;
  - a note to the owner (for the assessor);
  - hints in practice, and "New business" for unlimited fresh cases with no AI.
- **Six jobs** (capital and costs, profit potential, break-even, worst case, initial budget, viability), with 4
  cases each. Outcomes are on PM-01 and PM-03 practical activities. Loaded on deploy; not marked as expert-reviewed.
- **CI proves every stored case:** the answers are worked out again from the seed (`UPDATE_BIZ=1` writes them). The
  engine's sums are checked on 200 seeds, and all three kinds of advice must come up.

**Gaps we fill and best recommendations**
| Gap against the leaders | Recommendation | Status |
|---|---|---|
| No township-scale numbers practice | Engine-made township businesses, the curriculum's sums | P4-2 |
| Nothing checks the sums | Answers worked out by the engine, proven in CI | P4-2 |
| Practice runs out | "New business" in practice | P4-2 |
| Honest advice not practised | Start / change / rethink, with a note to the owner | P4-2 |
| AI customers with new personalities | Roleplay pitches to an AI banker or mentor using the case numbers | Proposed (P4 follow-up) |

# Sprint U2-4: Technical Support simulator catalogue (spec, for approval)

**Why (Srini, 15 Dec 2026):** "Muzi is more interested in this programme because it involves computers, networking,
IT and all. We need as many detailed, different simulators as possible, from fixing issues to debugging to building a
new network and others."

**Today:** a 3D PC bench, laptop bench, network corner and server room (hardware jobs: parts, cables, POST beeps),
plus the call-centre desk. Each simulator is a hand-written scenario. A family has 3–6 of them, so a keen learner
sees them all within a week.

## What the leaders do

| Leader | Strength | Weakness for our learners and providers |
|---|---|---|
| Cisco Packet Tracer | Real network builder: devices, cables, IP, routing, ping | Desktop install, steep, no guidance or marking for beginners, no SA or QCTO alignment, no phone |
| TestOut LabSim / CompTIA CertMaster Labs (A+, Network+) | Many realistic Windows and hardware labs, graded | Fixed labs that learners memorise; USD pricing; English only; heavy desktop browser |
| Boson NetSim | Deep router and switch command line | Cisco exam focus; no help desk, no customer, no hardware |
| Help-desk trainers (e.g. ITIL sims) | Tickets, SLAs, priorities | Text only; no hands-on fix behind the ticket |

## Our approach: generators, not hand-written scenarios

Like the security log desk (P4-1), each new simulator is an **engine** that makes a fresh, proven case from a
seed: same seed, same case on every device; the answers are computed, never written by hand or AI. Every engine
has **levels L1–L4** (more symptoms, red herrings, less time, fewer hints), so guided, practice and real job are
always different cases and the 3-day new challenge is always harder (U2-1).

## The new simulators (U2-4)

| # | Simulator | What the learner does | Unit standards |
|---|---|---|---|
| 1 | **Command-line troubleshooter** | A Windows command prompt on a user's PC with a seeded fault (no IP / APIPA, wrong gateway, DNS down, cable unplugged, IP clash, Wi-Fi on the wrong network). Runs `ipconfig`, `ping`, `tracert`, `nslookup`, `ipconfig /release /renew`, `netsh` and finds and fixes the fault. | 14913, 14942, 14937, 14919, 14938 |
| 2 | **Network builder** | Drag a router, switch, access point, PCs, printer and cables onto a small office floor plan; set IP addresses, mask, gateway and DHCP; test with ping. L1: 3 PCs and a switch. L4: two departments, a printer, Wi-Fi guests kept apart, and a fault to find in a network someone else built. | 14953, 14913, 14942, 14931 |
| 3 | **Windows fix-it desk** | A Windows-style desktop with Device Manager, Event Viewer, Services, Task Manager, Disk Management and Printers. Seeded faults: missing driver, printer spooler stopped, disk full, start-up program slowing the PC, malware process, service set to manual. | 14919, 14938, 14945, 14921 |
| 4 | **Help-desk shift** | A queue of tickets with an SLA timer per priority. Log, prioritise, ask the user the right questions (AI customer, already built), escalate or fix (opens simulators 1–3 for the hands-on part), close with a clear note. | 10313, 252210, 14919, 14927, 119462 |
| 5 | **PC build and upgrade** (3D bench, existing) | New seeded jobs: build from parts for a budget and use case, RAM and SSD upgrade, compatibility traps (wrong RAM type, PSU too small), POST beep diagnosis. | 14939, 14921, 14917, 114636 |
| 6 | **Preventive maintenance and safety** (3D, existing) | Seeded checklists: ESD, dust and cooling, cable hazards, fire class for an electrical fire, backup before work. Critical mistakes fail the job. | 114636 |

Each one is marked on the same criteria as the real job card (safety, the fix, order of steps, the customer, time)
and logs every attempt for the training provider's reports (U3-2).

## Gaps we fill and best recommendations

| Gap against the leaders | Recommendation | When |
|---|---|---|
| Fixed labs get memorised | Seeded engines with L1–L4: endless different cases, answers proven by the engine | U2-4 (this sprint) |
| Network builders are desktop-only and expert-level | Touch-friendly floor-plan builder with guided L1 and a "find the fault in someone else's network" L4 | U2-4 |
| Labs have no customer | Help-desk shift links the ticket, the customer conversation and the hands-on fix in one job, with SLA timers | U2-4 |
| No local context | South African offices (a school lab, a clinic, a bank branch, a taxi-rank shop), rand budgets, load-shedding faults | U2-4 |
| English only | All on-screen text in en, zu, xh, af (commands stay as Windows shows them) | U2-4 |
| No proof for the provider | Every attempt logged with case seed, level, time, marks per criterion and replay | U2-4 logs; reports U3-2 |
| Phones with little data | Engines are small (no 3D), work offline once loaded, under 25 KB per screen | U2-4 |

Proposed for later: Linux terminal and basic server admin (System Support); router command line (Cisco-style) for
Data Communications electives; printer and copier 3D bench (US 14941, 14945).

## Sub-sprints

| Sub-sprint | Scope |
|---|---|
| U2-4a | Engine kit (seed, levels, criteria, attempt log) + **command-line troubleshooter** |
| U2-4b | **Network builder** |
| U2-4c | **Windows fix-it desk** |
| U2-4d | **Help-desk shift** (tickets, SLA, links to a, b, c) |
| U2-4e | New seeded jobs on the 3D PC bench + maintenance and safety; link every engine to its unit standards so each topic gets guided, practice and real job from them |

Each is its own pull request, merged only when all checks pass, with a status update after each.

## U2-4a report: engine kit and the command-line troubleshooter (16 Dec 2026)

- **Engine** (`web/src/sim/net/engine.ts`): from a seed, a South African office (company, town, 10.0.x.0/24 network,
  gateway, DNS and file server, printer, staff and guest Wi-Fi) and a user's PC with one of six faults: cable
  unplugged, no DHCP address (169.254), wrong default gateway, wrong DNS server, IP clash with the printer, guest
  Wi-Fi. A Windows command prompt that answers like the real one: `ipconfig` and `/all`, `/release`, `/renew`,
  `/flushdns`, `ping`, `nslookup`, `tracert`, `arp -a`, `netsh wlan show interfaces`, `netsh wlan connect`,
  `netsh interface ip set address|dns … dhcp|static`, `help`, `hostname`; unknown commands get Windows' own
  "is not recognized" line. The PC panel has the physical fix (plug the cable in) and quick commands.
- **Steps** (five per case): the fault, the command that showed it (any of the right ones), fix it (ticked by the
  engine when the PC is healthy), prove it (ping the file server and a website by name, after the fix only), and a
  ticket note in the learner's own words. Practice has hints and "New fault": a fresh seed on the spot, not saved.
- **Proof in CI** (`net-cases.test.ts`): every fault on several seeds starts broken, shows with its evidence
  commands, and the usual fix makes it healthy; every stored case's answers are recomputed from its seed.
- **Six jobs** (`api/database/data/net`, family "Network troubleshooting (command prompt)"), loaded on deploy into
  Technical Support: L1 no network at all (cable, DHCP), L2 internet down (gateway), L2 names don't resolve (DNS),
  L3 connection keeps dropping (IP clash), L3 laptop can't see the shared drive (Wi-Fi), L4 any of the six against
  the clock. Each job has 4–12 cases, so a learner meets a different office and fault each run. Linked to TS-4.2,
  TS-4.1, TS-4.4, TS-6.1 and TS-1.3 (the crosswalk carries them onto the new unit-standard outcomes).
- **Server:** `ScenarioContent::cleanNet` builds the same steps; the answers stay on the server; the phone app opens
  it in the web app (like the log desk), where it fits the screen.

## U2-4b report: the network builder (16 Dec 2026)

- **Engine** (`web/src/sim/netbuild/engine.ts`): from a kind (build or fix), a level and a seed, a South African
  office by room: the router on the fibre line, one or two switches, PCs, a printer, a file server (L2+), a Wi-Fi
  access point with a staff laptop and a visitor's phone (L3+). It works out what a technician checks: what is
  plugged into what, who gets which address (DHCP leases from the router's range, or fixed), and what reaches what
  (the internet, the office, guests kept apart), and refuses impossible cables (PC to PC, a laptop on a cable, a
  second cable into a PC, no free port).
- **What the office needs** (checked live, ticked on screen): every PC and laptop reaches the internet; printer and
  server on fixed addresses outside the DHCP range with the router as gateway; no address used twice; no loop
  between switches; staff laptops on the staff Wi-Fi; guests reach the internet but not the office.
- **Build jobs:** cable the office (tap a device, "Cable from here", tap where it plugs in; unplug from the list),
  give everyone an address (router DHCP and range, fixed addresses, Wi-Fi), test with ping from a PC, hand over.
- **Fix jobs:** a network someone else built with one fault (a switch not uplinked, DHCP off, the printer's address
  inside the DHCP range, a loop, guests reaching the office, a wrong gateway on the server): name it, fix it, test
  it, hand over.
- **Six jobs** (family "Network building"): L1 small office, L2 with a file server, L3 two rooms and Wi-Fi, L3 fix,
  L4 the hard faults, L4 a full branch against the clock. 4–6 cases each; all proven in CI (`netbuild-cases.test.ts`).
- Touch first (no dragging), so it works on a phone screen in the browser; the phone app opens it in the web app.

**Note for U2-4c:** the languages' "play" text part is at 13.1 of 15 KB. The next desks get their own text part,
loaded with the desk.

## U2-4c report: the Windows fix-it desk (16 Dec 2026)

- **Text part first:** the desks' words moved to a new "sims" language part (prefix `tsd.`), loaded only when a
  Technical Support desk opens (2.0 KB a language). The play part went back down to about 12 KB.
- **Engine** (`web/src/sim/win/engine.ts`): from a fault and a seed, a user's Windows PC at a South African office
  with one of six faults: a device with no driver (code 28), the Print Spooler stopped, C: almost full, too many
  heavy start-up programs, a malicious program (an `svch0st.exe`-style look-alike running from AppData), or a service
  the user needs set to Disabled (Windows Update, Windows Audio, DHCP Client). It knows which tools show each fault.
- **The desk** (`WinDesk.tsx`): Device Manager (search automatically, or browse the file server, as offices do for
  printer drivers), Services (start, stop, start-up type), Task Manager (processes by CPU, start-up apps by impact),
  Storage with Disk Cleanup, Event Viewer (the errors a technician reads first) and Windows Security (scan,
  quarantine). Every action answers in one line, like Windows does.
- **Safety is marked:** ending a Windows system process, deleting the user's Documents, or switching off the
  antivirus is a critical mistake on the fix step: it fails a real job even if the PC ends up working. Half fixes are
  caught too (ending the malware without quarantining it; starting a disabled service).
- **Steps** (five per case): the fault, the tool that showed it, fix it safely (ticked by the engine), check it for
  the user (print a test page, restart and time it, scan again…), and the ticket note.
- **Seven jobs** (`api/database/data/win`, family "Windows fix-it"): L1 a device stopped working, L1 nobody can print,
  L2 out of space, L2 slow start-up, L3 a service switched off, L3 slow and acting strangely (malware), L4 any of the
  six against the clock. Linked to TS-3.1, TS-3.2, TS-3.3, TS-4.1, TS-3.4, TS-1.4 and TS-6.1. All proven in CI
  (`win-cases.test.ts`): every PC starts broken, the expert fix heals it with no harm, stored answers are recomputed.

### Gaps we fill and best recommendations

- *Gap (leaders such as TestOut/CompTIA labs):* scripted, one fault per lab, the same every time. **Ours:** a new PC
  and fault per seed, a never-repeat pick, and practice "New fault" on the spot (in this sprint).
- *Gap:* labs rarely mark unsafe actions. **Ours:** dangerous moves are critical mistakes (in this sprint).
- *Recommended later:* Windows messages are in English (as on the office PCs learners will use); the desk's labels
  are in all four languages. Proposed for U2-4d: the help-desk shift links these PCs to tickets, so a learner moves
  from a ticket to the right desk with a service-level timer running.

## U2-4d report: the help-desk shift (16 Dec 2026)

- **Engine** (`web/src/sim/shift/engine.ts`): from a level and a seed, a morning queue at an office IT help desk:
  three tickets (L1) to six (L4), by phone, email, walk-in or portal. Each ticket says who is affected (impact) and
  by when (urgency); the priority comes from the impact × urgency matrix, and each priority has a service level
  (P1 30 min, P2 1 hour, P3 2 hours, P4 4 hours). Every shift has a priority 1 ticket; no fault appears twice.
  Behind every ticket is a real fault for a desk: the command prompt and Windows from L1, the network builder from L3.
- **The shift** (`ShiftDesk.tsx`): set each ticket's priority, choose the first ticket, then work the queue in order.
  "Open T-1043" opens that ticket's own desk inside the shift (the same desks and checks as their own jobs); fixed
  there, the ticket closes with the user's reply. Shift time runs four times faster than the clock, and each ticket
  shows its time left: a ticket fixed after its service level counts a mistake. Then the shift handover note.
- **Customer lines are written by the engine:** no AI, so nothing about the learner leaves the PC, and it works
  without keys (the AI customer remains for the phone-call conversations).
- **Four jobs** (family "Help-desk shift", `api/database/data/shift`): L1 a quiet morning, L2 a busy morning, L3 a
  network outage, L4 month-end. Linked to TS-1.2, TS-1.3, TS-1.1 and TS-6.4. CI (`shift-cases.test.ts`) recomputes
  every stored priority and order, and checks that every ticket's desk starts broken.

### Gaps we fill and best recommendations

- *Gap (leaders' help-desk sims, e.g. ticket-handling e-learning):* tickets are read and answered, never fixed.
  **Ours:** each ticket is fixed hands-on at its real desk, inside one shift clock (in this sprint).
- *Gap:* service levels are taught as theory. **Ours:** each ticket counts down, and late fixes cost marks (in this sprint).
- *Recommended later:* escalation (TS-1.4) as a choice on tickets the desk can't fix; a provider report of each
  learner's priorities right and service levels met per shift (with U3-2 reports).

## U2-4e report: links to the unit standards, and the workshop safety walk (16 Dec 2026)

- **Content links itself to an imported pack, without an AI key.** `CrosswalkMaps` holds the links MCS drew from
  the outcomes the simulators were written for (TS-1.1 to TS-6.4) to the unit standards of the Technical Support pack
  (for example TS-4.2 ping/ipconfig → US 14942 and 14913; TS-2.3/2.4 → US 114636 safety and maintenance; TS-1.2
  service levels → US 10313 and 14919). At launch ("Import, build and publish"), these are applied first and marked
  **"Linked by MCS · awaiting expert"**: nobody is recorded as having confirmed them, an expert confirms or removes each
  in the crosswalk, and Confirm all includes them. A link reaches every outcome of the unit standard (US n, or its
  sessions US n-SO k). The AI then proposes links for what is left; with no AI key the launch no longer stops there:
  it notes "add the AI key to propose them" and carries on. So every topic of the pack gets its guided run, practice
  and real job from the simulators on day one.
- **Workshop safety walk and preventive maintenance** (new desk, `web/src/sim/safety`), for US 114636 and TS-2.3/2.4:
  - From a level and a seed, a repair workshop (in a South African town) as places and things: 3 (L1) to 6 (L4)
    hazards from 13 (frayed cable, swollen battery, drink by an open power supply, chained multiplugs, no antistatic
    mat, blocked fire exit, expired extinguisher, drives left in e-waste, cables across the walkway, a live open PC,
    toner spill, unattended soldering iron, heavy items stored high) among things that are fine.
  - Steps: tap every hazard (tapping something fine is a mistake); make each safe (each has one right action; a
    dangerous choice is a critical mistake and fails a real job, a weak one just asks again); do a maintenance job by
    tapping its steps in order (dust clean-out, laser printer clean, thermal paste); sign the log.
  - Four jobs (family "Workshop safety and maintenance", TSF-01 to TSF-04, six workshops each). CI
    (`safety-cases.test.ts`) plays every stored workshop right with no harm.

### Gaps we fill and best recommendations

- *Gap:* leaders teach safety with slides and a quiz. **Ours:** a workshop to walk, with real consequences for a
  dangerous choice (in this sprint).
- *Gap:* new programmes need an AI key and an expert before content counts. **Ours:** the MCS map links content at
  once, honestly labelled, while experts confirm (in this sprint).
- *Proposed later:* the hazard and procedure texts are in English for now (the desk's labels are in all four
  languages); translate them with the next language pass. More 3D bench work (a seeded POST/beep-code diagnosis before
  the 3D repair) needs new 3D parts, and is proposed after the learner home (U1-3).

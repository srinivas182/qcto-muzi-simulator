# Sprint C4 — the network corner, cinematic

Part of `programme-technical-support.md` (approved 12 Dec 2026).

## Leaders, and their weaknesses

- **Cisco Packet Tracer:**
  - Strengths: deep and accurate.
  - Weaknesses: a desktop install, logical diagrams rather than an office, and it skips the everyday support work
    (a printer, a meeting room router, a dead wall point).
- **TestOut Network Pro:**
  - Strengths: realistic configuration screens.
  - Weaknesses: desktop browser only; no fault in the building itself (a wall point that was never patched).

## What we build

1. **A new 3D scene, "Office network corner":**
   - the IT laptop (MCS AI model), whose screen shows the router's admin page, Wi-Fi tests and printer settings;
   - the office router and switch (bought models);
   - a two-port wall point (D14-A, D14-B), a blue patch cable and a cable tester;
   - the new office printer (MCS AI model) with its own status display and power button.

   The scene downloads 929 KB on the Detailed and Cinematic looks.
2. **TS-S30 "Put the new printer on the network"**, with two causes: the wall point is live, or it was never patched in
   the comms room. The learner tests with the cable tester, uses D14-B and reports D14-A to the network team with
   evidence. Then: a fixed address from the IT plan, the approved driver, a test page, and label and register
   (TS-4.1, TS-4.4, TS-2.1).
3. **TS-S31 "Wi-Fi for the meeting room"**, with two causes: good signal, or a weak one because the router sits low
   behind a metal cabinet. The learner changes the factory admin password, sets WPA2/WPA3, adds an isolated guest
   network, tests from the far end of the room, fixes the placement and channel, and records it
   (TS-4.1, TS-4.2, TS-4.3, TS-1.3).
4. **Each 3D scene's definition now loads on its own**, so the 3D view's code stays small however many scenes we add.
   The largest lazy file went from 25.6 KB to 14.9 KB.

## Gaps we fill and best recommendations

| Gap | Recommendation | When |
|---|---|---|
| Network practice is diagrams, not a real office | A 3D office corner with real devices and the screens that configure them | **This sprint** |
| No faults in the building itself | A dead wall point found with a cable tester and reported with evidence | **This sprint** |
| Security skipped in setup labs | Factory password, WPA2/WPA3 and an isolated guest network are graded steps | **This sprint** |
| "Works next to the router" testing | The Wi-Fi test is taken from where people sit | **This sprint** |
| The server room's switch is code-drawn | Keep: it is a 1U rack switch; the bought desktop switch stands in the office corner | — |
| Typing the router settings | Type steps on the admin page (SSID, address) once the desk kit supports them in 3D | Later |

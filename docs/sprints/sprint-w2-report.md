# Sprint W2 report: workshop sounds and South African voices

**Status:** built and merged (W2.1 #76, W2.2 #77, W2.3 #78, W2.4 #79). The listening check needs a person: see "Waiting on Srini" below.

## What learners get
- **Workshop sounds**, all made in code with no audio files to download:
  - the click of a power button, the snap of a connector, the ratchet of a screwdriver;
  - the hum of a running PC, the crackle of a short and the hiss of a swollen battery;
  - a chime when something is right, and a short buzz on Android after a mistake.
  - Sound is off until the first tap, quiet in class mode, and has its own switch.
- **Natural South African voices**: Azure for English, Afrikaans and isiZulu; ReadSpeaker for isiXhosa.
  - Each sentence is made once and reused by every learner, so the cost does not grow with learners.
  - Without a key, the device's own voice reads instead.
- **Voiced customers.** Nomsa at the counter and the caller on the service desk speak their lines in their own voices. A call rings first and sounds like a phone line.
- **Read to me** (W2.4) reads a lesson block by block with the current block highlighted, or from any block. Test questions are read one by one, each choice separately. In the app this works offline, because the voices come with the offline pack.
- **Data saver.** The device voice is used when it speaks the language. Most phones have no isiZulu or isiXhosa voice, so there the natural clips still play and the learner always hears something.

## Numbers
| Measure | Result |
|---|---|
| First load (web shell) | 156.6 KB of 170 KB |
| Sound kit | in the simulator's lazy files; 0 KB in the first load |
| Voiced text in the demo today | 101 clips, 5,525 characters (English) |
| Estimated characters to voice all 13 programmes in 4 languages | about 3.5 million, **once** (about 20 lessons and 10 simulators per programme) |
| Cost of that | Azure's free tier covers 0.5 million characters a month. At list neural prices the rest is roughly US$50 one-off; confirm on your account. ReadSpeaker isiXhosa is priced per contract |
| Tests | API 317, web 177, mobile 49 |

## Gaps we fill and best recommendations
| Gap | What we did or recommend | When |
|---|---|---|
| Leaders use US or UK voices, or none, and charge for voice-over per language | Four SA languages, made once per sentence, with a per-language pronunciation list in HQ | **Done in W2** |
| Read-aloud needs data | Voices travel with the offline pack | **Done in W2.4** |
| Words highlighted while read, to help weaker readers | Highlight the sentence being read, not only the block | Proposed for **W3** |
| Learners speak their reply | Speech to text in the four languages, for calls and the counter | **W5** (as agreed) |
| isiXhosa voices sound older (ReadSpeaker uses CSIR/Qfrency voices) | If Muzi's isiXhosa speakers find them weak, record the key customer lines with a voice actor | Decide after the listening check |
| Mispronounced names and terms | The HQ pronunciation list per language. Collect a starter list from Muzi's SMEs (names, IMEI, LiPo and similar) | When Srini gets the SME list |

## Waiting on Srini
1. Save the **Azure Speech key and region** and the **ReadSpeaker key** in HQ → Settings → Voices, on the server. Never send them in chat.
2. Run `php artisan speech:make` once on the server to voice what was already published.
3. **Listen in all four languages on a real phone** (the A05s/A15), and note any word to add to the pronunciation list.

## Next
**Sprint C1: a "wow" simulator for every programme** (`docs/sprints/sprint-c1.md`), then W3.

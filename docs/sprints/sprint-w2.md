# Sprint W2: Sound and voice

Status: **approved 30 Nov 2026** (Srini will set up Azure Speech and ReadSpeaker and save the keys in HQ Settings) · Owner: Mayura Consultancy Services

## Goal
The simulators should **sound** like real work, and every learner should hear their own language spoken naturally, in a South African voice, on any phone.

1. **Workshop sounds** in every 3D scene, made in code (no download): the click of a connector, the hum of the heat pad, a screwdriver, sparks, the hiss of smoke, a warning beep, a success chime.
2. **Voiced customers** in the counter and call simulators, so Nomsa and Lerato are heard, not only read. The call sounds like a phone line.
3. **Natural read-aloud** for lessons and simulator instructions in English, Afrikaans, isiZulu and isiXhosa.

Decisions already made (29 Nov 2026): **Azure Speech** for English, Afrikaans and isiZulu; **ReadSpeaker** for isiXhosa.

## Where we start
- **Read-aloud uses the phone's own voices** (the browser's `speechSynthesis`), in the simulators and in tests. Most budget Android phones have no isiZulu or isiXhosa voice, so those learners get **silence or an English accent reading isiZulu**. A demo on a laptop sounds robotic.
- **No sound at all** in the 3D scenes or talk simulators.
- **Talk simulators** (counter, call) show the customer's line as text only.

## What the leaders do, and where they fall short
| Leader | What they do well | Weakness for our learners |
|---|---|---|
| **Labster**, **Interplay Learning** | Professional voice-over narration and equipment sounds | Recorded voice-over in a few languages, mostly English; no South African languages |
| **Talespin**, **Mursion** (soft-skills simulation) | Voiced, emotional virtual customers (Mursion uses live actors) | Expensive per session; English-first; VR or scheduled sessions |
| **Duolingo-style apps** | Short, natural audio clips, cached for offline | Not workplace training |
| **Most SA LMSs** | Read-aloud through the device | Device voices: robotic, often missing for isiZulu and isiXhosa |

## Our approach
- **Real voices for all four languages, pre-made once.** Azure has South African neural voices for English (Leah, Luke), Afrikaans (Adri, Willem) and isiZulu (Thando, Themba). ReadSpeaker has two isiXhosa voices (Zoleka, Vuyo).
- **Made once, not per learner.** Audio is made when content is **published**, stored on our server and cached on the phone, so a thousand learners cost the same as one. Azure's free tier is 0.5 million characters a month; batch 1 of a programme is roughly 50,000–100,000 characters per language, so early content fits inside it.
- **Small and offline-friendly.** Opus audio at 24 kbit/s, about 3 KB per second of speech. It comes with the offline packs, and is fetched only when played if data saver is on.
- **The device voice stays as a fallback,** so nothing breaks while audio is being made or if a key isn't set.

## Gaps we fill and best recommendations
| Gap | Our answer | When |
|---|---|---|
| isiZulu and isiXhosa learners have no voice on their phones | Real SA voices in all four languages, made on our server | **In this sprint** |
| Silent simulators feel like a quiz, not a workshop | Workshop sounds for every action and every mistake, made in code: no download, under 6 KB | **In this sprint** |
| Customer roleplay is text only | Every customer line voiced, a man or woman to fit the character; the call scene sounds like a phone line | **In this sprint** |
| Mistakes are easy to ignore | A warning sound and, on Android, a short buzz on a wrong move; a bigger one on a safety mistake | **In this sprint** |
| Voice-over costs a fortune per language (leaders record actors) | Text to speech made once per published version; changing a sentence remakes only that clip | **In this sprint** |
| Sound must never annoy in a classroom | Sound and voice switches that are remembered; quiet by default in class mode; nothing plays before the learner taps | **In this sprint** |
| Pronunciation of SA names and terms (Nomsa, Thembalethu, IMEI) | A per-language pronunciation list in HQ, applied to every clip | **In this sprint** (list), the **SME language review** listens in Sprint 12 |
| Words highlighted as they are read | Helps weaker readers follow | Proposed for W3 |
| The learner speaks the reply (speech to text, in four languages) | The real skill at a counter or on a call | **W5** (as agreed) |
| An SA presenter avatar for lesson intros | | **W4** (as agreed) |

## Sub-sprints
| # | What | Done when |
|---|---|---|
| **W2.1** | **Workshop sounds**, made in code with Web Audio:<ul><li>a small sound kit (click, snap, hum, ratchet, crackle, hiss, beep, chime, phone ring);</li><li>each scene's props name the sound for a change;</li><li>each effect has its sound;</li><li>a buzz on mistakes (Android);</li><li>a sound switch, remembered; no sound before the first tap; quiet in class mode.</li></ul> | Every 3D scene and effect has sound; the engine budget holds (+6 KB at most); tests for the sound choices |
| **W2.2** | **The speech service:**<ul><li>Azure and ReadSpeaker clients behind one interface;</li><li>**keys in HQ Settings, stored encrypted and write-only** (like the AI key), with a "Test the voice" button;</li><li>clips cached by text and voice, so the same sentence is never paid for twice;</li><li>a queued job makes the audio when a lesson or scenario is published, and only for changed text;</li><li>a pronunciation list per language.</li></ul> | Clips made with fakes in tests; no key means the device voice, with no error; costs shown in HQ (characters this month) |
| **W2.3** | **Voiced customers:**<ul><li>talk scenarios get a voice per character (gender, language);</li><li>the customer's line plays when it appears;</li><li>the call scene adds a phone-line filter and the ring.</li></ul> | Counter and call scenarios play voiced; the browser journey checks the audio element |
| **W2.4** | **Natural read-aloud** for lessons, simulator instructions and test questions, from the made clips, with the device voice as fallback. Offline packs include the audio | The read-aloud uses the clip when there is one; the offline app plays it without a network |
| **W2.5** | **Check and report:**<ul><li>listen to every language on a real phone;</li><li>the cost so far;</li><li>the W2 report with gaps and recommendations.</li></ul> | The report has the real numbers |

## Budgets and non-negotiables
- **Shell budget unchanged.** The sound kit lives in the simulator's own lazy files, and audio is never in the first load.
- **Keys:** stored encrypted, write-only, never in chat or in the repository. The same rules as the Anthropic key.
- **POPIA:** only content text is sent to the voice services, never a learner's name, answers or personal data. Typed replies are not voiced in W2.
- **Accessibility:** captions are always shown (the text stays on screen), sound is never the only signal, and sound and voice switch off separately.
- **Locked footer**, RLS and `/api/v1` are unaffected.

## What Srini needs to provide
1. **An Azure Speech resource** (South Africa North region if possible), and its key and region typed into HQ Settings on the server. Never send them in chat.
2. **A ReadSpeaker account** with speechCloud API access for isiXhosa (a trial is enough to start), and its key, also in HQ Settings.
3. **Optional:** a short list of names and terms the voices must say right (from Muzi's SMEs).

Without the keys, W2.1 (sounds) and everything else still work; the voices fall back to the device until the keys are in.

## Honest limits
- **I can't hear the result.** I'll check that clips are made, correct and the right length; a person must listen for pronunciation, in W2.5 and in the Sprint 12 language review.
- **ReadSpeaker's isiXhosa voices are an older (CSIR/Qfrency) technology.** They will sound less natural than Azure's isiZulu. If Muzi's isiXhosa speakers find them weak, the fallback is recorded voice-over for the key lines.
- **Prices:** Azure's free tier is 0.5 million characters a month. The paid price per million characters and ReadSpeaker's price need confirming on your accounts; HQ will show the characters used.

## Proposed order inside W2
W2.1 → W2.2 → W2.3 → W2.4 → W2.5, each as its own PR merged on green CI, with an update after each. W2.1 needs no keys, so it can start straight away.

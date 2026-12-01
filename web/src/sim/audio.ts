/**
 * Workshop sounds, made in code with Web Audio (Sprint W2.1): nothing to download, a few hundred bytes each.
 *
 * The audio context starts on the learner's first tap (browsers allow sound only after a tap), and is shared.
 * Every sound is short and quiet; a master volume keeps them below speech.
 */
export type SoundName =
  | 'tick' | 'click' | 'snap' | 'pick' | 'place' | 'ratchet' | 'hum' | 'whoosh'
  | 'crackle' | 'static' | 'hiss' | 'beep' | 'thud' | 'chime' | 'fail' | 'boot';

let ctx: AudioContext | null = null;
let master: GainNode | null = null;

function audio(): { ac: AudioContext; out: GainNode } | null {
  if (typeof window === 'undefined' || !('AudioContext' in window)) return null;
  if (!ctx) {
    ctx = new AudioContext();
    master = ctx.createGain();
    master.gain.value = 0.35;
    master.connect(ctx.destination);
  }
  if (ctx.state === 'suspended') void ctx.resume();
  return { ac: ctx, out: master! };
}

/** One tone: a frequency (gliding to `to`), a wave shape, a quick attack and a decay. */
function tone(ac: AudioContext, out: AudioNode, at: number, freq: number, dur: number, o: { type?: OscillatorType; gain?: number; to?: number } = {}) {
  const osc = ac.createOscillator();
  const g = ac.createGain();
  osc.type = o.type ?? 'sine';
  osc.frequency.setValueAtTime(freq, at);
  if (o.to) osc.frequency.exponentialRampToValueAtTime(o.to, at + dur);
  g.gain.setValueAtTime(0.0001, at);
  g.gain.exponentialRampToValueAtTime(o.gain ?? 0.5, at + Math.min(0.01, dur / 4));
  g.gain.exponentialRampToValueAtTime(0.0001, at + dur);
  osc.connect(g).connect(out);
  osc.start(at);
  osc.stop(at + dur + 0.02);
}

/** A burst of noise through a filter: clicks, hiss, crackle. */
function noise(ac: AudioContext, out: AudioNode, at: number, dur: number, o: { filter?: BiquadFilterType; freq?: number; q?: number; gain?: number } = {}) {
  const n = Math.max(1, Math.floor(ac.sampleRate * dur));
  const buf = ac.createBuffer(1, n, ac.sampleRate);
  const data = buf.getChannelData(0);
  for (let i = 0; i < n; i++) data[i] = Math.random() * 2 - 1;
  const src = ac.createBufferSource();
  src.buffer = buf;
  const f = ac.createBiquadFilter();
  f.type = o.filter ?? 'highpass';
  f.frequency.value = o.freq ?? 2000;
  f.Q.value = o.q ?? 0.7;
  const g = ac.createGain();
  g.gain.setValueAtTime(o.gain ?? 0.4, at);
  g.gain.exponentialRampToValueAtTime(0.0001, at + dur);
  src.connect(f).connect(g).connect(out);
  src.start(at);
}

const RECIPES: Record<SoundName, (ac: AudioContext, out: AudioNode, t: number) => void> = {
  tick: (ac, out, t) => tone(ac, out, t, 1400, 0.05, { gain: 0.25 }),
  click: (ac, out, t) => { noise(ac, out, t, 0.02, { freq: 3000, gain: 0.5 }); tone(ac, out, t, 2200, 0.03, { gain: 0.2 }); },
  snap: (ac, out, t) => { noise(ac, out, t, 0.015, { freq: 2500, gain: 0.6 }); noise(ac, out, t + 0.035, 0.02, { freq: 1800, gain: 0.5 }); },
  pick: (ac, out, t) => tone(ac, out, t, 420, 0.09, { to: 640, gain: 0.25 }),
  place: (ac, out, t) => { tone(ac, out, t, 190, 0.12, { to: 120, gain: 0.5 }); noise(ac, out, t, 0.03, { filter: 'lowpass', freq: 900, gain: 0.3 }); },
  ratchet: (ac, out, t) => { for (let i = 0; i < 6; i++) noise(ac, out, t + i * 0.05, 0.012, { freq: 3500, gain: 0.45 }); },
  hum: (ac, out, t) => tone(ac, out, t, 110, 0.9, { type: 'triangle', gain: 0.2 }),
  whoosh: (ac, out, t) => noise(ac, out, t, 0.32, { filter: 'bandpass', freq: 900, q: 1.2, gain: 0.35 }),
  crackle: (ac, out, t) => { for (let i = 0; i < 9; i++) noise(ac, out, t + Math.random() * 0.45, 0.01 + Math.random() * 0.02, { freq: 1500, gain: 0.7 }); },
  static: (ac, out, t) => { for (let i = 0; i < 6; i++) noise(ac, out, t + Math.random() * 0.25, 0.008, { freq: 5000, gain: 0.6 }); },
  hiss: (ac, out, t) => noise(ac, out, t, 1.6, { filter: 'bandpass', freq: 3200, q: 0.6, gain: 0.3 }),
  beep: (ac, out, t) => { tone(ac, out, t, 880, 0.12, { type: 'square', gain: 0.18 }); tone(ac, out, t + 0.18, 880, 0.12, { type: 'square', gain: 0.18 }); },
  thud: (ac, out, t) => tone(ac, out, t, 95, 0.18, { to: 60, gain: 0.6 }),
  chime: (ac, out, t) => { tone(ac, out, t, 660, 0.35, { gain: 0.3 }); tone(ac, out, t + 0.14, 990, 0.5, { gain: 0.3 }); },
  fail: (ac, out, t) => tone(ac, out, t, 330, 0.45, { type: 'triangle', to: 150, gain: 0.35 }),
  boot: (ac, out, t) => { [523, 659, 784].forEach((f, i) => tone(ac, out, t + i * 0.09, f, 0.22, { gain: 0.22 })); },
};

/** Plays sounds now, a little apart so two at once stay clear. Silent where Web Audio isn't available. */
export function play(names: SoundName[]) {
  const a = audio();
  if (!a) return;
  names.forEach((n, i) => RECIPES[n](a.ac, a.out, a.ac.currentTime + 0.01 + i * 0.07));
}

/** A short buzz on phones that support it (Android): longer for a safety mistake. */
export function buzz(serious: boolean) {
  try { navigator.vibrate?.(serious ? [70, 50, 70] : 60); } catch { /* not supported */ }
}

import { lazy, Suspense, useEffect, useReducer, useRef, useState, type ReactNode } from 'react';
import { Bell, BellOff, Box, CheckCircle2, Headset, Crosshair, MicOff, MousePointerClick, Speech, Clock, Hand, Lightbulb, MessageCircleQuestion, Rows3, Square, TriangleAlert, UserRound, Volume2, X } from 'lucide-react';
import { shuffledOrder, simReducer, startRun, touchable, type RoleplayTurn, type ScenarioAudio, type ScenarioContent, type SimAction, type SimMode, type SimState, objectLabel, SCENE_INFO, deskText, guideLine, guideTarget, typedMoves, typedAdvice, glossaryGroup } from '@simuwork/core';
import { Glossed } from './Glossed';
import { Button, cx } from '../ui';
import { dataSaver } from '../../lib/attempts';
import { useI18n } from '../../lib/i18n';
import { canWebGL, canWebGL2 } from '../../lib/webgl';
import { buzz, play, playClip, stopClip } from '../../sim/audio';
import { buzzFor, soundsFor } from '../../sim/sounds';
import { isSlow, onWifi, parseChoice, startQuality, stepDown, type Quality, type QualityChoice } from '../../sim/quality';
import { ReportStep } from './ReportStep';
import { LookPicker, name as lookName, type Look } from './LookPicker';
import { SpeakReply } from './SpeakReply';
import { Talk } from './Talk';

const Scene3D = lazy(() => import('./Scene3D'));
const Desk = lazy(() => import('../../sim/desk/Desk'));
const Workbench = lazy(() => import('../../sim/workbench/Workbench'));
const GitLab = lazy(() => import('../../sim/git/GitLab'));
const LogDesk = lazy(() => import('../../sim/soc/LogDesk'));
const BizDesk = lazy(() => import('../../sim/biz/BizDesk'));
const NetDesk = lazy(() => import('../../sim/net/NetDesk'));
const NetBuildDesk = lazy(() => import('../../sim/netbuild/NetBuildDesk'));
const WinDesk = lazy(() => import('../../sim/win/WinDesk'));
const ShiftDesk = lazy(() => import('../../sim/shift/ShiftDesk'));
const SafetyDesk = lazy(() => import('../../sim/safety/SafetyDesk'));

const now = () => Date.now();
const secondsSince = (t0: number) => Math.max(0, Math.round((now() - t0) / 1000));
const clock = (s: number) => `${Math.floor(Math.abs(s) / 60)}:${String(Math.abs(s) % 60).padStart(2, '0')}`;

// W10 "3D first": a new key, so a list view someone chose before starts again in 3D (they can still switch).
const VIEW_KEY = 'sw.sim.view3d';
const PARTS_KEY = 'sw.sim.parts';
const TIP_KEY = 'sw.sim.tip';
const once = (key: string): boolean => { try { if (localStorage.getItem(key)) return false; localStorage.setItem(key, '1'); return true; } catch { return false; } };
const LOOK_KEY = 'sw.sim.look';
const SOUND_KEY = 'sw.sim.sound';
const VOICE_KEY = 'sw.sim.voice';
/** Natural voices (W2.3): customers speak their lines, unless the learner switched voices off. */
const savedVoice = (): boolean => { try { return localStorage.getItem(VOICE_KEY) !== 'off'; } catch { return true; } };
/** Workshop sounds (W2.1): on unless the learner switched them off. */
const savedSound = (): boolean => { try { return localStorage.getItem(SOUND_KEY) !== 'off'; } catch { return true; } };
/** The learner's 3D look: auto unless they picked one (Sprint W1.1). Detailed is a download, so data saver blocks it. */
const savedLook = (): QualityChoice => { try { return parseChoice(localStorage.getItem(LOOK_KEY)); } catch { return 'auto'; } };
const savedView = (): '3d' | '2d' => {
  try { return localStorage.getItem(VIEW_KEY) === '2d' ? '2d' : '3d'; } catch { return '3d'; }
};

/** Read the instruction aloud (audio first, for learners who prefer to listen). */
const VOICES: Record<string, string> = { en: 'en-ZA', zu: 'zu-ZA', xh: 'xh-ZA', af: 'af-ZA' };
function speak(text: string, locale: string) {
  if (typeof speechSynthesis === 'undefined') return;
  speechSynthesis.cancel();
  const u = new SpeechSynthesisUtterance(text);
  u.lang = VOICES[locale] ?? 'en-ZA';
  speechSynthesis.speak(u);
}

/**
 * One run of a scenario. Every move goes through the shared reducer and is reported to `onMove`, so the
 * attempt is saved on the device as the learner goes; `onDone` fires once the last step is done.
 */
export function SimRunner({ content, mode, customer, variant, coach, roleplay, audio = {}, clockless = false, guided = false, onMove, onDone, onQuit, onStuck, onReport }: {
  content: ScenarioContent; mode: SimMode; customer: string | null;
  /** Natural voice clips per step (W2.3); without them the read-aloud uses the device voice. */
  audio?: ScenarioAudio | [];
  /** The AI coach (practice only). Falls back to the author's hints and "why it matters" when it fails. */
  coach?: (stepId: string, kind: 'why' | 'help', variant: string | null) => Promise<string>;
  /** AI customer roleplay (conversations, provider switch on, online). Rejects when the AI can't answer. */
  roleplay?: (stepId: string, said: string, variant: string | null) => Promise<RoleplayTurn>;
  /** Force a cause (Scenario Studio preview); otherwise one is picked at random. */
  variant?: string | null;
  /** A step could not be done on screen and the learner moved on: report it to HQ. */
  onStuck?: (stepId: string, problem: string) => void;
  /** SC-1: the learner reports a problem with the step they are on (sent to HQ's feedback inbox). */
  onReport?: (stepId: string, text: string) => Promise<void>;
  /** Rush hour (W5.3) shows one shared clock instead of each job's own. */
  clockless?: boolean;
  /** Guided ("Show me how", W8): every step points at what to use, the right answer is marked, and each step says why. */
  guided?: boolean;
  onMove: (s: SimState, seconds: number) => void; onDone: (s: SimState, seconds: number) => void; onQuit: () => void;
}) {
  const { t, tx, locale } = useI18n();
  const started = useRef(now());
  const [s, dispatch] = useReducer((st: SimState, a: SimAction) => simReducer(st, a), content, (c) => (variant === undefined ? startRun(c, mode) : startRun(c, mode, variant)));
  const [view, setView] = useState<'3d' | '2d'>(() => (canWebGL() ? savedView() : '2d'));
  // In 3D the bench is the main thing: the list of parts folds away (W10), and the first time a short tip says how to use it.
  const [parts, setParts] = useState<boolean>(() => { try { return localStorage.getItem(PARTS_KEY) === 'open'; } catch { return false; } });
  const toggleParts = () => setParts((p) => { try { localStorage.setItem(PARTS_KEY, p ? 'closed' : 'open'); } catch { /* this visit only */ } return !p; });
  const [tip, setTip] = useState(false);
  // C3b: the name of the part just tapped, shown briefly on the 3D view, so learners learn what each part is called.
  const [tapped, setTapped] = useState<{ id: string; key: number } | null>(null);
  useEffect(() => {
    if (!tapped) return;
    const h = setTimeout(() => setTapped(null), 1800);
    return () => clearTimeout(h);
  }, [tapped]);
  useEffect(() => {
    if (view !== '3d' || !once(TIP_KEY)) return;
    setTip(true);
    const id = setTimeout(() => setTip(false), 4000);
    return () => clearTimeout(id);
  }, [view]);
  const detailKb = SCENE_INFO[content.scene]?.detail_kb ?? 0;
  const lookFor = (c: QualityChoice): Quality => startQuality(c, { dataSaver: dataSaver.get(), hasModels: detailKb > 0, webgl2: canWebGL2(), wifi: onWifi() });
  const [choice, setChoice] = useState(savedLook);
  const [quality, setQuality] = useState(() => lookFor(choice));
  const [stepped, setStepped] = useState(false);
  const pickLook = (q: Quality) => { setChoice(q); setQuality(lookFor(q)); setStepped(false); try { localStorage.setItem(LOOK_KEY, q); } catch { /* ignore */ } };
  // On auto, a phone that can't keep up with the opening move gets the next simpler look, once per step down.
  // "Look closer" (W1.2): the next tap in 3D zooms to a part; "Back to the bench" returns.
  const [closer, setCloser] = useState(false);
  const [zoomedTo, setZoomedTo] = useState<string | null>(null);
  const [backKey, setBackKey] = useState(0);
  const onFocus = (id: string | null) => { setZoomedTo(id); setCloser(false); };
  // A new look draws a new view, which starts at the whole bench.
  useEffect(() => { setZoomedTo(null); setCloser(false); }, [quality]);
  // C1.1: one place to choose how it looks, with previews: no 3D, or one of the 3D looks.
  const [lookOpen, setLookOpen] = useState(false);
  const currentLook: Look = view === '2d' ? 'none' : quality;
  const looks: Look[] = ['none', 'simple', ...(canWebGL2() ? ['standard' as const, ...(detailKb > 0 ? ['detailed' as const] : []), 'cinematic' as const] : [])];
  const onFrames = (ms: number[]) => { if (choice === 'auto' && quality !== 'simple' && isSlow(ms)) { setQuality(stepDown(quality)); setStepped(true); } };
  const [left, setLeft] = useState(() => (content.job?.minutes ?? 0) * 60);
  const [effect, setEffect] = useState<{ kind: NonNullable<SimState['feedback']>['effect']; key: number } | null>(null);
  const step = s.steps[s.step];
  const reported = useRef(0);
  // Workshop sounds (W2.1): what each move sounds like, from what it changed. A buzz on mistakes (Android).
  const [sound, setSound] = useState(savedSound);
  const last = useRef(s);
  const wrongRef = useRef<HTMLDivElement>(null);
  useEffect(() => {
    if (s.feedback?.kind === 'wrong') wrongRef.current?.scrollIntoView?.({ block: 'center', behavior: 'smooth' });
  }, [s.feedback]);
  useEffect(() => {
    const prev = last.current;
    last.current = s;
    if (!sound || prev === s) return;
    play(soundsFor(prev, s));
    const b = buzzFor(prev, s);
    if (b) buzz(b === 'long');
  }, [s, sound]);
  // Natural voices (W2.3): the customer says each line as it appears; a phone call rings first and sounds like a line.
  const [voice, setVoice] = useState(savedVoice);
  const clips = (Array.isArray(audio) ? {} : audio) as ScenarioAudio;
  const phone = content.scene === 'phone-call';
  // C5: a phone call starts at the agent's desk: the phone rings, and the learner puts on the headset to answer.
  // Rush hour (one clock, calls back to back) goes straight in.
  const gated = phone && !clockless;
  const [answered, setAnswered] = useState(!gated);
  useEffect(() => { if (!answered && sound) play(['ring']); }, [answered, sound]);
  const lineClip = step?.type === 'choose' && step.line ? clips[step.id]?.line ?? null : null;
  useEffect(() => {
    if (!voice || !lineClip || s.done || !answered) return;
    const first = s.step === 0 && s.events.length === 0;
    const ring = first && phone && sound && !gated; // a gated call already rang while the learner reached for the headset
    if (ring) play(['ring']);
    const wait = setTimeout(() => void playClip(lineClip, { phone }), ring ? 1400 : 250);
    return () => { clearTimeout(wait); stopClip(); };
  }, [lineClip, voice, phone, sound, gated, answered, s.done, s.step, s.events.length]);
  useEffect(() => () => stopClip(), []);
  const switchVoice = () => { const on = !voice; setVoice(on); if (!on) stopClip(); try { localStorage.setItem(VOICE_KEY, on ? 'on' : 'off'); } catch { /* this visit only */ } };
  /** The read-aloud button: the natural clip when there is one, else the device's voice. */
  const readAloud = () => { const url = step ? clips[step.id]?.prompt : null; if (url) void playClip(url); else if (step) speak(step.prompt, locale); };
  const switchSound = () => { const on = !sound; setSound(on); try { localStorage.setItem(SOUND_KEY, on ? 'on' : 'off'); } catch { /* this visit only */ } };
  const [answer, setAnswer] = useState<{ step: string; text: string | null } | null>(null);
  const ask = (kind: 'why' | 'help') => {
    if (!step) return;
    dispatch({ type: 'coach', ask: kind, t: secondsSince(started.current) });
    setAnswer({ step: step.id, text: null });
    // Without the AI coach (e.g. the studio preview), answer from the author's hints, then "why it matters".
    const fallback = kind === 'why' ? step.why || step.hints[0] || '' : step.hints.join(' ') || step.why || '';
    (coach ? coach(step.id, kind, s.variant) : Promise.reject(new Error('no coach')))
      .then((text) => text || fallback, () => fallback)
      .then((text) => setAnswer((cur) => (cur?.step === step.id ? { step: step.id, text } : cur)));
  };
  const coachAnswer = answer && step && answer.step === step.id ? answer : null;

  useEffect(() => {
    if (s.events.length === reported.current) return;
    reported.current = s.events.length;
    const seconds = secondsSince(started.current);
    if (s.done) onDone(s, seconds); else onMove(s, seconds);
  }, [s, onMove, onDone]);

  // U1-2: a real job counts down; practice counts up against the target time (no pressure, just the aim).
  const limit = (content.job?.minutes ?? 0) * 60;
  useEffect(() => {
    if (clockless || limit <= 0 || (mode !== 'job' && mode !== 'practice')) return;
    const id = setInterval(() => setLeft(limit - secondsSince(started.current)), 1000);
    return () => clearInterval(id);
  }, [mode, limit, clockless]);
  // U1-2 (Srini, 15 Dec 2026): real jobs are time-bound: at zero the job is handed in as it stands.
  const timedOut = useRef(false);
  useEffect(() => {
    if (mode !== 'job' || clockless || guided || limit <= 0 || left > 0 || s.done || timedOut.current) return;
    timedOut.current = true;
    onDone({ ...s, done: true }, secondsSince(started.current));
  }, [left, mode, clockless, guided, limit, s, onDone]);

  const clockTag = clockless || guided || limit <= 0 ? undefined
    : mode === 'job' ? <span role="timer" className={cx('flex items-center gap-1 rounded-full px-2 py-0.5 text-[13px] font-bold tabular-nums', left <= 60 ? 'bg-[#FFE8EC] text-[#C92A2F]' : 'text-ink')}><Clock className="size-4" />{t('sim.timeLeft', { time: clock(Math.max(0, left)) })}</span>
    : <span className="flex items-center gap-1 text-[13px] font-semibold tabular-nums text-muted"><Clock className="size-4" />{t('sim.aimFor', { time: clock(limit - left), aim: content.job?.minutes ?? 0 })}</span>;

  const act = (object: string) => {
    setTapped({ id: object, key: now() });
    const next = simReducer(s, { type: 'tap', object, t: secondsSince(started.current) });
    if (next.feedback?.kind === 'wrong') setEffect({ kind: next.feedback.effect, key: now() });
    dispatch({ type: 'tap', object, t: secondsSince(started.current) });
  };
  const choose = (index: number) => dispatch({ type: 'choose', index, t: secondsSince(started.current) });
  // SL-1: what the learner last typed on this step, so a near miss can say exactly what to change.
  const [lastTyped, setLastTyped] = useState<{ step: string; text: string } | null>(null);
  // 'sw.brief.off' (like 'sw.tour.off') is for tests that start mid-job; the job story has its own tests.
  const [briefed, setBriefed] = useState(() => { try { return localStorage.getItem('sw.brief.off') === '1'; } catch { return false; } });
  const typeIn = (object: string, text: string) => {
    // SC-2 and SL-1: a step that asks to "tap" or "pick up" a box you type into (a work note, the command prompt) is
    // done by writing in it and pressing Enter; the text becomes that move, scored as before.
    const moves = typedMoves(content.scene, step, object, text, secondsSince(started.current));
    if (step) setLastTyped({ step: step.id, text });
    let next = s;
    for (const a of moves) next = simReducer(next, a);
    if (next.feedback?.kind === 'wrong') setEffect({ kind: next.feedback.effect, key: now() });
    for (const a of moves) dispatch(a);
  };
  // A step that can't be done on this screen (its target is missing or hidden): offer to move on.
  // (Loaded on demand: the check knows every desk screen, which most runs never need.)
  const [stuck, setStuck] = useState<string | null>(null);
  useEffect(() => {
    let live = true;
    void import('../../sim/audit').then((m) => { if (live) setStuck(m.stepProblem(content, s)); }).catch(() => undefined);
    return () => { live = false; };
  }, [content, s]);
  const skipStuck = () => {
    if (!step) return;
    if (stuck) onStuck?.(step.id, stuck);
    const t0 = secondsSince(started.current);
    if (step.type === 'tap') dispatch({ type: 'tap', object: step.target, t: t0 });
    else if (step.type === 'type') dispatch({ type: 'type', object: step.target, text: step.answers.includes('*') ? 'Skipped: this step could not be done on screen.' : step.answers[0] ?? '', t: t0 });
    else if (step.type === 'place') { dispatch({ type: 'tap', object: step.target, t: t0 }); dispatch({ type: 'tap', object: step.slot, t: t0 }); }
    dispatch({ type: 'dismiss' });
  };
  const desk = SCENE_INFO[content.scene]?.kit === 'desk';
  const talk = SCENE_INFO[content.scene]?.kit === 'talk';
  const [said, setSaid] = useState('');
  const [aiState, setAiState] = useState<'idle' | 'busy' | 'down'>('idle');
  const [showReplies, setShowReplies] = useState(false);
  const canSay = talk && !!roleplay && aiState !== 'down';
  const say = () => {
    const text = said.trim();
    if (!roleplay || !step || text.length < 2 || aiState === 'busy') return;
    setAiState('busy');
    roleplay(step.id, text, s.variant).then((r) => {
      setAiState('idle');
      setSaid('');
      const a: SimAction = { type: 'said', turn: r.turn, ok: r.ok, text, reply: r.reply, message: [`“${r.reply}”`, r.feedback].filter(Boolean).join(' '), t: secondsSince(started.current) };
      if (!r.ok) setEffect({ kind: 'customer', key: now() });
      dispatch(a);
    }, () => { setAiState('down'); setShowReplies(true); });
  };
  const switchView = (v: '3d' | '2d') => {
    setView(v);
    try { localStorage.setItem(VIEW_KEY, v); } catch { /* private mode: keep it for this visit only */ }
  };
  const name = (id: string) => objectLabel(content.scene, id, locale);
  // An object's own wording for a state first (a phone display that is "Working", not "Windows is starting"), then the general word.
  const state = (id: string) => { const st = s.scene[id] ?? 'idle'; return tx(`sim.state.${id}.${st}`, tx(`sim.state.${st}`, st)); };
  const hintsShown = step ? step.hints.slice(0, s.hints[step.id] ?? 0) : [];
  // Guided mode: what to use next, and why the step just done matters. Names read naturally mid-sentence
  // ("the phone power button") but keep their capitals where they are acronyms ("the USB power meter").
  const named = (id: string) => { const n = name(id); return /^[A-Z][a-z]/.test(n) ? n[0]!.toLowerCase() + n.slice(1) : n; };
  // W11c: nobody gets stuck. In practice, "Show me" is always there, and after two wrong moves on a step the
  // guided help (what to use, the amber outline, "Show me") turns on for that step; in a real job, after three.
  const [misses, setMisses] = useState<Record<string, number>>({});
  const [rescued, setRescued] = useState<Record<string, boolean>>({});
  const [seenWrong, setSeenWrong] = useState(s.feedback);
  if (seenWrong !== s.feedback) {
    setSeenWrong(s.feedback);
    if (s.feedback?.kind === 'wrong' && step) setMisses((m) => ({ ...m, [step.id]: (m[step.id] ?? 0) + 1 }));
  }
  const missed = step ? misses[step.id] ?? 0 : 0;
  const help = guided || (!!step && step.type !== 'choose' && ((mode === 'practice' && (rescued[step.id] || missed >= 2)) || (mode === 'job' && missed >= 3)));
  const target = !help || !step ? null : guideTarget(content.scene, step, s.holding);
  const guide = !help || !step ? null : guideLine(content.scene, step, s.holding, named);
  const doThis = guide ? t(guide.key, guide.values) : null;
  // SL-1: the exact text to type is a button in guided help ("Type it"), so nobody copies it by hand.
  const typeChip = help && step?.type === 'type' && step.answers[0] && step.answers[0] !== '*' ? step.answers[0] : null;
  const [showMe, setShowMe] = useState(0);
  const rescue = () => {
    if (!step) return;
    if (!rescued[step.id]) dispatch({ type: 'coach', ask: 'help', t: secondsSince(started.current) });
    setRescued((r) => ({ ...r, [step.id]: true }));
    setShowMe((n) => n + 1);
  };
  // Replies and answers in a different order each run, so the right one isn't always first (CW1).
  const [seed] = useState(() => Math.random().toString(36).slice(2));
  const [lastWhy, setLastWhy] = useState<{ at: number; text: string } | null>(null);
  const [seenStep, setSeenStep] = useState(s.step);
  if (seenStep !== s.step) {
    setSeenStep(s.step);
    const done = s.steps[s.step - 1];
    setLastWhy(guided && done?.why ? { at: s.step, text: done.why } : null);
  }
  if (!step) return null;

  // P2a: a coding job is its own workbench (task, editor, checks), scored through the same steps and events.
  if (SCENE_INFO[content.scene]?.kit === 'code' && content.workbench) {
    return (
      <Suspense fallback={<div className="grid h-48 place-items-center text-[14px] text-muted">{t('sim.loading3d')}</div>}>
        <Workbench key={content.workbench.file + content.workbench.task.title} wb={content.workbench} step={step} mode={mode} hintsUsed={s.hints[step.id] ?? 0} mistakes={s.mistakes[step.id] ?? 0}
          timer={clockTag}
          onHint={() => dispatch({ type: 'hint', t: secondsSince(started.current) })} onType={typeIn} onQuit={onQuit} />
      </Suspense>
    );
  }

  // P4-1: a log investigation is its own log desk, scored through the same steps (one case per variant).
  if (SCENE_INFO[content.scene]?.kit === 'logs' && content.soc) {
    return (
      <Suspense fallback={<div className="grid h-48 place-items-center text-[14px] text-muted">{t('sim.loading3d')}</div>}>
        <LogDesk key={s.variant ?? 'case'} job={content.soc} variant={s.variant} step={step} stepIndex={s.step} steps={s.steps} mode={mode} hintsUsed={s.hints[step.id] ?? 0} mistakes={s.mistakes[step.id] ?? 0}
          timer={clockTag}
          onHint={() => dispatch({ type: 'hint', t: secondsSince(started.current) })} onType={typeIn} onQuit={onQuit}
          practiceRun={mode === 'practice' ? (fresh, done, quit) => <SimRunner content={fresh} mode="practice" customer={null} onMove={() => undefined} onDone={done} onQuit={quit} /> : undefined} />
      </Suspense>
    );
  }

  // U2-4a: a network troubleshooting job is its own command prompt, scored through the same steps (one case per variant).
  if (SCENE_INFO[content.scene]?.kit === 'cli' && content.net) {
    return (
      <Suspense fallback={<div className="grid h-48 place-items-center text-[14px] text-muted">{t('sim.loading3d')}</div>}>
        <SimsGate><NetDesk key={s.variant ?? 'case'} job={content.net} variant={s.variant} step={step} stepIndex={s.step} steps={s.steps} mode={mode} hintsUsed={s.hints[step.id] ?? 0} mistakes={s.mistakes[step.id] ?? 0}
          timer={clockTag}
          onHint={() => dispatch({ type: 'hint', t: secondsSince(started.current) })} onType={typeIn} onQuit={onQuit}
          practiceRun={mode === 'practice' ? (fresh, done, quit) => <SimRunner content={fresh} mode="practice" customer={null} onMove={() => undefined} onDone={done} onQuit={quit} /> : undefined} /></SimsGate>
      </Suspense>
    );
  }

  // U2-4b: building (or fixing) an office network is its own floor plan, scored through the same steps.
  if (SCENE_INFO[content.scene]?.kit === 'build' && content.netbuild) {
    return (
      <Suspense fallback={<div className="grid h-48 place-items-center text-[14px] text-muted">{t('sim.loading3d')}</div>}>
        <SimsGate><NetBuildDesk key={s.variant ?? 'case'} job={content.netbuild} variant={s.variant} step={step} stepIndex={s.step} steps={s.steps} mode={mode} hintsUsed={s.hints[step.id] ?? 0} mistakes={s.mistakes[step.id] ?? 0}
          timer={clockTag} onHint={() => dispatch({ type: 'hint', t: secondsSince(started.current) })} onType={typeIn} onQuit={onQuit} /></SimsGate>
      </Suspense>
    );
  }

  // U2-4e: a workshop safety walk and maintenance job.
  if (SCENE_INFO[content.scene]?.kit === 'safety' && content.safety) {
    return (
      <Suspense fallback={<div className="grid h-48 place-items-center text-[14px] text-muted">{t('sim.loading3d')}</div>}>
        <SimsGate><SafetyDesk key={s.variant ?? 'case'} job={content.safety} variant={s.variant} step={step} stepIndex={s.step} steps={s.steps} mode={mode} hintsUsed={s.hints[step.id] ?? 0} mistakes={s.mistakes[step.id] ?? 0}
          timer={clockTag} onHint={() => dispatch({ type: 'hint', t: secondsSince(started.current) })} onType={typeIn} onQuit={onQuit}
          practiceRun={mode === 'practice' ? (fresh, done, quit) => <SimRunner content={fresh} mode="practice" customer={null} onMove={() => undefined} onDone={done} onQuit={quit} /> : undefined} /></SimsGate>
      </Suspense>
    );
  }

  // U2-4d: a help-desk shift: a ticket queue whose tickets open the other desks (one shared shift clock).
  if (SCENE_INFO[content.scene]?.kit === 'shift' && content.shift) {
    return (
      <Suspense fallback={<div className="grid h-48 place-items-center text-[14px] text-muted">{t('sim.loading3d')}</div>}>
        <SimsGate><ShiftDesk key={s.variant ?? 'case'} job={content.shift} variant={s.variant} step={step} stepIndex={s.step} steps={s.steps} mode={mode} hintsUsed={s.hints[step.id] ?? 0} mistakes={s.mistakes[step.id] ?? 0}
          timer={clockTag} onHint={() => dispatch({ type: 'hint', t: secondsSince(started.current) })} onType={typeIn} onQuit={onQuit}
          deskRun={(desk, done, quit) => <SimRunner content={desk} mode={mode} customer={null} clockless onMove={() => undefined} onDone={(run) => done(run)} onQuit={quit} />}
          practiceRun={mode === 'practice' ? (fresh, done, quit) => <SimRunner content={fresh} mode="practice" customer={null} onMove={() => undefined} onDone={done} onQuit={quit} /> : undefined} /></SimsGate>
      </Suspense>
    );
  }

  // U2-4c: a Windows fix-it job is its own desktop, scored through the same steps (one case per variant).
  if (SCENE_INFO[content.scene]?.kit === 'win' && content.win) {
    return (
      <Suspense fallback={<div className="grid h-48 place-items-center text-[14px] text-muted">{t('sim.loading3d')}</div>}>
        <SimsGate><WinDesk key={s.variant ?? 'case'} job={content.win} variant={s.variant} step={step} stepIndex={s.step} steps={s.steps} mode={mode} hintsUsed={s.hints[step.id] ?? 0} mistakes={s.mistakes[step.id] ?? 0}
          timer={clockTag} onHint={() => dispatch({ type: 'hint', t: secondsSince(started.current) })} onType={typeIn} onQuit={onQuit}
          practiceRun={mode === 'practice' ? (fresh, done, quit) => <SimRunner content={fresh} mode="practice" customer={null} onMove={() => undefined} onDone={done} onQuit={quit} /> : undefined} /></SimsGate>
      </Suspense>
    );
  }

  // P4-2: a business numbers job is its own desk, scored through the same steps (one case per variant).
  if (SCENE_INFO[content.scene]?.kit === 'biz' && content.biz) {
    return (
      <Suspense fallback={<div className="grid h-48 place-items-center text-[14px] text-muted">{t('sim.loading3d')}</div>}>
        <BizDesk key={s.variant ?? 'case'} job={content.biz} variant={s.variant} step={step} stepIndex={s.step} steps={s.steps} mode={mode} hintsUsed={s.hints[step.id] ?? 0} mistakes={s.mistakes[step.id] ?? 0}
          timer={clockTag}
          onHint={() => dispatch({ type: 'hint', t: secondsSince(started.current) })} onType={typeIn} onQuit={onQuit}
          practiceRun={mode === 'practice' ? (fresh, done, quit) => <SimRunner content={fresh} mode="practice" customer={null} onMove={() => undefined} onDone={done} onQuit={quit} /> : undefined} />
      </Suspense>
    );
  }

  // P2b-3: a Git job is its own terminal, files and graph, scored through the same step.
  if (SCENE_INFO[content.scene]?.kit === 'git' && content.git) {
    return (
      <Suspense fallback={<div className="grid h-48 place-items-center text-[14px] text-muted">{t('sim.loading3d')}</div>}>
        <GitLab key={content.git.task.title} level={content.git} step={step} mode={mode} hintsUsed={s.hints[step.id] ?? 0}
          timer={clockTag}
          onHint={() => dispatch({ type: 'hint', t: secondsSince(started.current) })} onType={typeIn} onQuit={onQuit} />
      </Suspense>
    );
  }

  // 20 Dec 2026 (Srini: "I need to scroll up to see Not quite"): in a conversation the feedback sits right under the
  // chat, next to the reply box, and it scrolls into view whenever it appears.
  // SL-1: a mistake says what to change ("Put ping in front"), never only "Not quite". The step's own message comes
  // first; for a typed answer that is nearly right, the advice says what is missing (with the answer only when help
  // is on, so a real job is still a test).
  const near = step.type === 'type' && lastTyped?.step === step.id ? typedAdvice(lastTyped.text, step.answers) : null;
  const wrongText = s.feedback?.kind === 'wrong'
    ? s.feedback.message || (near && help ? t(near.key, near.values) : step.type === 'type' ? t('sim.near.check') : t('sim.near.other'))
    : '';
  const wrongBox = s.feedback?.kind === 'wrong' ? (
    <div ref={wrongRef} role="alert" className="flex scroll-mt-24 flex-wrap items-start gap-3 rounded-xl border-2 border-[#F0C060] bg-[#FFF4DC] p-3 text-[15px] text-[#5C3B00]">
      <p className="min-w-0 flex-1"><b className="text-[#9A5B00]">{t('sim.almost')} </b>{wrongText}</p>
      {typeChip && step.type === 'type' && <Button size="sm" onClick={() => { dispatch({ type: 'dismiss' }); typeIn(step.target, typeChip); }}>{t('sim.typeIt')}</Button>}
      {mode === 'practice' && !guided && <Button size="sm" variant="secondary" onClick={() => { ask('why'); dispatch({ type: 'dismiss' }); }}>{t('sim.why')}</Button>}
      <Button size="sm" variant="secondary" onClick={() => dispatch({ type: 'dismiss' })}>{t('sim.ok')}</Button>
    </div>
  ) : null;

  // SL-1: before the first step, the job as a story: who needs help, what the job is, the steps, how help works.
  if (!briefed && !talk && !clockless && s.step === 0 && s.events.length === 0) {
    const who = customer ?? content.job?.customer ?? null;
    const first = (p: string) => (p.match(/^.*?[.!?](\s|$)/)?.[0] ?? p).trim();
    return (
      <div className="mx-auto flex w-full max-w-xl flex-col gap-3" data-sim-brief>
        {who && <div className="flex gap-3 rounded-2xl border border-line bg-surface p-4"><UserRound className="mt-0.5 size-6 shrink-0 text-brand" /><p className="text-[16px] leading-relaxed text-ink"><b className="block text-[13px] font-semibold text-muted">{t('sim.story.who')}</b>{who}</p></div>}
        <div className="rounded-2xl border-2 border-brand bg-surface p-4">
          <p className="text-[13px] font-bold uppercase text-brand">{t('sim.story.job')}</p>
          <p className="mt-1 text-[14px] text-muted">{t('sim.story.steps', { n: s.steps.length, min: Math.max(1, content.job?.minutes ?? Math.ceil(s.steps.length * 1.2)) })}</p>
          {guided && s.steps.length <= 10 && (<>
            <p className="mt-3 text-[15px] font-semibold text-ink">{t('sim.story.youWill')}</p>
            <ol className="mt-1 list-decimal space-y-1 pl-5 text-[15px] leading-relaxed text-ink">{s.steps.map((st) => <li key={st.id}>{first(st.prompt)}</li>)}</ol>
          </>)}
        </div>
        <p className="rounded-xl bg-surface-2 px-3 py-2.5 text-[15px] text-ink">{t(guided ? 'sim.story.howGuided' : 'sim.story.howPractice')}</p>
        <div className="flex gap-2">
          <Button className="flex-1" onClick={() => setBriefed(true)}>{t('sim.story.start')}</Button>
          <Button variant="ghost" icon={<X className="size-4" />} onClick={onQuit}>{t('sim.quit')}</Button>
        </div>
      </div>
    );
  }

  // SC-2: in guided mode (which already shows the answer) the step is marked on the page, so HQ's browser check
  // can play every simulator the way a learner would, by tapping what is on screen.
  const marks = guided ? { 'data-sim-step': step.id, 'data-sim-type': step.type, 'data-sim-index': s.step, 'data-sim-target': target ?? undefined,
    'data-sim-answer': step.type === 'type' ? (step.answers.includes('*') ? 'Fixed it and checked it with the user.' : step.answers[0] ?? '') : undefined } : {};
  return (
    <div className="flex flex-col gap-3" {...marks}>
      <div className="flex flex-wrap items-center gap-2 text-[13px] text-muted">
        <span className="font-semibold text-ink">{t('sim.step', { n: s.step + 1, total: s.steps.length })}</span>
        <span className="h-1.5 flex-1 overflow-hidden rounded-full bg-line"><span className="block h-full bg-brand transition-[width]" style={{ width: `${(100 * s.step) / s.steps.length}%` }} /></span>
        {mode === 'job' && !clockless && <span className={cx('flex items-center gap-1 font-semibold tabular-nums', left < 0 ? 'text-[#C92A2F]' : 'text-ink')}><Clock className="size-4" />{left < 0 ? t('sim.overTime') : t('sim.timeLeft', { time: clock(left) })}</span>}
        <button type="button" aria-pressed={voice} aria-label={voice ? t('sim.voiceOn') : t('sim.voiceOff')} title={voice ? t('sim.voiceOn') : t('sim.voiceOff')} onClick={switchVoice}
          className="grid size-9 place-items-center rounded-lg text-muted hover:bg-surface-2">{voice ? <Speech className="size-4" /> : <MicOff className="size-4" />}</button>
        <button type="button" aria-pressed={sound} aria-label={sound ? t('sim.soundOn') : t('sim.soundOff')} title={sound ? t('sim.soundOn') : t('sim.soundOff')} onClick={switchSound}
          className="grid size-9 place-items-center rounded-lg text-muted hover:bg-surface-2">{sound ? <Bell className="size-4" /> : <BellOff className="size-4" />}</button>
        <Button size="sm" variant="ghost" icon={<X className="size-4" />} onClick={onQuit}>{t('sim.quit')}</Button>
      </div>

      {mode === 'job' && customer && <p className="flex items-start gap-2 rounded-xl bg-[#FFF4E5] px-3 py-2 text-[14px] text-[#7A4B00]"><UserRound className="mt-0.5 size-4 shrink-0" /><span><b>{t('sim.customer')}: </b>{customer}</span></p>}

      {!answered ? (
        <div className="overflow-hidden rounded-2xl border border-line bg-surface">
          <img src="/scenes/stills/agent-ring.webp" alt={t('sim.talk.ringAlt')} width={960} height={400} className="aspect-[12/5] w-full object-cover" />
          <div className="flex flex-wrap items-center justify-between gap-3 p-3">
            <p className="flex items-center gap-2 text-[15px] font-semibold text-ink"><Headset className="size-5 text-brand" />{t('sim.talk.ringing')}</p>
            <Button icon={<Headset className="size-4" />} onClick={() => setAnswered(true)}>{t('sim.talk.answer')}</Button>
          </div>
        </div>
      ) : (<>
      <div className="rounded-2xl bg-nav p-4 text-white">
        <div className="flex items-start gap-3">
          <p className="flex-1 text-[17px] font-semibold leading-snug" aria-live="polite"><Glossed text={step.prompt} group={glossaryGroup(SCENE_INFO[content.scene]?.kit)} tone="dark" /></p>
          <button type="button" aria-label={t('sim.readAloud')} title={t('sim.readAloud')} onClick={readAloud} className="grid size-11 shrink-0 place-items-center rounded-xl bg-white/10 hover:bg-white/20"><Volume2 className="size-5" /></button>
        </div>
        {hintsShown.map((h, i) => <p key={i} className="mt-2 flex gap-2 text-[14px] text-white/85"><Lightbulb className="mt-0.5 size-4 shrink-0 text-[#FCD34D]" />{h}</p>)}
        {coachAnswer && (coachAnswer.text === null || coachAnswer.text !== '') && <p aria-live="polite" className="mt-3 flex gap-2 rounded-xl bg-white/10 px-3 py-2 text-[14px]"><MessageCircleQuestion className="mt-0.5 size-4 shrink-0 text-[#93C5FD]" /><span>{coachAnswer.text ?? t('sim.coachThinking')}</span></p>}
        {mode === 'practice' && !guided && (
          <div className="mt-3 flex flex-wrap gap-2">
            {step.hints.length > (s.hints[step.id] ?? 0) && <button type="button" onClick={() => dispatch({ type: 'hint', t: secondsSince(started.current) })} className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-white/10 px-3 text-[13px] font-semibold hover:bg-white/20"><Lightbulb className="size-4" />{t('sim.hint')}</button>}
            <button type="button" onClick={() => ask('help')} className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-white/10 px-3 text-[13px] font-semibold hover:bg-white/20"><MessageCircleQuestion className="size-4" />{t('sim.askCoach')}</button>
            {step.type !== 'choose' && !talk && !rescued[step.id] && (
              <button type="button" onClick={rescue} className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#F59E0B] px-3 text-[13px] font-semibold text-[#1F1300] hover:bg-[#FBBF24]"><Crosshair className="size-4" />{t('sim.guide.showMe')}</button>
            )}
          </div>
        )}
      </div>

      {lastWhy && lastWhy.at === s.step && (
        <p role="status" className="flex items-start gap-2 rounded-xl bg-[#E8F6EE] px-3 py-2 text-[14px] text-[#14532D]"><CheckCircle2 className="mt-0.5 size-4 shrink-0" /><span><b>{t('sim.guide.why')} </b>{lastWhy.text}</span></p>
      )}
      {doThis && (
        <div className="flex flex-wrap items-center gap-2 rounded-xl border-2 border-[#F59E0B] bg-[#FFF8E6] px-3 py-2.5 text-[15px] text-[#5C3B00]">
          <MousePointerClick aria-hidden className="size-5 shrink-0 text-[#B45309]" />
          <p className="min-w-0 flex-1" aria-live="polite"><b>{t('sim.guide.do')} </b>{doThis}</p>
          {typeChip && step.type === 'type' && (
            <button type="button" onClick={() => typeIn(step.target, typeChip)} aria-label={t('sim.typeItFor', { text: typeChip })}
              className="inline-flex min-h-[44px] w-full items-center justify-between gap-3 rounded-xl border-[1.5px] border-dashed border-brand bg-brand-soft px-3 font-mono text-[16px] font-semibold text-ink sm:w-auto">
              <span>{typeChip}</span><span className="rounded-lg bg-brand px-2.5 py-1 font-sans text-[13px] font-bold text-white">{t('sim.typeIt')}</span>
            </button>
          )}
          {target && view === '3d' && !desk && !talk && (
            <button type="button" onClick={() => setShowMe((n) => n + 1)} className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#F59E0B] px-3 text-[13px] font-semibold text-[#1F1300] hover:bg-[#FBBF24]"><Crosshair className="size-4" />{t('sim.guide.showMe')}</button>
          )}
        </div>
      )}
      {!talk && wrongBox}
      {s.holding && <p className="flex items-center gap-2 rounded-xl bg-brand-soft px-3 py-2 text-[14px] text-ink"><Hand className="size-4 text-brand" />{t('sim.holding', { name: name(s.holding).toLowerCase() })}</p>}
      {/* Srini, 21 Dec 2026: a step whose button is missing from the screen must never trap a learner. Say so plainly and
          let them move on (the step counts as done); HQ's "Check every simulator" lists the same problem to fix. */}
      {stuck && (
        <div role="alert" className="flex flex-wrap items-center gap-3 rounded-xl border border-[#F5C26B] bg-[#FFF8EB] px-3 py-2.5 text-[14px] text-[#7A4B00]">
          <TriangleAlert className="size-5 shrink-0" aria-hidden />
          <span className="min-w-0 flex-1">{t('ob6.stuck')}</span>
          <Button size="sm" onClick={skipStuck}>{t('ob6.stuckSkip')}</Button>
        </div>
      )}
      {onReport && step && <ReportStep key={step.id} stepId={step.id} onReport={onReport} />}

      {talk && <Talk scene={content.scene} state={s} line={step.type === 'choose' ? step.line || null : null} />}
      {talk && wrongBox}
      {canSay && step.type === 'choose' && (
        <form className="flex flex-col gap-2" onSubmit={(e) => { e.preventDefault(); say(); }}>
          <label htmlFor="sw-say" className="text-[14px] font-semibold text-ink">{t('sim.talk.say')}</label>
          <textarea id="sw-say" rows={2} maxLength={400} value={said} onChange={(e) => setSaid(e.target.value)} disabled={aiState === 'busy'}
            onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); say(); } }}
            className="w-full rounded-xl border-[1.5px] border-line bg-surface px-3 py-2 text-[15px] text-ink focus:border-brand focus:outline-none" />
          <SpeakReply onText={setSaid} />
          <p className="text-[12px] text-muted">{t('sim.talk.sayNote')}</p>
          <div className="flex flex-wrap gap-2">
            <Button type="submit" size="sm" loading={aiState === 'busy'} disabled={said.trim().length < 2}>{t('sim.talk.send')}</Button>
            <Button type="button" size="sm" variant="ghost" aria-expanded={showReplies} onClick={() => setShowReplies((v) => !v)}>{t(showReplies ? 'sim.talk.hideReplies' : 'sim.talk.pickInstead')}</Button>
          </div>
        </form>
      )}
      {talk && roleplay && aiState === 'down' && <p role="status" className="rounded-xl bg-surface-2 px-3 py-2 text-[13px] text-ink">{t('sim.talk.aiDown')}</p>}
      {step.type === 'choose' && canSay && !showReplies ? null : step.type === 'choose' ? (
        <div className="grid gap-2" role="group" aria-label={talk ? t('sim.talk.reply') : undefined}>
          {talk && <SpeakReply key={step.id} replies={step.options} onPick={choose} />}
          {shuffledOrder(step.options.length, seed + step.id).map((i) => {
            const o = step.options[i]!;
            const mark = guided && i === step.answer;
            return (
              <button key={i} type="button" data-sim-right={mark || undefined} onClick={() => choose(i)} className={cx('min-h-[52px] rounded-xl border-[1.5px] bg-surface px-4 text-left text-[15px] font-medium text-ink hover:border-brand', mark ? 'sw-guide border-[#F59E0B] ring-4 ring-[#F59E0B]/25' : 'border-line')}>
                {o}{mark && <span className="ml-2 inline-block rounded-md bg-[#F59E0B] px-1.5 py-0.5 align-middle text-[11px] font-bold text-[#1F1300]">{t('sim.guide.thisOne')}</span>}
              </button>
            );
          })}
        </div>
      ) : desk ? (
        <Suspense fallback={<div className="grid h-48 place-items-center text-[14px] text-muted">{t('sim.loading3d')}</div>}>
          <Desk sceneId={content.scene} state={s.scene} holding={s.holding} onTap={act} onType={typeIn} text={deskText(t)} guide={target} />
        </Suspense>
      ) : (
        <>
          {view === '3d' && (
            <div className="relative h-[min(58vh,100vw)] max-h-[640px] min-h-[320px] overflow-hidden rounded-2xl border border-line sm:h-[52vh]">
              <Suspense fallback={<div className="grid h-full place-items-center text-[14px] text-muted">{t('sim.loading3d')}</div>}>
                <Scene3D sceneId={content.scene} scene={s.scene} holding={s.holding} effect={effect} onTap={act} label={step.prompt} quality={quality} onFrames={onFrames}
              closer={closer} focusBack={backKey} onFocus={onFocus} guide={target} showMe={showMe} />
              </Suspense>
              {tip && <p role="status" className="pointer-events-none absolute inset-x-3 top-3 rounded-xl bg-black/70 px-3 py-2 text-center text-[14px] font-semibold text-white">{t('sim.tip3d')}</p>}
              {tapped && <p key={tapped.key} aria-live="polite" className="sw-in pointer-events-none absolute bottom-3 left-3 max-w-[80%] rounded-lg bg-black/70 px-2.5 py-1 text-[13px] font-semibold text-white">{name(tapped.id)}</p>}
            </div>
          )}
          {view === '3d' && (
            <div className="flex flex-wrap items-center gap-2 text-[13px]">
              {zoomedTo === null ? (
                <button type="button" aria-pressed={closer} onClick={() => setCloser(!closer)}
                  className={cx('h-9 rounded-lg border border-line px-3', closer && 'border-brand bg-brand/10 text-ink')}>
                  {t('sim.lookCloser')}
                </button>
              ) : (
                <button type="button" onClick={() => setBackKey((k) => k + 1)} className="h-9 rounded-lg border border-line px-3">
                  {t('sim.backToBench')}
                </button>
              )}
              {closer && <span className="text-muted">{t('sim.lookCloserHint')}</span>}
            </div>
          )}
          {view === '3d' && stepped && <p role="status" className="text-[12px] text-muted">{t('sim.lookStepped')}</p>}
          {view === '3d' && target && !parts && (
            <button type="button" onClick={() => act(target)} className="sw-guide flex min-h-[48px] items-center justify-between gap-3 rounded-xl border-[1.5px] border-[#F59E0B] bg-[#FFF8E6] px-4 text-left text-[14px] font-semibold text-ink">
              <span>{t('sim.tapHere', { name: name(target) })}</span><MousePointerClick className="size-4 text-[#B45309]" />
            </button>
          )}
          {view === '3d' && (
            <button type="button" aria-expanded={parts} onClick={toggleParts} className="inline-flex h-9 items-center gap-1.5 self-start rounded-lg border border-line px-3 text-[13px] font-semibold text-ink">
              <Rows3 className="size-4" />{t(parts ? 'sim.partsHide' : 'sim.partsShow')}
            </button>
          )}
          {/* Every object as a big button: the 2D view, and in 3D (when opened) an alternative to precise tapping. */}
          {(view === '2d' || parts) && <div className={cx('grid gap-2', view === '3d' ? 'grid-cols-3 sm:grid-cols-4' : 'grid-cols-2 sm:grid-cols-3')}>
            {touchable(content).map((id) => (
              <button key={id} type="button" data-obj={id} onClick={() => act(id)} aria-pressed={s.holding === id}
                className={cx('flex min-h-[52px] flex-col items-start justify-center rounded-xl border-[1.5px] px-3 py-2 text-left', s.holding === id ? 'border-brand bg-brand-soft' : target === id ? 'sw-guide border-[#F59E0B] bg-[#FFF8E6] ring-4 ring-[#F59E0B]/25' : 'border-line bg-surface hover:border-brand')}>
                <span className={cx('font-semibold text-ink', view === '3d' ? 'text-[12px]' : 'text-[14px]')}>{name(id)}</span>
                {view === '2d' && <span className="text-[12px] text-muted">{state(id)}</span>}
              </button>
            ))}
          </div>}
        </>
      )}
      </>)}

      {lookOpen && !desk && !talk && canWebGL() && (
        <LookPicker current={currentLook} looks={looks} detailKb={detailKb} dataSaver={dataSaver.get()} onPick={(l) => {
          if (l === 'none') switchView('2d');
          else { switchView('3d'); pickLook(l); }
          setLookOpen(false);
        }} />
      )}
      <div className="flex items-center justify-between text-[12px] text-muted">
        <span>{t(talk ? 'sim.talk.how' : desk ? 'sim.desk.how' : 'sim.how')}</span>
        {desk || talk ? null : canWebGL() ? (
          <button type="button" aria-expanded={lookOpen} onClick={() => setLookOpen((v) => !v)}
            className={cx('flex h-8 items-center gap-1.5 rounded-lg border border-line px-2.5 font-semibold text-ink', lookOpen && 'border-brand')}>
            {view === '3d' ? <Box className="size-3.5" /> : <Rows3 className="size-3.5" />}{t('sim.lookButton', { look: lookName(currentLook, t) })}
          </button>
        ) : <span className="flex items-center gap-1"><Square className="size-3.5" />{t('sim.no3d')}</span>}
      </div>
    </div>
  );
}

/** U2-4c: the Technical Support desks' text loads with them (its own language part); the desk waits for it. */
function SimsGate({ children }: { children: ReactNode }) {
  const { needSims, simsReady, t } = useI18n();
  useEffect(() => { needSims(); }, [needSims]);
  return simsReady ? children : <div className="grid h-48 place-items-center text-[14px] text-muted">{t('sim.loading3d')}</div>;
}

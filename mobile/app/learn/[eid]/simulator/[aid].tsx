import { useEffect, useReducer, useRef, useState } from 'react';
import { WebView, type WebViewMessageEvent } from 'react-native-webview';
import { Pressable, StyleSheet, View, TextInput } from 'react-native';
import { router, useLocalSearchParams } from 'expo-router';
import NetInfo from '@react-native-community/netinfo';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { scoreRun, starsFor, simReducer, startRun, touchable, type LearnScenario, type SimAction, type SimMode, type SimScore, type SimState, type RoleplayTurn, objectLabel, SCENE_INFO, deskText, guideLine, guideTarget, typedAdvice, typedMoves, glossaryGroup } from '@simuwork/core';
import { Glossed } from '../../../../src/sim/Glossed';
import { api } from '../../../../src/lib/api';
import { attempts, syncAttempts } from '../../../../src/lib/attempts';
import { deskFile, onlineOrPack, runtimeFile } from '../../../../src/lib/packs';
import { readParts, stopReading } from '../../../../src/lib/reader';
import { SayIt } from '../../../../src/sim/SayIt';
import { Talk } from '../../../../src/sim/Talk';
import { useI18n } from '../../../../src/lib/i18n';
import { BookOpen, Briefcase, Check, Clock, Dumbbell, Hand, Lightbulb, MessageCircleQuestion, Radio, ShieldAlert, UserRound, Volume2, Wifi, WifiOff, X, Star, Flag } from '../../../../src/ui/icons';
import { Button, Card, haptics, radius, Screen, space, T, useTheme } from '../../../../src/ui';

const now = () => Date.now();
const secondsSince = (t0: number) => Math.max(0, Math.round((now() - t0) / 1000));
const clock = (s: number) => `${Math.floor(Math.abs(s) / 60)}:${String(Math.abs(s) % 60).padStart(2, '0')}`;

/**
 * Learner: a workplace simulator on the phone, step by step (the same runtime and scoring as the web 3D view).
 * The 3D view comes to the app with the offline pack in 4.6; this view needs no download beyond the scenario.
 */
export default function SimulatorScreen() {
  const { eid, aid, class: classId, mode } = useLocalSearchParams<{ eid: string; aid: string; class?: string; mode?: string }>();
  const { t, locale } = useI18n();
  const q = useQuery({ queryKey: ['learn-scenario', aid, locale], queryFn: () => onlineOrPack(eid, () => api<{ data: LearnScenario }>(`/learn/enrolments/${eid}/scenarios/${aid}?locale=${locale}`),
    (p) => (p.scenarios[aid] ? { data: { ...p.scenarios[aid], results: { practice: null, job: null } } } : undefined)) });
  if (!q.data) return <Screen title={t('lp.simulator')}>{q.isError ? <T tone="muted">{t('sim.notFound')}</T> : null}</Screen>;
  return <Play key={aid} eid={eid} sc={q.data.data} classId={classId ?? null} classMode={mode === 'job' ? 'job' : 'practice'} />;
}

type Finished = { mode: SimMode; score: SimScore; synced: boolean; steps: SimState['steps'] };

function Play({ eid, sc, classId, classMode }: { eid: string; sc: LearnScenario; classId: string | null; classMode: SimMode }) {
  const { t } = useI18n();
  const { c } = useTheme();
  const qc = useQueryClient();
  const [run, setRun] = useState<{ mode: SimMode; n: number } | null>(null);
  const [finished, setFinished] = useState<Finished | null>(null);
  const attempt = useRef<Promise<string> | null>(null);

  const start = (mode: SimMode) => {
    attempt.current = attempts.start({ enrolment_id: eid, activity_id: sc.id, mode, content_version: sc.content_version, device: 'mobile' });
    setFinished(null);
    setRun((r) => ({ mode, n: (r?.n ?? 0) + 1 }));
  };
  // Class mode: every move is sent straight away (at most every 2 seconds) so the facilitator sees it live.
  const lastSync = useRef(0);
  const tag = classId ? { class_session: classId } : {};
  const onMove = (s: SimState, seconds: number) => {
    void attempt.current?.then(async (id) => {
      await attempts.update(id, { result: { events: s.events, variant: s.variant, ...tag }, duration_seconds: seconds });
      if (classId && Date.now() - lastSync.current > 2000) { lastSync.current = Date.now(); void syncAttempts(); }
    });
  };
  const onDone = async (s: SimState, seconds: number) => {
    const score = scoreRun(sc.content, s.events, s.mode, s.variant);
    const id = await attempt.current!;
    await attempts.finish(id, { completed: score.completed, score: score.score, duration_seconds: seconds, result: { events: s.events, variant: s.variant, ...tag } });
    const progress = await syncAttempts();
    (score.passed ? haptics.success : haptics.warn)();
    setFinished({ mode: s.mode, score, synced: eid in progress, steps: s.steps });
    setRun(null);
    void qc.invalidateQueries({ queryKey: ['learn-home'] });
    void qc.invalidateQueries({ queryKey: ['learn-activities', eid] });
    void qc.invalidateQueries({ queryKey: ['learn-scenario', sc.id] });
  };

  // Coding, Git, log investigations and business numbers need a bigger screen: they open in the web app.
  const kit = SCENE_INFO[sc.content.scene]?.kit;
  if (kit === 'code' || kit === 'git' || kit === 'logs' || kit === 'biz' || kit === 'cli' || kit === 'build' || kit === 'win' || kit === 'shift' || kit === 'safety') { // U2-4a: the command prompt too
    return <Screen center><Card style={{ alignItems: 'center', gap: space.sm }}><T style={{ fontSize: 18, fontWeight: '700', textAlign: 'center' }}>{sc.title}</T><T tone="muted" style={{ textAlign: 'center' }}>{t('sim.webOnly')}</T></Card></Screen>;
  }
  if (run) return <Runner key={run.n} eid={eid} sc={sc} mode={run.mode} onMove={onMove} onDone={(s, sec) => void onDone(s, sec)} onQuit={() => setRun(null)} />;
  if (finished) return <Debrief eid={eid} sc={sc} f={finished} onAgain={start} />;
  if (classId) {
    return (
      <Screen center>
        <Card style={{ alignItems: 'center', gap: space.sm }}>
          <Radio size={36} color={c.success} />
          <T variant="overline" tone="muted">{t('sim.classNow')}</T>
          <T style={{ fontSize: 20, fontWeight: '700', textAlign: 'center' }}>{sc.title}</T>
          <T tone="muted" style={{ textAlign: 'center' }}>{t(classMode === 'job' ? 'sim.jobBody' : 'sim.practiceBody')}</T>
        </Card>
        <View style={{ marginTop: space.lg }}><Button title={t('sim.joinClass')} onPress={() => start(classMode)} /></View>
      </Screen>
    );
  }

  return (
    <Screen title={sc.title} subtitle={sc.summary ?? undefined}>
      {(['practice', 'job'] as const).map((mode) => {
        const r = sc.results[mode];
        const Icon = mode === 'practice' ? Dumbbell : Briefcase;
        return (
          <Card key={mode} style={{ marginBottom: space.md, gap: space.sm }}>
            <View style={styles.row}><Icon size={20} color={c.brand} /><T style={{ fontWeight: '700', fontSize: 17, flex: 1 }}>{t(mode === 'practice' ? 'sim.practice' : 'sim.job')}</T>{r?.passed ? <T tone="brand" style={{ fontWeight: '700' }}>{t('sim.passed')}</T> : null}</View>
            <T tone="muted">{t(mode === 'practice' ? 'sim.practiceBody' : 'sim.jobBody')}</T>
            {r ? <T variant="caption" tone="muted">{t('sim.best', { score: r.best, n: r.tries })}</T> : null}
            <Button title={`${t('sim.start')}: ${t(mode === 'practice' ? 'sim.practice' : 'sim.job')}`} variant={mode === 'practice' ? 'primary' : 'secondary'} onPress={() => start(mode)} />
          </Card>
        );
      })}
    </Screen>
  );
}

function Runner({ eid, sc, mode, onMove, onDone, onQuit }: {
  eid: string; sc: LearnScenario; mode: SimMode; onMove: (s: SimState, sec: number) => void; onDone: (s: SimState, sec: number) => void; onQuit: () => void;
}) {
  const { t, tx, locale } = useI18n();
  // SC-2: a learner reports a broken step from the app.
  const [reporting, setReporting] = useState(false);
  const [reportText, setReportText] = useState('');
  const [reportState, setReportState] = useState<'idle' | 'sending' | 'sent' | 'failed'>('idle');
  const { c } = useTheme();
  const content = sc.content;
  const started = useRef(now());
  const [s, dispatch] = useReducer((st: SimState, a: SimAction) => simReducer(st, a), content, (x) => startRun(x, mode));
  const [left, setLeft] = useState((content.job?.minutes ?? 0) * 60);
  const reported = useRef(0);
  // The 3D view comes with the offline pack; without it (or by choice) the step-by-step view is used.
  // Desktop scenes (Sprint 6.2) use the offline desk view instead of the 3D one; the step-by-step list is the fallback.
  const desk = SCENE_INFO[content.scene]?.kit === 'desk';
  // Conversations (Sprint 6.3) are drawn natively: no web view, so they work offline from the first install.
  const talk = SCENE_INFO[content.scene]?.kit === 'talk';
  const viewFile = desk ? deskFile() : runtimeFile();
  const [has3d] = useState(() => !talk && viewFile.exists);
  const [view, setView] = useState<'3d' | '2d'>(has3d ? '3d' : '2d');
  const [typed, setTyped] = useState('');
  // SL-1: typed text does the step it is meant for (a note box a step asks to "use" is done by writing in it), and
  // what was typed is kept so a near miss can say exactly what to change.
  const [lastTyped, setLastTyped] = useState<{ step: string; text: string } | null>(null);
  const [briefed, setBriefed] = useState(false);
  const typeIn = (object: string, text: string) => {
    const cur = s.steps[s.step];
    if (cur) setLastTyped({ step: cur.id, text });
    for (const a of typedMoves(content.scene, cur, object, text, secondsSince(started.current))) dispatch(a);
  };
  const deskWords = deskText(t);
  const web = useRef<WebView<object>>(null);
  const post = (msg: object) => web.current?.postMessage?.(JSON.stringify(msg));
  useEffect(() => { post({ type: 'state', sceneId: content.scene, scene: s.scene, holding: s.holding, text: deskWords }); }, [content.scene, s.scene, s.holding]); // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { if (s.feedback?.kind === 'wrong') post({ type: 'flash', kind: s.feedback.effect }); }, [s.feedback]);
  const onWeb = (e: WebViewMessageEvent) => {
    try {
      const m = JSON.parse(e.nativeEvent.data) as { type: string; id?: string; text?: string };
      if (m.type === 'ready') post({ type: 'state', sceneId: content.scene, scene: s.scene, holding: s.holding, text: deskWords });
      if (m.type === 'tap' && m.id) dispatch({ type: 'tap', object: m.id, t: secondsSince(started.current) });
      if (m.type === 'type' && m.id && typeof m.text === 'string') typeIn(m.id, m.text);
    } catch { /* not ours */ }
  };
  const step = s.steps[s.step];
  // W11c: nobody gets stuck. "Show me" in practice, and after two wrong moves on a step (three in a real job) the
  // help turns on by itself: what to use, the amber outline in 3D, and the camera brought to the part.
  const [misses, setMisses] = useState<Record<string, number>>({});
  const [rescued, setRescued] = useState<Record<string, boolean>>({});
  const [showMe, setShowMe] = useState(0);
  useEffect(() => { if (s.feedback?.kind === 'wrong' && step) setMisses((m) => ({ ...m, [step.id]: (m[step.id] ?? 0) + 1 })); }, [s.feedback]); // eslint-disable-line react-hooks/exhaustive-deps
  const missed = step ? misses[step.id] ?? 0 : 0;
  const help = !!step && step.type !== 'choose' && ((mode === 'practice' && (rescued[step.id] || missed >= 2)) || (mode === 'job' && missed >= 3));
  const guideId = !help || !step ? null : guideTarget(content.scene, step, s.holding);
  useEffect(() => { post({ type: 'guide', id: guideId, show: true }); }, [guideId, showMe]); // eslint-disable-line react-hooks/exhaustive-deps
  const rescue = () => {
    if (!step) return;
    if (!rescued[step.id]) dispatch({ type: 'coach', ask: 'help', t: secondsSince(started.current) });
    setRescued((r) => ({ ...r, [step.id]: true }));
    setShowMe((n) => n + 1);
  };
  // Natural voices (W2.3/W2.4): clips saved with the offline pack play from the phone.
  const clips = (Array.isArray(sc.audio) ? {} : sc.audio ?? {}) as Record<string, { prompt?: string | null; line?: string | null }>;
  const readAloud = () => { if (step) readParts([{ clips: clips[step.id]?.prompt ? [clips[step.id]!.prompt!] : [], text: step.prompt }], locale); };
  // A customer speaks their line in their own voice when the step starts.
  const lineClip = step?.type === 'choose' ? clips[step.id]?.line ?? null : null;
  useEffect(() => { if (lineClip) readParts([{ clips: [lineClip], text: '' }], locale); }, [lineClip, locale]);
  useEffect(() => stopReading, []);

  useEffect(() => {
    if (s.events.length === reported.current) return;
    reported.current = s.events.length;
    const sec = secondsSince(started.current);
    if (s.done) onDone(s, sec); else onMove(s, sec);
    if (s.feedback?.kind === 'wrong') haptics.warn();
  }, [s, onMove, onDone]);
  useEffect(() => {
    if (mode !== 'job') return;
    const id = setInterval(() => setLeft((content.job?.minutes ?? 0) * 60 - secondsSince(started.current)), 1000);
    return () => clearInterval(id);
  }, [mode, content.job?.minutes]);

  const [answer, setAnswer] = useState<{ step: string; text: string | null } | null>(null);
  // The AI coach (practice only); offline or on failure it falls back to the author's hints and "why it matters".
  const ask = (kind: 'why' | 'help') => {
    if (!step) return;
    dispatch({ type: 'coach', ask: kind, t: secondsSince(started.current) });
    setAnswer({ step: step.id, text: null });
    const fallback = kind === 'why' ? step.why || step.hints[0] || '' : step.hints.join(' ');
    api<{ data: { answer: string } }>(`/learn/enrolments/${eid}/scenarios/${sc.id}/coach`, { method: 'POST', body: { step: step.id, kind, variant: s.variant, locale } })
      .then((r) => r.data.answer || fallback, () => fallback)
      .then((text) => setAnswer((cur) => (cur?.step === step.id ? { step: step.id, text } : cur)));
  };
  // AI customer roleplay (Sprint 6.3b) state; hooks stay above the early return.
  const [said, setSaid] = useState('');
  const [aiState, setAiState] = useState<'idle' | 'busy' | 'down'>('idle');
  const [showReplies, setShowReplies] = useState(false);
  const [online, setOnline] = useState(true);
  useEffect(() => NetInfo.addEventListener((n) => setOnline(n.isConnected !== false)), []);
  if (!step) return <Screen center>{null}</Screen>;
  const coachAnswer = answer && answer.step === step.id ? answer : null;

  // AI customer roleplay: the provider's switch, online only. On any failure the scripted replies show.
  const canSay = talk && !!sc.roleplay && online && aiState !== 'down' && step.type === 'choose';
  const say = () => {
    const text = said.trim();
    if (!canSay || text.length < 2 || aiState === 'busy') return;
    setAiState('busy');
    api<{ data: RoleplayTurn }>(`/learn/enrolments/${eid}/scenarios/${sc.id}/roleplay`, { method: 'POST', body: { step: step.id, said: text, variant: s.variant, locale } }).then(({ data: r }) => {
      setAiState('idle');
      setSaid('');
      (r.ok ? haptics.success : haptics.warn)();
      dispatch({ type: 'said', turn: r.turn, ok: r.ok, text, reply: r.reply, message: [`“${r.reply}”`, r.feedback].filter(Boolean).join(' '), t: secondsSince(started.current) });
    }, () => { setAiState('down'); setShowReplies(true); });
  };
  const name = (id: string) => objectLabel(content.scene, id, locale);
  const at = () => secondsSince(started.current);
  const sendReport = async () => {
    setReportState('sending');
    try {
      await api(`/learn/enrolments/${eid}/feedback`, { method: 'POST', body: { step: step.id, verdict: 'wrong', activity_id: sc.id, body: `Learner report: ${reportText.trim()}` } });
      setReportState('sent');
      setReportText('');
    } catch {
      setReportState('failed');
    }
  };

  // SL-1: before the first step, the job as a story: who needs help, how many steps, how help works.
  if (!briefed && !talk && s.step === 0 && s.events.length === 0) {
    return (
      <Screen title={sc.title}>
        {content.job?.customer ? <Card style={{ marginBottom: space.md }}><T tone="muted" style={{ fontWeight: '700' }}>{t('sim.story.who')}</T><T style={{ fontSize: 17, lineHeight: 24, marginTop: 4 }}>{content.job.customer}</T></Card> : null}
        <Card style={{ marginBottom: space.md, borderWidth: 2, borderColor: c.brand }}>
          <T style={{ fontWeight: '700', color: c.brand }}>{t('sim.story.job')}</T>
          <T style={{ fontSize: 18, fontWeight: '700', marginTop: 4 }}>{sc.title}</T>
          <T tone="muted" style={{ marginTop: 4 }}>{t('sim.story.steps', { n: s.steps.length, min: Math.max(1, content.job?.minutes ?? Math.ceil(s.steps.length * 1.2)) })}</T>
        </Card>
        <T style={{ marginBottom: space.lg, fontSize: 16, lineHeight: 22 }}>{t('sim.story.howPractice')}</T>
        <Button title={t('sim.story.start')} onPress={() => setBriefed(true)} />
      </Screen>
    );
  }

  return (
    <Screen title={sc.title} subtitle={t('sim.step', { n: s.step + 1, total: s.steps.length })}>
      <View style={[styles.row, { justifyContent: 'space-between', marginBottom: space.sm }]}>
        {mode === 'job' ? <View style={styles.row}><Clock size={16} color={left < 0 ? c.danger : c.text} /><T style={{ fontWeight: '700', color: left < 0 ? c.danger : c.text }}>{left < 0 ? t('sim.overTime') : t('sim.timeLeft', { time: clock(left) })}</T></View> : <View />}
        <View style={styles.row}>
          <Pressable accessibilityRole="button" accessibilityState={{ expanded: reporting }} onPress={() => { setReporting((v) => !v); setReportState('idle'); }} style={[styles.row, { minHeight: 44, marginRight: space.md }]}><Flag size={16} color={c.muted} /><T tone="muted">{t('sim.report')}</T></Pressable>
          <Pressable accessibilityRole="button" onPress={onQuit} style={[styles.row, { minHeight: 44 }]}><X size={18} color={c.muted} /><T tone="muted">{t('sim.quit')}</T></Pressable>
        </View>
      </View>
      {reporting ? (
        // SC-2 (Srini, 21 Dec 2026): learners report a broken step from the app too; HQ sees it in Simulator health.
        <Card style={{ marginBottom: space.sm }}>
          <T style={{ fontWeight: '700' }}>{t('sim.reportWhat')}</T>
          <TextInput accessibilityLabel={t('sim.reportWhat')} value={reportText} onChangeText={setReportText} multiline maxLength={500}
            style={[styles.input, { borderColor: c.line, color: c.text, minHeight: 72, marginTop: space.sm }]} />
          {reportState === 'sent' ? <T tone="success" style={{ marginTop: space.sm }} accessibilityLiveRegion="polite">{t('sim.reportSent')}</T>
            : reportState === 'failed' ? <T tone="danger" style={{ marginTop: space.sm }} accessibilityLiveRegion="polite">{t('sim.reportFailed')}</T> : null}
          {reportState !== 'sent' ? <Button title={t('sim.reportSend')} disabled={reportText.trim().length < 3 || reportState === 'sending'} onPress={() => void sendReport()} style={{ marginTop: space.sm }} /> : null}
        </Card>
      ) : null}
      {mode === 'job' && content.job?.customer ? <View style={[styles.note, { backgroundColor: '#FFF4E5' }]}><UserRound size={16} color="#7A4B00" /><T style={{ flex: 1, color: '#7A4B00' }}>{content.job.customer}</T></View> : null}

      <View style={[styles.prompt, { backgroundColor: c.nav }]}>
        <View style={styles.row}>
          <Glossed text={step.prompt} group={glossaryGroup(SCENE_INFO[content.scene]?.kit)} style={{ fontSize: 18, fontWeight: '700', lineHeight: 24 }} />
          <Pressable accessibilityRole="button" accessibilityLabel={t('sim.readAloud')} onPress={readAloud} style={styles.iconBtn}><Volume2 size={22} color="#FFFFFF" /></Pressable>
        </View>
        {step.hints.slice(0, s.hints[step.id] ?? 0).map((h, i) => <View key={i} style={[styles.row, { marginTop: space.sm }]}><Lightbulb size={16} color="#FCD34D" /><T tone="inverse" style={{ flex: 1, opacity: 0.9 }}>{h}</T></View>)}
        {coachAnswer ? <View accessibilityLiveRegion="polite" style={[styles.row, styles.coach]}><MessageCircleQuestion size={16} color="#93C5FD" /><T tone="inverse" style={{ flex: 1 }}>{coachAnswer.text ?? t('sim.coachThinking')}</T></View> : null}
        {mode === 'practice' ? (
          <View style={[styles.row, { flexWrap: 'wrap' }]}>
            {step.hints.length > (s.hints[step.id] ?? 0) ? <Pressable accessibilityRole="button" onPress={() => dispatch({ type: 'hint', t: at() })} style={[styles.row, styles.hintBtn]}><Lightbulb size={16} color="#FFFFFF" /><T tone="inverse" style={{ fontWeight: '700' }}>{t('sim.hint')}</T></Pressable> : null}
            <Pressable accessibilityRole="button" onPress={() => ask('help')} style={[styles.row, styles.hintBtn]}><MessageCircleQuestion size={16} color="#FFFFFF" /><T tone="inverse" style={{ fontWeight: '700' }}>{t('sim.askCoach')}</T></Pressable>
            {step.type !== 'choose' && !talk ? <Pressable accessibilityRole="button" onPress={rescue} style={[styles.row, styles.hintBtn, { backgroundColor: '#F59E0B' }]}><Hand size={16} color="#1F1300" /><T style={{ fontWeight: '700', color: '#1F1300' }}>{t('sim.guide.showMe')}</T></Pressable> : null}
          </View>
        ) : null}
      </View>

      {help ? (
        <View accessibilityLiveRegion="polite" style={[styles.note, { backgroundColor: '#FFF8E6', borderWidth: 2, borderColor: '#F59E0B' }]}>
          <Hand size={18} color="#B45309" />
          <T style={{ flex: 1, color: '#5C3B00' }}><T style={{ fontWeight: '700', color: '#5C3B00' }}>{`${t('sim.guide.do')} `}</T>
            {(() => { const g = guideLine(content.scene, step, s.holding, (id) => name(id).toLowerCase()); return t(g.key, g.values); })()}
          </T>
        </View>
      ) : null}
      {help && step.type === 'type' && step.answers[0] && step.answers[0] !== '*' ? (
        <Pressable accessibilityRole="button" accessibilityLabel={t('sim.typeItFor', { text: step.answers[0] })} onPress={() => typeIn(step.target, step.answers[0]!)}
          style={[styles.row, styles.note, { justifyContent: 'space-between', borderWidth: 1.5, borderStyle: 'dashed', borderColor: c.brand, backgroundColor: c.brandSoft }]}>
          <T style={{ fontFamily: 'monospace', fontWeight: '700', fontSize: 17 }}>{step.answers[0]}</T>
          <T style={{ fontWeight: '700', color: c.brand }}>{t('sim.typeIt')}</T>
        </Pressable>
      ) : null}
      {s.feedback?.kind === 'wrong' ? (
        <View accessibilityRole="alert" style={[styles.note, { backgroundColor: '#FDECEC' }]}>
          <T style={{ flex: 1, color: '#7F1D1D' }}><T style={{ fontWeight: '700', color: '#7F1D1D' }}>{`${t('sim.almost')} `}</T>{s.feedback.message || (() => {
            // SL-1: say what to change, never only "Not quite"; the answer itself only when help is on.
            const near = step.type === 'type' && lastTyped?.step === step.id ? typedAdvice(lastTyped.text, step.answers) : null;
            return near && help ? t(near.key, near.values) : t(step.type === 'type' ? 'sim.near.check' : 'sim.near.other');
          })()}</T>
          {mode === 'practice' ? <Pressable accessibilityRole="button" onPress={() => { ask('why'); dispatch({ type: 'dismiss' }); }} style={styles.small}><T style={{ fontWeight: '700', color: '#7F1D1D' }}>{t('sim.why')}</T></Pressable> : null}
          <Pressable accessibilityRole="button" onPress={() => dispatch({ type: 'dismiss' })} style={styles.small}><T style={{ fontWeight: '700', color: '#7F1D1D' }}>{t('sim.ok')}</T></Pressable>
        </View>
      ) : null}
      {s.holding ? <View style={[styles.note, { backgroundColor: c.brandSoft }]}><Hand size={16} color={c.brand} /><T style={{ flex: 1 }}>{t('sim.holding', { name: name(s.holding).toLowerCase() })}</T></View> : null}

      {talk ? <Talk scene={content.scene} state={s} line={step.type === 'choose' ? step.line || null : null} /> : null}
      {canSay ? (
        <View style={{ gap: space.sm, marginBottom: space.md }}>
          <T style={{ fontWeight: '700' }}>{t('sim.talk.say')}</T>
          <TextInput accessibilityLabel={t('sim.talk.say')} value={said} onChangeText={setSaid} maxLength={400} multiline editable={aiState !== 'busy'}
            style={[styles.typed, { borderColor: c.line, color: c.text, backgroundColor: c.surface, fontFamily: undefined, paddingVertical: space.sm }]} />
          <T variant="caption" tone="muted">{t('sim.talk.sayNote')}</T>
          <View style={styles.row}>
            <Button title={t('sim.talk.send')} loading={aiState === 'busy'} disabled={said.trim().length < 2} onPress={say} />
            <Pressable accessibilityRole="button" accessibilityState={{ expanded: showReplies }} onPress={() => setShowReplies((v) => !v)} style={[styles.toggle, { borderColor: c.line }]}>
              <T style={{ fontWeight: '700' }}>{t(showReplies ? 'sim.talk.hideReplies' : 'sim.talk.pickInstead')}</T>
            </Pressable>
          </View>
        </View>
      ) : null}
      {talk && sc.roleplay && aiState === 'down' ? <View style={[styles.note, { backgroundColor: c.surface2 }]}><T style={{ flex: 1 }}>{t('sim.talk.aiDown')}</T></View> : null}
      {step.type === 'choose' && canSay && !showReplies ? null : step.type === 'choose' ? (
        <View style={{ gap: space.sm }}>
          {talk && online ? <SayIt key={step.id} replies={step.options} onPick={(i) => dispatch({ type: 'choose', index: i, t: at() })} /> : null}
          {step.options.map((o, i) => (
            <Pressable key={i} accessibilityRole="button" onPress={() => dispatch({ type: 'choose', index: i, t: at() })} style={[styles.option, { borderColor: c.line, backgroundColor: c.surface }]}><T>{o}</T></Pressable>
          ))}
        </View>
      ) : (
        <>
        {view === '3d' ? (
          <View style={[styles.scene, desk && { height: 460 }, { borderColor: c.line }]}>
            <WebView ref={web} source={{ uri: viewFile.uri }} originWhitelist={['*']} allowFileAccess allowingReadAccessToURL={viewFile.uri}
              onMessage={onWeb} scrollEnabled={false} bounces={false} accessibilityLabel={step.prompt} style={{ backgroundColor: 'transparent' }} />
          </View>
        ) : null}
        {view === '2d' && step.type === 'type' ? (
          <View style={{ gap: space.sm, marginBottom: space.md }}>
            <T style={{ fontWeight: '700' }}>{name(step.target)}</T>
            <TextInput accessibilityLabel={name(step.target)} value={typed} onChangeText={setTyped} autoCapitalize="none" autoCorrect={false}
              style={[styles.typed, { borderColor: c.line, color: c.text, backgroundColor: c.surface }]} onSubmitEditing={() => { if (typed.trim()) { typeIn(step.target, typed); setTyped(''); } }} />
            <Pressable accessibilityRole="button" onPress={() => { if (typed.trim()) { typeIn(step.target, typed); setTyped(''); } }} style={[styles.toggle, { borderColor: c.brand, alignSelf: 'flex-start' }]}>
              <T style={{ fontWeight: '700' }}>{t('sim.desk.enter')}</T>
            </Pressable>
          </View>
        ) : null}
        <View style={styles.grid}>
          {touchable(content).map((id) => (
            <Pressable key={id} accessibilityRole="button" accessibilityState={{ selected: s.holding === id }} onPress={() => dispatch({ type: 'tap', object: id, t: at() })}
              style={[styles.tile, { borderColor: s.holding === id ? c.brand : c.line, backgroundColor: s.holding === id ? c.brandSoft : c.surface }]}>
              <T style={{ fontWeight: '700' }}>{name(id)}</T>
              <T variant="caption" tone="muted">{tx(`sim.state.${id}.${s.scene[id] ?? 'idle'}`, tx(`sim.state.${s.scene[id] ?? 'idle'}`, s.scene[id] ?? ''))}</T>
            </Pressable>
          ))}
        </View>
        </>
      )}
      <T variant="caption" tone="muted" style={{ marginTop: space.md }}>{t(talk ? 'sim.talk.how' : desk ? 'sim.desk.how' : 'sim.how')}</T>
      {has3d ? (
        <View style={[styles.row, { marginTop: space.sm }]}>
          {(['3d', '2d'] as const).map((v) => (
            <Pressable key={v} accessibilityRole="button" accessibilityState={{ selected: view === v }} onPress={() => setView(v)} style={[styles.toggle, { borderColor: view === v ? c.brand : c.line }]}>
              <T style={{ fontWeight: view === v ? '700' : '400' }}>{t(v === '3d' ? 'sim.view3d' : 'sim.view2d')}</T>
            </Pressable>
          ))}
        </View>
      ) : null}
    </Screen>
  );
}

function Debrief({ eid, sc, f, onAgain }: { eid: string; sc: LearnScenario; f: Finished; onAgain: (m: SimMode) => void }) {
  const { t } = useI18n();
  const { c } = useTheme();
  const { score } = f;
  const verdict = score.passed ? (f.mode === 'job' ? 'sim.passedJob' : 'sim.passedPractice') : f.mode === 'job' && score.critical ? 'sim.criticalFail' : 'sim.notPassed';
  return (
    <Screen title={t('sim.debrief')}>
      <Card style={{ alignItems: 'center', gap: space.sm }}>
        {/* Stars for this run (W3.3), the same rule as the server. */}
        <View accessible accessibilityLabel={t('rw.starsOf', { n: starsFor(score.completed, score.passed, score.score, score.critical) })} style={{ flexDirection: 'row', gap: 6 }}>
          {[1, 2, 3].map((i) => <Star key={i} size={40} color={i <= starsFor(score.completed, score.passed, score.score, score.critical) ? '#F5B301' : c.line} fill={i <= starsFor(score.completed, score.passed, score.score, score.critical) ? '#F5B301' : 'transparent'} />)}
        </View>
        <T style={{ fontSize: 34, fontWeight: '800', color: score.passed ? c.success : c.text }}>{t('sim.score', { score: score.score })}</T>
        <View style={styles.row}>{score.passed ? <Check size={18} color={c.success} /> : <ShieldAlert size={18} color={score.critical ? c.danger : c.muted} />}<T style={{ fontWeight: '700', flexShrink: 1 }}>{t(verdict)}</T></View>
        <View style={styles.row}>{f.synced ? <Wifi size={14} color={c.muted} /> : <WifiOff size={14} color={c.muted} />}<T variant="caption" tone="muted">{t(f.synced ? 'lp.synced' : 'lp.savedOffline')}</T></View>
      </Card>
      <View style={{ gap: space.sm, marginVertical: space.lg }}>
        {score.passed && f.mode === 'practice' ? <Button title={t('sim.asJob')} onPress={() => onAgain('job')} /> : null}
        <Button variant={score.passed && f.mode === 'practice' ? 'secondary' : 'primary'} title={t('sim.again')} onPress={() => onAgain(f.mode)} />
      </View>
      {f.steps.some((st) => st.moment) ? (
        <Card style={{ marginBottom: space.lg, gap: space.sm }}>
          <T style={{ fontWeight: '700' }}>{t('sim.talk.moments')}</T>
          {f.steps.flatMap((st) => {
            if (!st.moment) return [];
            const r = score.steps[st.id];
            const ok = !!r?.done && !r.mistakes;
            return [
              <View key={st.id} style={styles.row} accessible accessibilityLabel={`${t(`sim.talk.m.${st.moment}`)}: ${t(ok ? 'sim.talk.firstTime' : 'sim.talk.needsWork')}`}>
                <View style={[styles.mark, { backgroundColor: ok ? c.success : '#B45309' }]}>{ok ? <Check size={14} color="#FFFFFF" /> : <X size={14} color="#FFFFFF" />}</View>
                <T style={{ fontWeight: '700' }}>{t(`sim.talk.m.${st.moment}`)}</T>
                <T tone="muted">{t(ok ? 'sim.talk.firstTime' : 'sim.talk.needsWork')}</T>
              </View>,
            ];
          })}
        </Card>
      ) : null}
      <Rate eid={eid} aid={sc.id} />
      <T style={{ fontWeight: '700', marginBottom: space.sm }}>{t('sim.replay')}</T>
      <Card style={{ padding: 0 }}>
        {f.steps.map((st, i) => {
          const r = score.steps[st.id] ?? { mistakes: 0, hints: 0, done: false };
          const clean = r.done && !r.mistakes && !r.hints;
          const lessonId = st.lesson ? sc.lessons[st.lesson.code] : undefined;
          return (
            <View key={st.id} style={[styles.stepRow, i > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: c.line }]}>
              <View style={[styles.mark, { backgroundColor: r.mistakes ? c.danger : r.hints ? '#B45309' : c.success }]}>{r.mistakes ? <X size={14} color="#FFFFFF" /> : r.hints ? <Lightbulb size={14} color="#FFFFFF" /> : <Check size={14} color="#FFFFFF" />}</View>
              <View style={{ flex: 1, gap: 2 }}>
                <T style={{ fontWeight: '700' }}>{`${i + 1}. ${st.prompt}`}</T>
                <T variant="caption" tone="muted">{clean ? t('sim.clean') : [r.mistakes ? t('sim.mistakes', { n: r.mistakes }) : '', r.hints ? t('sim.hintsUsed', { n: r.hints }) : ''].filter(Boolean).join(' · ')}</T>
                {!clean && st.why ? <T><T style={{ fontWeight: '700' }}>{`${t('sim.whyMatters')}: `}</T>{st.why}</T> : null}
                {!clean && lessonId ? (
                  <Pressable accessibilityRole="link" onPress={() => router.push(`/learn/${eid}/lesson/${lessonId}`)} style={[styles.row, { minHeight: 44 }]}><BookOpen size={16} color={c.brand} /><T tone="brand" style={{ fontWeight: '700' }}>{t('sim.reviewLesson')}</T></Pressable>
                ) : null}
              </View>
            </View>
          );
        })}
      </Card>
    </Screen>
  );
}

const QUESTIONS = ['easy', 'real', 'ready'] as const;
const FACES = ['😞', '🙁', '😐', '🙂', '😄'];

/** Pilot measure: three one-tap questions after a simulator (optional). */
function Rate({ eid, aid }: { eid: string; aid: string }) {
  const { t } = useI18n();
  const { c } = useTheme();
  const [answers, setAnswers] = useState<Partial<Record<(typeof QUESTIONS)[number], number>>>({});
  const send = useMutation({ mutationFn: (body: Record<string, number>) => api(`/learn/enrolments/${eid}/scenarios/${aid}/rating`, { method: 'POST', body }) });
  const pick = (q: (typeof QUESTIONS)[number], v: number) => {
    const next = { ...answers, [q]: v };
    setAnswers(next);
    if (QUESTIONS.every((k) => next[k])) send.mutate(next as Record<string, number>);
  };
  if (send.isSuccess) return <Card style={{ marginBottom: space.lg }}><T style={{ textAlign: 'center' }}>{t('sim.rateThanks')}</T></Card>;
  return (
    <Card style={{ marginBottom: space.lg, gap: space.md }}>
      <T style={{ fontWeight: '700' }}>{t('sim.rateTitle')}</T>
      {QUESTIONS.map((q) => (
        <View key={q} style={{ gap: space.xs }}>
          <T>{t(`sim.rate.${q}`)}</T>
          <View style={styles.row}>
            {FACES.map((f, i) => (
              <Pressable key={i} accessibilityRole="button" accessibilityLabel={`${t(`sim.rate.${q}`)} ${i + 1}/5`} accessibilityState={{ selected: answers[q] === i + 1 }} onPress={() => pick(q, i + 1)}
                style={[styles.face, { borderColor: answers[q] === i + 1 ? c.brand : c.line, backgroundColor: answers[q] === i + 1 ? c.brandSoft : 'transparent' }]}>
                <T style={{ fontSize: 22 }}>{f}</T>
              </Pressable>
            ))}
          </View>
        </View>
      ))}
    </Card>
  );
}

const styles = StyleSheet.create({
  typed: { borderWidth: 1.5, borderRadius: radius.md, minHeight: 48, paddingHorizontal: space.md, fontFamily: 'monospace' },
  input: { borderWidth: 1.5, borderRadius: radius.md, paddingHorizontal: space.md, paddingVertical: space.sm, textAlignVertical: 'top' },
  row: { flexDirection: 'row', alignItems: 'center', gap: space.sm },
  note: { flexDirection: 'row', alignItems: 'center', gap: space.sm, padding: space.md, borderRadius: radius.md, marginBottom: space.md },
  prompt: { padding: space.lg, borderRadius: radius.lg, marginBottom: space.md },
  iconBtn: { width: 44, height: 44, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(255,255,255,0.12)' },
  hintBtn: { alignSelf: 'flex-start', marginTop: space.md, paddingHorizontal: space.md, minHeight: 44, borderRadius: radius.md, backgroundColor: 'rgba(255,255,255,0.12)' },
  option: { minHeight: 56, justifyContent: 'center', paddingHorizontal: space.lg, borderRadius: radius.md, borderWidth: 1.5 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
  coach: { marginTop: space.md, padding: space.md, borderRadius: radius.md, backgroundColor: 'rgba(255,255,255,0.12)' },
  small: { minHeight: 44, minWidth: 44, paddingHorizontal: space.sm, alignItems: 'center', justifyContent: 'center' },
  scene: { height: 300, borderRadius: radius.lg, borderWidth: 1, overflow: 'hidden', marginBottom: space.md },
  toggle: { minHeight: 44, paddingHorizontal: space.md, borderRadius: radius.md, borderWidth: 1.5, justifyContent: 'center' },
  tile: { width: '48%', minHeight: 64, padding: space.md, borderRadius: radius.md, borderWidth: 1.5, justifyContent: 'center' },
  stepRow: { flexDirection: 'row', gap: space.md, padding: space.lg },
  face: { width: 48, height: 48, borderRadius: radius.md, borderWidth: 1.5, alignItems: 'center', justifyContent: 'center' },
  mark: { width: 26, height: 26, borderRadius: 13, alignItems: 'center', justifyContent: 'center', marginTop: 2 },
});

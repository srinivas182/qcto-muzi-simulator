/**
 * P2a coding workbench (approved by Srini, 14 Dec 2026). One job: the ticket and what the code must do, the task
 * pinned above the code, the editor, and the checks. Two modes in P2a-1: "Build it" and "Fix the code"; review
 * comes in P2a-2. Run checks the visible tests; Submit also runs the hidden ones and reports to the scenario
 * ("code" = pass, or fail with the mistakes the coach found). In a fix job the learner then says why it broke.
 * Practice shows hints and the coach; a real job (counts for mastery) shows neither.
 */
import { Glossed } from '../../components/sim/Glossed';
import { lazy, Suspense, useContext, useEffect, useRef, useState, type ReactNode } from 'react';
import { CheckCircle2, CircleX, Code2, Download, GitPullRequest, Lightbulb, Lock, Loader2, Play, RefreshCw, Send, Sparkles, Ticket, Wrench, X } from 'lucide-react';
import type { ScenarioStep, SimMode, Workbench as WorkbenchJob } from '@simuwork/core';
import { notebookCode } from './notebookCode';
import { Button, cx } from '../../components/ui';
import { registerEnglish, useI18n } from '../../lib/i18n';
import enCode from 'virtual:locale/en/code';
import type { MessageKey } from '@simuwork/core/locales/en';
import { runInWorker, verdict, type CodeTest, type RunResult } from '../desk/code';
import { coach, coachCpp, coachPy, lineOf, lineOfCpp, lineOfPy, type CppMistakeTag, type MistakeTag, type PyMistakeTag } from './coach';
import { AiAutoContext, AiJobContext, FinalCodeContext, runFailed, ServerRunContext, type AiJob, type ServerRun, type Which } from './serverRun';
import { Notebook } from './Notebook';
import { PYODIDE_MB, type CellOutput } from './python';
import { pythonDownloaded, runNotebookInWorker, runPythonInWorker, startPython } from './pyRunner';
import type { EditorHandle } from './Editor';
import { Preview } from './Preview';
import { ReviewDiff, ReviewSteps } from './Review';

// The workbench's English arrives with it (not in the first download); other languages have it in their play part.
registerEnglish(enCode);

const Editor = lazy(() => import('./Editor'));

const KEYS = ['{', '}', '(', ')', '[', ']', ';', '=', '"', "'", '=>', '+', '*', '.'];
// Python's on-screen keys: indent and colon matter more than braces.
const PY_KEYS = ['    ', ':', '(', ')', '[', ']', '=', '==', '"', "'", '#', '+', '*', '.'];

type BenchProps = {
  wb: WorkbenchJob; step: ScenarioStep; mode: SimMode; hintsUsed: number; mistakes?: number; timer?: ReactNode;
  onHint: () => void; onType: (object: string, text: string) => void; onQuit: () => void;
};

/**
 * P2d: in practice, "New job by AI" swaps in a job the AI made for this learner's mistakes and our runner proved.
 * It is practice only: its result never reaches the scenario, and C++ or save-data Python runs with its own checks.
 */
export default function Workbench(props: BenchProps) {
  const { t } = useI18n();
  const maker = useContext(AiJobContext);
  const server = useContext(ServerRunContext);
  const [job, setJob] = useState<AiJob | null>(null);
  const [seen, setSeen] = useState<string[]>([]);
  const [making, setMaking] = useState(false);
  const [error, setError] = useState('');
  const [hints, setHints] = useState(0);
  const [done, setDone] = useState(false);
  const can = !!maker && props.mode === 'practice' && (props.wb.mode === 'build' || props.wb.mode === 'fix') && !props.wb.notebook;
  // From "Practise my weak spots": ask for a job aimed at that mistake as soon as the workbench opens.
  const auto = useContext(AiAutoContext);
  const asked = useRef(false);
  useEffect(() => {
    if (asked.current || !auto || !can) return;
    asked.current = true;
    void make(auto);
  }); // eslint-disable-line react-hooks/exhaustive-deps
  const make = async (tags: string[]) => {
    if (!maker || making) return;
    setMaking(true);
    setError('');
    try {
      const next = await maker(tags, seen);
      setSeen((s) => [...s, next.id]);
      setJob(next);
      setHints(0);
      setDone(false);
    } catch (e) {
      setError(e instanceof Error ? e.message : String(e));
    } finally {
      setMaking(false);
    }
  };
  const note = (making || error) && (
    <p role="status" className={cx('rounded-xl px-3 py-2 text-[13px]', error ? 'bg-[#FDECEA] text-[#B42318]' : 'bg-brand-soft text-ink')}>
      {error || <><Loader2 className="mr-1.5 inline size-4 animate-spin" />{t('code.ai.making')}</>}
    </p>
  );
  const ai = job?.content.workbench;
  const first = job?.content.steps[0];
  if (job && ai && first) {
    const own: ServerRun | null = server ? (code, which, set) => server(code, which, set, job.id) : null;
    return (
      <ServerRunContext value={own}>
        <div className="flex flex-col gap-3">
          <div className="flex flex-wrap items-center gap-2 rounded-2xl border border-[#d8b4fe] bg-[#faf5ff] px-4 py-3">
            <Sparkles className="size-5 shrink-0 text-[#7e22ce]" />
            <p className="min-w-0 flex-1 text-[13.5px] text-ink">{done ? <strong>{t('code.ai.passed')}</strong> : t('code.ai.label')}</p>
            <Button size="sm" variant="secondary" icon={<Sparkles className="size-4" />} disabled={making} onClick={() => void make([])}>{t('code.ai.another')}</Button>
            <Button size="sm" variant="ghost" onClick={() => { setJob(null); setError(''); }}>{t('code.ai.back')}</Button>
          </div>
          {note}
          <Bench key={job.id} wb={ai} step={first} mode="practice" hintsUsed={hints} onHint={() => setHints((h) => h + 1)}
            onType={(object, text) => { if (object === 'code' && text === 'pass') setDone(true); }} onQuit={props.onQuit} />
        </div>
      </ServerRunContext>
    );
  }
  return (
    <div className="flex flex-col gap-3">
      {note}
      <Bench {...props} onAiJob={can ? (tags) => void make(tags) : undefined} aiBusy={making} />
    </div>
  );
}

function Bench({ wb, step, mode, hintsUsed, mistakes = 0, timer, onHint, onType, onQuit, onAiJob, aiBusy = false }: BenchProps & {
  onAiJob?: (tags: string[]) => void; aiBusy?: boolean;
}) {
  const { t } = useI18n();
  const [code, setCode] = useState(wb.starter);
  const [run, setRun] = useState<RunResult | null>(null);
  const [hidden, setHidden] = useState<{ ok: number; n: number } | null>(null);
  const [tags, setTags] = useState<(MistakeTag | PyMistakeTag | CppMistakeTag)[]>([]);
  const [busy, setBusy] = useState(false);
  const [tab, setTab] = useState<'job' | 'code' | 'checks'>('code');
  const [why, setWhy] = useState('');
  const editor = useRef<EditorHandle>(null);
  const [set, setSet] = useState(-1);
  const [previewGot, setPreviewGot] = useState<string | null>(null);
  const [marked, setMarked] = useState<Set<number>>(new Set());
  const practice = mode === 'practice';
  const fix = wb.mode === 'fix';
  const review = wb.mode === 'review' && wb.review ? wb.review : null;
  const target = step.type === 'type' ? step.target : '';
  // P2b-1: Python runs on the device after a one-time download; the learner sees its size first.
  const python = wb.language === 'python';
  const runCode = python ? runPythonInWorker : runInWorker;
  // P2c: C++ compiles and runs on our server, with the job's own checks.
  const cpp = wb.language === 'cpp';
  const server = useContext(ServerRunContext);
  const finalCode = useContext(FinalCodeContext);
  // P2c-2 save-data: Python can run on our server instead of downloading it (not for notebooks, which show each cell).
  const [onServer, setOnServer] = useState(() => { try { return python && !wb.notebook && !!server && localStorage.getItem('sw.py.server') === '1'; } catch { return false; } });
  const useServer = cpp || onServer;
  const [py, setPy] = useState<'ask' | 'loading' | 'ready' | 'error'>(python ? (pythonDownloaded() ? 'loading' : 'ask') : 'ready');
  const [pyError, setPyError] = useState('');
  useEffect(() => {
    if (py !== 'loading') return;
    let live = true;
    startPython().then(() => live && setPy('ready'), (e: unknown) => { if (live) { setPyError(e instanceof Error ? e.message : String(e)); setPy('error'); } });
    return () => { live = false; };
  }, [py]);
  const notReady = py !== 'ready' && !onServer;
  // P2b-2: a notebook job; its code cells joined in order are the program the checks run.
  const nb = wb.notebook?.cells ?? null;
  const [sources, setSources] = useState<string[]>(() => (nb ?? []).flatMap((c) => (c.kind === 'code' && c.edit ? [c.source] : [])));
  const [outputs, setOutputs] = useState<{ cells: CellOutput[]; ran: number } | null>(null);
  const program = nb ? notebookCode(nb, 'source', sources) : code;
  const codeCells = (nb ?? []).flatMap((c) => (c.kind === 'code' ? [c] : []));
  const runTo = async (n: number) => {
    let e = 0;
    const list = codeCells.slice(0, n + 1).map((c) => (c.edit ? sources[e++] ?? c.source : c.source));
    setOutputs({ cells: await runNotebookInWorker(list), ran: list.length });
  };
  const asking = target === 'why' && !review;
  // Review: predict before running the branch.
  const canRun = !review || target !== 'predict';
  // Fresh practice (P2a-2): another set of checks made from new data; the first three are shown, the rest hidden.
  const fresh = wb.fresh ?? [];
  const tests = set < 0 ? wb.tests : (fresh[set] ?? []).slice(0, 3);
  const hiddenTests = set < 0 ? wb.hidden : (fresh[set] ?? []).slice(3);

  const check = async (submit: boolean) => {
    if (busy) return;
    setBusy(true);
    if (nb) await runTo(codeCells.length - 1);
    const exec = (which: Which, list: CodeTest[]) => (useServer ? (server ? server(program, which, set) : Promise.resolve(runFailed(t('code.cpp.noServer')))) : runCode(program, list));
    if (submit && finalCode) finalCode.current = program;
    const visible = await exec('visible', tests);
    const found = cpp ? coachCpp(program, visible) : python ? coachPy(program, visible) : coach(program, visible);
    setRun(visible);
    setTags(found);
    if (wb.preview) {
      const shown = await exec('preview', [{ name: 'preview', call: wb.preview.call, expect: null }]);
      setPreviewGot(shown.timedOut ? 'RangeError: stopped after 2 seconds' : shown.error ?? shown.results[0]?.got ?? null);
    }
    if (submit) {
      const all = hiddenTests.length > 0 ? await exec('all', [...tests, ...hiddenTests]) : visible;
      const ok = all.results.slice(tests.length).filter((r) => r.ok).length;
      setHidden(hiddenTests.length > 0 ? { ok, n: hiddenTests.length } : null);
      const v = verdict(all);
      // The mistakes go with the attempt (P2d fresh practice targets them); the score only needs pass or not.
      onType('code', v === 'pass' ? 'pass' : `${v}${found.length ? `:${found.join(',')}` : ''}`);
      if (v !== 'pass') setTab('checks');
    } else {
      setTab((x) => (x === 'code' ? x : 'checks'));
    }
    setBusy(false);
  };

  const passed = run ? run.results.filter((r) => r.ok).length : 0;
  const mark = practice && run && tags[0] && !nb ? (cpp ? lineOfCpp(code, tags[0] as CppMistakeTag, run) : python ? lineOfPy(code, tags[0] as PyMistakeTag, run) : lineOf(code, tags[0] as MistakeTag)) : null;
  const hints = step.hints.slice(0, hintsUsed);

  const taskStrip = (
    <div className="flex items-start gap-3 border-b border-[#262b52] bg-[#1b1f45] px-4 py-3">
      <span className={cx('grid size-9 shrink-0 place-items-center rounded-xl', fix ? 'bg-[#ff5a6e]' : review ? 'bg-[#7e22ce]' : 'bg-brand')}>{fix ? <Wrench className="size-5 text-white" /> : review ? <GitPullRequest className="size-5 text-white" /> : <Code2 className="size-5 text-white" />}</span>
      <div className="min-w-0 flex-1">
        <p className={cx('text-[11.5px] font-bold tracking-wide', fix ? 'text-[#ff8fa3]' : review ? 'text-[#d8b4fe]' : 'text-[#a9a5ff]')}>{t(fix ? 'code.taskFix' : review ? 'code.taskReview' : 'code.taskBuild')}</p>
        <p className="mt-0.5 text-[15px] font-bold leading-snug text-white">{wb.task.title}</p>
        <p className="mt-1 text-[13px] leading-relaxed text-[#aab0d6]">
          {/* SL-2: coding words in the task (function, array, test…) have ⓘ with a one-line meaning. */}
          <Glossed text={wb.task.detail} group="code" tone="dark" />
          {[wb.task.lines && t('code.lines', { lines: wb.task.lines }), wb.topic && t('code.topic', { topic: wb.topic })].filter(Boolean).map((x) => ` · ${x}`).join('')}
        </p>
      </div>
    </div>
  );

  const jobPanel = (
    <div className="space-y-4 p-4">
      {wb.ticket && (
        <div className="rounded-xl border border-line bg-surface-2 p-3">
          <p className="text-[14px] font-bold text-ink">{wb.ticket.from}</p>
          {wb.ticket.role && <p className="text-[12px] text-muted">{wb.ticket.role}</p>}
          <p className="mt-2 text-[14px] leading-relaxed text-ink">“{wb.ticket.text}”</p>
        </div>
      )}
      {wb.requirements.length > 0 && (
        <div>
          <p className="mb-1.5 text-[12px] font-bold text-muted">{t('code.req')}</p>
          <ul className="list-disc space-y-1 pl-5 text-[14px] leading-relaxed text-ink">{wb.requirements.map((r) => <li key={r}>{r}</li>)}</ul>
        </div>
      )}
      {wb.example && (
        <div>
          <p className="mb-1.5 text-[12px] font-bold text-muted">{t('code.example')}</p>
          <pre className="whitespace-pre-wrap rounded-xl bg-surface-2 p-3 font-mono text-[13px] leading-relaxed text-ink">{wb.example}</pre>
        </div>
      )}
      {practice && step.hints.length > 0 && (
        <div>
          <p className="mb-1.5 text-[12px] font-bold text-muted">{t('code.hints')}</p>
          <div className="flex gap-1.5" aria-hidden>{step.hints.map((_, i) => <span key={i} className={cx('h-1.5 flex-1 rounded-full', i < hintsUsed ? 'bg-[#f0b429]' : 'bg-surface-2')} />)}</div>
          {hints.map((h, i) => <p key={i} className="mt-2 flex gap-2 text-[13.5px] text-ink"><Lightbulb className="mt-0.5 size-4 shrink-0 text-[#d97706]" />{h}</p>)}
        </div>
      )}
    </div>
  );

  const wrong = mistakes > 0 && review && ['predict', 'lines', 'decision'].includes(target)
    ? <p className="mx-4 mt-4 rounded-xl bg-[#FDECEA] px-3 py-2 text-[13.5px] font-semibold text-[#B42318]" role="alert">{t(`code.review.wrong.${target}` as MessageKey)}</p> : null;
  const checksPanel = (
    <div className="space-y-3 p-4">
      {!run ? <p className="text-[14px] text-muted">{t('code.noOutput')}</p> : (
        <ul>
          {run.timedOut && <li className="mb-2 rounded-lg bg-[#FDECEA] px-3 py-2 text-[13px] font-semibold text-[#B42318]">{t(python ? 'code.py.timeout' : 'code.timeout')}</li>}
          {run.error && <li className="mb-2 rounded-lg bg-[#FDECEA] px-3 py-2 font-mono text-[12.5px] text-[#B42318]">{run.error}</li>}
          {run.results.map((r) => (
            <li key={r.name} className="flex items-start gap-2.5 border-b border-line py-2.5 text-[14px] last:border-0">
              {r.ok ? <CheckCircle2 className="mt-0.5 size-5 shrink-0 text-[#0B7A5C]" /> : <CircleX className="mt-0.5 size-5 shrink-0 text-[#B42318]" />}
              <span className="min-w-0">
                <span className={cx('block', !r.ok && 'font-semibold')}>{r.name}</span>
                {!r.ok && <span className="block break-words font-mono text-[12px] text-muted">{t('code.expected', { expected: r.expected, got: r.got })}</span>}
              </span>
            </li>
          ))}
        </ul>
      )}
      {!review && hiddenTests.length > 0 && (
        <p className="flex items-center gap-2 text-[13px] text-muted"><Lock className="size-4" />{hidden ? t('code.hiddenResult', { ok: hidden.ok, n: hidden.n }) : t('code.hidden', { n: hiddenTests.length })}</p>
      )}
      {practice && tags.length > 0 && (
        <div className="rounded-xl border border-[#f5d48c] bg-[#FFF6E5] p-3 text-[13.5px] leading-relaxed text-[#5C3B00]" role="status">
          <b>{t('code.coach')}: </b>{t(`code.coach.${tags[0]}` as MessageKey)}
        </div>
      )}
      {run && (run.logs.length > 0) && (
        <div>
          <p className="mb-1 text-[12px] font-bold text-muted">{t('code.console')}</p>
          <pre className="max-h-40 overflow-auto rounded-xl bg-[#0b0e20] p-3 font-mono text-[12.5px] leading-relaxed text-[#c3c8e8]">{run.logs.join('\n')}</pre>
        </div>
      )}
    </div>
  );

  const editorPanel = (
    <div className="flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden rounded-2xl border border-[#1d2147] bg-[#0f1226]">
      <div className="flex h-11 items-center gap-2 border-b border-[#262b52] bg-[#161a36] px-3 text-[12.5px]">
        <span className="flex h-11 items-center gap-1.5 border-b-2 border-[#8a85ff] px-1 font-semibold text-white"><Code2 className="size-4" />{wb.file}</span>
        <span className="flex-1" />
        <span className="hidden text-[#7d84ad] sm:inline">{t(useServer ? 'code.cpp.server' : 'code.safe')}</span>
      </div>
      {taskStrip}
      {onServer && py !== 'ready' && (
        <p className="flex flex-wrap items-center gap-2 border-b border-[#262b52] bg-[#13173a] px-4 py-2 text-[12.5px] text-[#aab0d6]">
          {t('code.py.onServer')}
          <button type="button" className="font-semibold text-[#a9a5ff] underline" onClick={() => { setOnServer(false); try { localStorage.removeItem('sw.py.server'); } catch { /* private mode */ } }}>{t('code.py.onDevice')}</button>
        </p>
      )}
      {notReady && (
        <div className="flex flex-wrap items-center gap-3 border-b border-[#262b52] bg-[#13173a] px-4 py-3 text-[13.5px] text-[#c3c8e8]" role="status">
          {py === 'loading' ? <><Loader2 className="size-4 animate-spin" />{t('code.py.loading')}</> : (
            <>
              <span className="min-w-0 flex-[1_1_16rem]">{py === 'error' ? <span className="text-[#ff8fa3]">{pyError}</span> : t('code.py.ask', { mb: PYODIDE_MB })}</span>
              <Button size="sm" icon={<Download className="size-4" />} onClick={() => setPy('loading')}>{t(py === 'error' ? 'code.py.retry' : 'code.py.download')}</Button>
              {server && !nb && <Button size="sm" variant="secondary" onClick={() => { setOnServer(true); try { localStorage.setItem('sw.py.server', '1'); } catch { /* private mode */ } }}>{t('code.py.useServer')}</Button>}
            </>
          )}
        </div>
      )}
      {nb ? <Notebook cells={nb} sources={sources} onSource={(i, v) => setSources((x) => x.map((y, j) => (j === i ? v : y)))} outputs={outputs?.cells ?? null} ran={outputs?.ran ?? 0}
        busy={busy} disabled={notReady} onRunTo={(n) => { if (!busy) { setBusy(true); void runTo(n).finally(() => setBusy(false)); } }} activeRef={editor} /> : review ? <ReviewDiff review={review} after={wb.starter} marking={target === 'lines'} marked={marked}
        onMark={(n) => setMarked((m) => { const x = new Set(m); if (x.has(n)) x.delete(n); else x.add(n); return x; })} /> : (
        <div className="min-h-0 flex-1">
          <Suspense fallback={<div className="grid h-full min-h-[260px] place-items-center text-[13px] text-[#7d84ad]"><Loader2 className="size-5 animate-spin" /></div>}>
            <Editor ref={editor} value={wb.starter} onChange={setCode} onRun={() => { if (!notReady) void check(false); }} mark={mark} label={t('code.editor', { file: wb.file })} language={wb.language} />
          </Suspense>
        </div>
      )}
      {practice && mark !== null && tags[0] && (
        <p className="mx-3 mb-2 rounded-xl bg-[#3b2a07] px-3 py-2 text-[12.5px] text-[#ffd58a] @3xl:hidden">{t('code.lineNote', { line: mark })}</p>
      )}
      {!review && <div className="grid grid-cols-7 gap-1.5 bg-[#161a36] p-2 @3xl:hidden" role="group" aria-label={t('code.keys')}>
        {(python ? PY_KEYS : KEYS).map((k) => <button key={k} type="button" onClick={() => editor.current?.insert(k)} className="h-9 rounded-lg bg-[#262b52] font-mono text-[15px] font-semibold text-[#e6e8f5] active:bg-[#3a4070]" aria-label={k === '    ' ? t('code.py.indent') : undefined}>{k === '    ' ? '⇥' : k}</button>)}
      </div>}
    </div>
  );

  // 20 Dec 2026: on a phone the buttons stay on one line each ("New data" and "Hint" shrink to their icons when tight).
  const actions = (
    <div className="flex flex-wrap items-center justify-end gap-1.5 [&>button]:whitespace-nowrap">
      {practice && !review && fresh.length > 0 && (
        <Button variant="ghost" icon={<RefreshCw className="size-4" />} disabled={busy || asking} title={t('code.newDataLead')} aria-label={t('code.newData')}
          onClick={() => { setSet((i) => (i + 1) % fresh.length); setRun(null); setHidden(null); setTags([]); setPreviewGot(null); }}>
          <span className="hidden @sm:inline">{t('code.newData')}</span>{set >= 0 && <span className="hidden text-[12px] text-muted @md:inline"> {t('code.newDataN', { n: set + 1, total: fresh.length })}</span>}
        </Button>
      )}
      {practice && onAiJob && !review && !nb && (
        <Button variant="ghost" icon={aiBusy ? <Loader2 className="size-4 animate-spin" /> : <Sparkles className="size-4" />} disabled={busy || aiBusy || asking} title={t('code.ai.lead')} onClick={() => onAiJob(tags)}>{t('code.ai.new')}</Button>
      )}
      {practice && step.hints.length > hintsUsed && !asking && <Button variant="ghost" icon={<Lightbulb className="size-4" />} onClick={onHint}>{t('code.hint')} <span className="hidden text-[12px] text-muted @md:inline">{t('code.hintN', { used: hintsUsed, total: step.hints.length })}</span></Button>}
      <Button variant="secondary" icon={busy ? <Loader2 className="size-4 animate-spin" /> : <Play className="size-4" />} disabled={busy || asking || !canRun || notReady} title={canRun ? undefined : t('code.review.predictFirst')} onClick={() => void check(false)}>{t(review ? 'code.review.runBranch' : 'code.run')}</Button>
      {!review && <Button icon={<Send className="size-4" />} disabled={busy || asking || notReady} onClick={() => void check(true)}>{t(fix ? 'code.submitFix' : 'code.submit')}</Button>}
    </div>
  );

  // Laid out by the space the workbench has (not the screen): three columns when wide, the editor with a side
  // column when medium, one panel at a time when narrow. Code lines scroll inside the editor.
  return (
    <div className="@container flex min-w-0 flex-col gap-3">
      <div className="flex flex-wrap items-center gap-2">
        <span className={cx('rounded-full px-2.5 py-1 text-[12px] font-semibold', fix ? 'bg-[#FDECEA] text-[#B42318]' : review ? 'bg-[#f3e8ff] text-[#7e22ce]' : 'bg-brand-soft text-brand')}>{t(fix ? 'code.mode.fix' : review ? 'code.mode.review' : 'code.mode.build')}</span>
        {step.outcome && <span className="rounded-full bg-surface-2 px-2.5 py-1 font-mono text-[12px] text-muted">{step.outcome}</span>}
        {run && <span className={cx('rounded-full px-2.5 py-1 text-[12px] font-semibold', passed === run.results.length ? 'bg-[#E7F6F0] text-[#0B7A5C]' : 'bg-[#FDECEA] text-[#B42318]')}>{t('code.passN', { ok: passed, n: run.results.length })}</span>}
        {timer}
        <span className="flex-1" />
        <div className="hidden @3xl:block">{actions}</div>
        <Button size="sm" variant="ghost" icon={<X className="size-4" />} onClick={onQuit}>{t('sim.quit')}</Button>
      </div>

      {asking && (
        <form className="rounded-2xl border-[1.5px] border-brand bg-brand-soft/50 p-4" onSubmit={(e) => { e.preventDefault(); onType('why', why); }}>
          <p className="flex items-center gap-2 text-[15px] font-bold text-ink"><CheckCircle2 className="size-5 text-[#0B7A5C]" />{t('code.why.title')}</p>
          <label className="mt-1 block text-[14px] text-ink">{t('code.why.lead')}
            <textarea data-obj="why" value={why} onChange={(e) => setWhy(e.target.value)} placeholder={t('code.why.placeholder')} className="mt-2 block min-h-20 w-full rounded-xl border-[1.5px] border-line bg-surface px-3 py-2 text-[14px] text-ink outline-none focus:border-brand" />
          </label>
          <div className="mt-2 flex items-center gap-3">
            <Button type="submit" disabled={why.trim().length < 15}>{t('code.why.send')}</Button>
            {why.trim().length < 15 && <span className="text-[12.5px] text-muted">{t('code.why.short', { n: 15 })}</span>}
          </div>
        </form>
      )}

      {/* Phone and tablet: one panel at a time. */}
      <div className="flex rounded-xl border border-line bg-surface @3xl:hidden" role="tablist">
        {([['job', Ticket, t('code.job')], ['code', Code2, t(review ? 'code.review.diff' : 'code.code')], ['checks', review ? GitPullRequest : CheckCircle2, t(review ? 'code.review.tab' : 'code.checks')]] as const).map(([id, Icon, label]) => (
          <button key={id} type="button" role="tab" aria-selected={tab === id} onClick={() => setTab(id)}
            className={cx('flex h-11 flex-1 items-center justify-center gap-1.5 text-[13.5px] font-semibold', tab === id ? 'text-brand shadow-[inset_0_-2px_0_var(--color-brand)]' : 'text-muted')}>
            <Icon className="size-4" />{label}
          </button>
        ))}
      </div>

      <div className="grid grid-cols-[minmax(0,1fr)] gap-3 @3xl:h-[min(76vh,800px)] @3xl:grid-cols-[minmax(0,1fr)_300px] @3xl:grid-rows-[auto_minmax(0,1fr)] @3xl:[grid-template-areas:'editor_job'_'editor_checks'] @6xl:grid-cols-[280px_minmax(0,1fr)_320px] @6xl:grid-rows-[minmax(0,1fr)] @6xl:[grid-template-areas:'job_editor_checks']">
        <section className={cx('min-w-0 overflow-auto rounded-2xl border border-line bg-surface @3xl:[grid-area:job] @3xl:block @3xl:max-h-[38vh] @6xl:max-h-none', tab === 'job' ? 'block' : 'hidden')} aria-label={t('code.job')}>
          <h2 className="flex h-11 items-center gap-2 border-b border-line px-4 text-[13.5px] font-bold text-ink"><Ticket className="size-4" />{t('code.job')}</h2>
          {jobPanel}
        </section>
        <section className={cx('min-h-[60vh] min-w-0 flex-col @3xl:[grid-area:editor] @3xl:flex @3xl:min-h-0', tab === 'code' ? 'flex' : 'hidden')} aria-label={t('code.code')}>{editorPanel}</section>
        <section className={cx('min-w-0 overflow-auto rounded-2xl border border-line bg-surface @3xl:[grid-area:checks] @3xl:block', tab === 'checks' ? 'block' : 'hidden')} aria-label={t('code.checks')}>
          <h2 className="flex h-11 items-center gap-2 border-b border-line px-4 text-[13.5px] font-bold text-ink">{review ? <GitPullRequest className="size-4" /> : <CheckCircle2 className="size-4" />}{t(review ? 'code.review.tab' : 'code.checks')}</h2>
          {wrong}
          {review && <ReviewSteps review={review} step={step} marked={marked} onType={onType} onRun={() => void check(false)} ran={run !== null} />}
          {(!review || run) && checksPanel}
          {wb.preview && <div className="px-4 pb-4"><Preview preview={wb.preview} got={previewGot} /></div>}
        </section>
      </div>

      {/* Above the learner's bottom menu on a phone (--sw-dock, set by the shell). */}
      <div className="sticky bottom-[calc(var(--sw-dock,0px)+0.5rem)] z-10 flex justify-end rounded-xl border border-line bg-surface p-2 @3xl:hidden">{actions}</div>
    </div>
  );
}

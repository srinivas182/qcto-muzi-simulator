/**
 * P2a-3: the coding job form in Scenario Studio. Experts write a coding job in plain fields — no JSON — then
 * "Fill expected values from the solution" and "Check this job" prove it with the same rules as the checking
 * engine in CI. Its own lazy chunk: it loads only when a coding job opens.
 */
import { lazy, Suspense, useState, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowDown, ArrowUp, CheckCircle2, ClipboardCheck, Loader2, Plus, Sparkles, Trash2, Wand2, XCircle } from 'lucide-react';
import type { NotebookCell, PracticeJobSummary, ScenarioContent, StudioScenarioDetail, Workbench, WorkbenchPreview, WorkbenchReview, WorkbenchTest } from '@simuwork/core';
import { notebookCode } from '../../../sim/workbench/notebookCode';
import type { MessageKey } from '@simuwork/core/locales/en';
import { Button, Card, cx, inputClass, useToast } from '../../../components/ui';
import { api } from '../../../lib/api';
import { useI18n } from '../../../lib/i18n';
import { runInWorker } from '../../../sim/desk/code';
import { runPythonInWorker } from '../../../sim/workbench/pyRunner';
import { runCppForAuthor } from './authorRun';
import { checkJob, fillExpected, fingerprint, parseExpect, showExpect, type CheckLine, type Runner } from './check';

const CodeEditor = lazy(() => import('../../../sim/workbench/Editor'));
type T = ReturnType<typeof useI18n>['t'];
const MODES = ['build', 'fix', 'review'] as const;
const MAX_TESTS = 12;

const blankReview = (): WorkbenchReview => ({
  title: '', author: '', branch: '', description: '', before: '',
  predict: { question: '', call: '', options: ['', ''], answer: 0 }, issues: [], decision: 'request',
});

export interface CheckState { print: string; lines: CheckLine[] }

/** The whole coding job: the task, the code, the checks, and for a review job the pull request and its answers. */
export default function CodingJobForm({ sc, setSc, a, readOnly, dirty, check, onChecked, run: runOverride }: {
  sc: ScenarioContent; setSc: (s: ScenarioContent) => void; a: StudioScenarioDetail; readOnly: boolean; dirty: boolean;
  check: CheckState | null; onChecked: (c: CheckState) => void; run?: Runner;
}) {
  const { t } = useI18n();
  const toast = useToast();
  const [busy, setBusy] = useState<'fill' | 'check' | null>(null);
  const wb = sc.workbench!;
  // P2b-1: each language is checked in the learner's own sandbox for it.
  const run = runOverride ?? (wb.language === 'python' ? runPythonInWorker : wb.language === 'cpp' ? runCppForAuthor : runInWorker);
  const set = (patch: Partial<Workbench>) => setSc({ ...sc, workbench: { ...wb, ...patch } });
  const review = wb.review ?? blankReview();
  const setReview = (patch: Partial<WorkbenchReview>) => set({ review: { ...review, ...patch } });
  const current = check !== null && check.print === fingerprint(sc);

  const fill = async () => {
    setBusy('fill');
    try {
      const r = await fillExpected(wb, run);
      setSc({ ...sc, workbench: r.wb });
      if (r.errors.length > 0) toast(r.errors.join(' '), 'error'); else toast(t('cj.filled'));
    } finally { setBusy(null); }
  };
  // P2d-2: AI suggests new-data sets; the runner keeps the calls the solution answers and sets their values.
  const [suggesting, setSuggesting] = useState(false);
  const suggest = async () => {
    setSuggesting(true);
    try {
      const room = 8 - (wb.fresh ?? []).length;
      const r = await api<{ data: { sets: WorkbenchTest[][] } }>('/platform/code/suggest-data', { method: 'POST', body: {
        language: wb.language, task: wb.task.title, solution: wb.solution ?? '', calls: wb.tests.map((x) => x.call), sets: Math.min(4, room) } });
      if (r.data.sets.length === 0) toast(t('cj.ai.none'), 'error');
      else { set({ fresh: [...(wb.fresh ?? []), ...r.data.sets].slice(0, 8) }); toast(t('cj.ai.added', { n: r.data.sets.length })); }
    } catch (e) {
      toast(e instanceof Error ? e.message : String(e), 'error');
    } finally { setSuggesting(false); }
  };
  const prove = async () => {
    setBusy('check');
    try { onChecked({ print: fingerprint(sc), lines: await checkJob(wb, run) }); } finally { setBusy(null); }
  };

  return (
    <div className="space-y-3">
      <Card className="p-4">
        <div className="flex flex-wrap items-center gap-2">
          <ClipboardCheck className="size-4 text-brand" />
          <p className="mr-auto text-[14px] font-bold text-ink">{t('cj.proveTitle')}</p>
          {!readOnly && <Button size="sm" variant="secondary" icon={<Wand2 className="size-4" />} loading={busy === 'fill'} disabled={busy !== null} onClick={() => void fill()}>{t('cj.fill')}</Button>}
          <Button size="sm" icon={<ClipboardCheck className="size-4" />} loading={busy === 'check'} disabled={busy !== null} onClick={() => void prove()}>{t('cj.check')}</Button>
        </div>
        <p className="mt-1 text-[13px] text-muted">{t('cj.proveLead')}</p>
        {check && (
          <div className="mt-3" aria-live="polite">
            {!current && <p className="mb-2 text-[13px] font-semibold text-[#9A5B00]">{t('cj.stale')}</p>}
            <ul className={cx('space-y-1.5', !current && 'opacity-60')}>
              {check.lines.map((l, i) => (
                <li key={i} className="flex gap-2 text-[13px]">
                  {l.ok ? <CheckCircle2 aria-label={t('cj.okLabel')} className="mt-0.5 size-4 shrink-0 text-[#1E7A46]" /> : <XCircle aria-label={t('cj.failLabel')} className="mt-0.5 size-4 shrink-0 text-[#B42318]" />}
                  <span><span className="font-medium text-ink">{l.what}</span>{l.fix && <span className="block text-muted">{l.fix}</span>}</span>
                </li>
              ))}
            </ul>
            {current && check.lines.every((l) => l.ok) && <p className="mt-2 text-[13px] font-semibold text-[#1E7A46]">{t('cj.allGood')}{dirty ? ` ${t('cj.saveToRecord')}` : ''}</p>}
          </div>
        )}
      </Card>

      <Card className="space-y-3 p-4">
        <fieldset>
          <legend className="mb-1.5 text-[13px] font-semibold text-ink">{t('cj.mode')}</legend>
          <div role="radiogroup" className="inline-flex rounded-xl bg-surface-2 p-1">
            {MODES.map((m) => (
              <button key={m} type="button" role="radio" aria-checked={wb.mode === m} disabled={readOnly || (m === 'review' && !!wb.notebook)}
                onClick={() => set({ mode: m, review: m === 'review' ? (wb.review ?? blankReview()) : null })}
                className={cx('h-9 rounded-lg px-3.5 text-[13px] font-semibold transition', wb.mode === m ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink')}>
                {t(`cj.mode.${m}` as MessageKey)}
              </button>
            ))}
          </div>
          <p className="mt-1.5 text-[12px] text-muted">{t(`cj.modeLead.${wb.mode}` as MessageKey)}</p>
        </fieldset>
        <Field label={t('cj.language')}>
          <select className={inputClass} value={wb.language} disabled={readOnly || !!wb.notebook}
            onChange={(e) => { const language = e.target.value as Workbench['language']; set({ language, file: wb.file.replace(/\.(js|py|cpp)$/, { javascript: '.js', python: '.py', cpp: '.cpp' }[language]) }); }}>
            <option value="javascript">JavaScript</option><option value="python">Python</option><option value="cpp">C++</option>
          </select>
        </Field>
        <Field label={t('cj.taskTitle')} help={t('cj.taskTitleHelp')}><input className={inputClass} maxLength={160} value={wb.task.title} disabled={readOnly} onChange={(e) => set({ task: { ...wb.task, title: e.target.value } })} /></Field>
        <Field label={t('cj.taskDetail')}><textarea rows={2} className={inputClass} maxLength={400} value={wb.task.detail} disabled={readOnly} onChange={(e) => set({ task: { ...wb.task, detail: e.target.value } })} /></Field>
        <div className="grid gap-3 sm:grid-cols-3">
          <Field label={t('cj.topic')}><input className={inputClass} maxLength={160} value={wb.topic} disabled={readOnly} onChange={(e) => set({ topic: e.target.value })} /></Field>
          <Field label={t('cj.file')}><input className={cx(inputClass, 'font-mono')} maxLength={40} value={wb.file} disabled={readOnly} onChange={(e) => set({ file: e.target.value.replace(/[^\w.\-/]/g, '') })} /></Field>
          <Field label={t('cj.lines')}><input className={inputClass} maxLength={40} placeholder="4–8" value={wb.task.lines} disabled={readOnly} onChange={(e) => set({ task: { ...wb.task, lines: e.target.value } })} /></Field>
        </div>
        <Field label={t('cj.outcome')}>
          <select className={inputClass} value={sc.outcome ?? ''} disabled={readOnly} onChange={(e) => setSc({ ...sc, outcome: e.target.value || null })}>
            <option value="">—</option>{a.outcome_details.map((o) => <option key={o.code} value={o.code}>{`${o.code} · ${o.statement}`.slice(0, 110)}</option>)}
          </select>
        </Field>
      </Card>

      <Card className="space-y-3 p-4">
        <SectionTitle title={t('cj.ticketTitle')} lead={t('cj.ticketLead')} />
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label={t('cj.ticketFrom')}><input className={inputClass} maxLength={60} value={wb.ticket?.from ?? ''} disabled={readOnly} onChange={(e) => set({ ticket: { from: e.target.value, role: wb.ticket?.role ?? '', text: wb.ticket?.text ?? '' } })} /></Field>
          <Field label={t('cj.ticketRole')}><input className={inputClass} maxLength={80} value={wb.ticket?.role ?? ''} disabled={readOnly} onChange={(e) => set({ ticket: { from: wb.ticket?.from ?? '', role: e.target.value, text: wb.ticket?.text ?? '' } })} /></Field>
        </div>
        <Field label={t('cj.ticketText')}><textarea rows={3} className={inputClass} maxLength={500} value={wb.ticket?.text ?? ''} disabled={readOnly} onChange={(e) => set({ ticket: { from: wb.ticket?.from ?? '', role: wb.ticket?.role ?? '', text: e.target.value } })} /></Field>
        <TextList label={t('cj.requirements')} lead={t('cj.requirementsLead')} items={wb.requirements} max={8} max_len={200} readOnly={readOnly} t={t} onChange={(requirements) => set({ requirements })} />
        <Field label={t('cj.example')} help={t('cj.exampleHelp')}><input className={cx(inputClass, 'font-mono')} maxLength={400} value={wb.example} disabled={readOnly} onChange={(e) => set({ example: e.target.value })} /></Field>
      </Card>

      {wb.notebook ? (
        <NotebookFields cells={wb.notebook.cells} readOnly={readOnly} t={t}
          onChange={(cells) => set({ notebook: { cells }, starter: notebookCode(cells, 'source'), solution: notebookCode(cells, 'solution') })} />
      ) : (
      <Card className="space-y-3 p-4">
        <SectionTitle title={t('cj.codeTitle')} lead={t('cj.codeLead')} />
        <CodeField key={`s-${wb.language}`} language={wb.language} label={t(`cj.starter.${wb.mode}` as MessageKey)} value={wb.starter} readOnly={readOnly} onChange={(starter) => set({ starter })} />
        <CodeField key={`r-${wb.language}`} language={wb.language} label={t('cj.solution')} help={t('cj.solutionHelp')} value={wb.solution ?? ''} readOnly={readOnly} onChange={(solution) => set({ solution })} />
        {!readOnly && wb.language === 'python' && wb.mode !== 'review' && (
          <Button size="sm" variant="secondary" onClick={() => {
            // P2b-2: turn the job into a notebook, starting with its code as the learner's cell.
            const cells: NotebookCell[] = [{ kind: 'text', text: wb.task.title }, { kind: 'code', source: wb.starter, edit: true, solution: wb.solution ?? '' }];
            set({ notebook: { cells } });
          }}>{t('cj.nb.make')}</Button>
        )}
      </Card>
      )}

      {wb.mode === 'review' && <ReviewFields review={review} branch={wb.starter} language={wb.language} readOnly={readOnly} t={t} onChange={setReview} />}

      <Card className="space-y-4 p-4">
        <SectionTitle title={t('cj.checksTitle')} lead={t('cj.checksLead')} />
        <Checks label={t('cj.visible')} lead={t('cj.visibleLead')} tests={wb.tests} readOnly={readOnly} t={t} onChange={(tests) => set({ tests })} />
        <Checks label={t('cj.hidden')} lead={t('cj.hiddenLead')} tests={wb.hidden} readOnly={readOnly} t={t} onChange={(hidden) => set({ hidden })} />
        <div className="space-y-3 border-t border-line pt-3">
          <SectionTitle title={t('cj.freshTitle')} lead={t('cj.freshLead')} />
          {(wb.fresh ?? []).map((setTests, i) => (
            <Checks key={i} label={t('cj.freshSet', { n: i + 1 })} tests={setTests} readOnly={readOnly} t={t}
              onChange={(tests) => set({ fresh: (wb.fresh ?? []).map((x, j) => (j === i ? tests : x)) })}
              onRemove={() => set({ fresh: (wb.fresh ?? []).filter((_, j) => j !== i) })} />
          ))}
          {!readOnly && (wb.fresh ?? []).length < 8 && (
            <Button size="sm" variant="secondary" icon={<Plus className="size-4" />} disabled={wb.tests.length === 0}
              onClick={() => set({ fresh: [...(wb.fresh ?? []), wb.tests.map((x) => ({ ...x, expect: null }))] })}>{t('cj.addFresh')}</Button>
          )}
          {!readOnly && !wb.notebook && (wb.fresh ?? []).length < 8 && (
            <Button size="sm" variant="secondary" className="ml-2" icon={suggesting ? <Loader2 className="size-4 animate-spin" /> : <Sparkles className="size-4" />}
              disabled={suggesting || wb.tests.length === 0 || !(wb.solution ?? '').trim()} title={t('cj.ai.lead')} onClick={() => void suggest()}>{t('cj.ai.suggest')}</Button>
          )}
        </div>
      </Card>

      <Card className="space-y-3 p-4">
        <TextList label={t('cj.hints')} lead={t('cj.hintsLead')} items={wb.hints} max={3} max_len={300} readOnly={readOnly} t={t} onChange={(hints) => set({ hints })} />
      </Card>

      <PreviewFields preview={wb.preview ?? null} readOnly={readOnly} t={t} onChange={(preview) => set({ preview })} />
      {(wb.mode === 'build' || wb.mode === 'fix') && !wb.notebook && <PracticePool id={a.id} t={t} />}
    </div>
  );
}

/** P2d-2: the AI practice jobs made from this job for learners (counts only), with Retire. */
function PracticePool({ id, t }: { id: string; t: T }) {
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['practice-jobs', id], queryFn: () => api<{ data: PracticeJobSummary[] }>(`/platform/simulators/${id}/practice-jobs`) });
  const retire = useMutation({
    mutationFn: (job: string) => api(`/platform/practice-jobs/${job}/retire`, { method: 'POST', body: {} }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['practice-jobs', id] }),
  });
  const list = q.data?.data ?? [];
  if (list.length === 0) return null;
  const live = list.filter((j) => j.current && !j.retired_at);
  return (
    <Card className="space-y-3 p-4">
      <SectionTitle title={t('cj.pool.title', { n: live.length })} lead={t('cj.pool.lead')} />
      <ul className="divide-y divide-line">
        {list.map((j) => (
          <li key={j.id} className="flex flex-wrap items-center gap-3 py-2">
            <div className="min-w-0 flex-1">
              <p className={cx('text-[13.5px] font-semibold', j.retired_at || !j.current ? 'text-muted line-through' : 'text-ink')}>{j.title}</p>
              <p className="text-[12px] text-muted">{t('cj.pool.meta', { mode: j.mode, served: j.served, targets: j.targets.join(', ') || '—' })}</p>
            </div>
            {!j.retired_at && j.current && <Button size="sm" variant="ghost" disabled={retire.isPending} onClick={() => retire.mutate(j.id)}>{t('cj.pool.retire')}</Button>}
          </li>
        ))}
      </ul>
    </Card>
  );
}

/** P2b-2: a notebook's cells: text that explains, given code (field data), and the learner's cells with their solutions. */
function NotebookFields({ cells, readOnly, t, onChange }: { cells: NotebookCell[]; readOnly: boolean; t: T; onChange: (c: NotebookCell[]) => void }) {
  const setCell = (i: number, c: NotebookCell) => onChange(cells.map((x, j) => (j === i ? c : x)));
  const move = (i: number, d: -1 | 1) => { const n = [...cells]; const [x] = n.splice(i, 1); n.splice(i + d, 0, x!); onChange(n); };
  const add = (c: NotebookCell) => onChange([...cells, c]);
  return (
    <Card className="space-y-3 p-4">
      <SectionTitle title={t('cj.nb.title')} lead={t('cj.nb.lead')} />
      {cells.map((c, i) => (
        <div key={i} className="space-y-2 rounded-xl border border-line p-3">
          <div className="flex items-center gap-1">
            <span className="mr-auto text-[12px] font-bold text-muted">{i + 1}. {t(c.kind === 'text' ? 'cj.nb.text' : c.edit ? 'cj.nb.mine' : 'cj.nb.given')}</span>
            {!readOnly && (
              <>
                <IconButton label={t('ls.up')} onClick={() => i > 0 && move(i, -1)}><ArrowUp className="size-4" /></IconButton>
                <IconButton label={t('ls.down')} onClick={() => i < cells.length - 1 && move(i, 1)}><ArrowDown className="size-4" /></IconButton>
                <IconButton label={t('ls.remove')} onClick={() => onChange(cells.filter((_, j) => j !== i))}><Trash2 className="size-4" /></IconButton>
              </>
            )}
          </div>
          {c.kind === 'text' ? <textarea aria-label={`${t('cj.nb.text')} ${i + 1}`} rows={3} className={inputClass} maxLength={4000} value={c.text} disabled={readOnly} onChange={(e) => setCell(i, { ...c, text: e.target.value })} />
            : c.edit ? (
              <>
                <CodeField key={`c${i}s`} language="python" label={t('cj.nb.start')} value={c.source} readOnly={readOnly} onChange={(source) => setCell(i, { ...c, source })} />
                <CodeField key={`c${i}r`} language="python" label={t('cj.solution')} value={c.solution ?? ''} readOnly={readOnly} onChange={(solution) => setCell(i, { ...c, solution })} />
              </>
            ) : <CodeField key={`c${i}g`} language="python" label={t('cj.nb.given')} value={c.source} readOnly={readOnly} onChange={(source) => setCell(i, { ...c, source })} />}
        </div>
      ))}
      {!readOnly && cells.length < 24 && (
        <div className="flex flex-wrap gap-2">
          <Button size="sm" variant="secondary" icon={<Plus className="size-4" />} onClick={() => add({ kind: 'text', text: '' })}>{t('cj.nb.text')}</Button>
          <Button size="sm" variant="secondary" icon={<Plus className="size-4" />} onClick={() => add({ kind: 'code', source: '', edit: false })}>{t('cj.nb.given')}</Button>
          <Button size="sm" variant="secondary" icon={<Plus className="size-4" />} onClick={() => add({ kind: 'code', source: '', edit: true, solution: '' })}>{t('cj.nb.mine')}</Button>
        </div>
      )}
    </Card>
  );
}

function ReviewFields({ review, branch, language, readOnly, t, onChange }: { review: WorkbenchReview; branch: string; language: Workbench['language']; readOnly: boolean; t: T; onChange: (p: Partial<WorkbenchReview>) => void }) {
  const p = review.predict;
  const issues = review.issues ?? [];
  const setPredict = (x: Partial<WorkbenchReview['predict']>) => onChange({ predict: { ...p, ...x } });
  return (
    <Card className="space-y-3 p-4">
      <SectionTitle title={t('cj.reviewTitle')} lead={t('cj.reviewLead')} />
      <div className="grid gap-3 sm:grid-cols-3">
        <Field label={t('cj.prTitle')}><input className={inputClass} maxLength={160} value={review.title} disabled={readOnly} onChange={(e) => onChange({ title: e.target.value })} /></Field>
        <Field label={t('cj.prAuthor')}><input className={inputClass} maxLength={60} value={review.author} disabled={readOnly} onChange={(e) => onChange({ author: e.target.value })} /></Field>
        <Field label={t('cj.prBranch')}><input className={cx(inputClass, 'font-mono')} maxLength={60} value={review.branch} disabled={readOnly} onChange={(e) => onChange({ branch: e.target.value })} /></Field>
      </div>
      <Field label={t('cj.prDescription')}><textarea rows={2} className={inputClass} maxLength={600} value={review.description} disabled={readOnly} onChange={(e) => onChange({ description: e.target.value })} /></Field>
      <CodeField key={`b-${language}`} language={language} label={t('cj.before')} value={review.before} readOnly={readOnly} onChange={(before) => onChange({ before })} />

      <fieldset className="space-y-2 rounded-xl border border-line p-3">
        <legend className="px-1 text-[13px] font-semibold text-ink">{t('cj.predict')}</legend>
        <Field label={t('cj.predictQuestion')}><input className={inputClass} maxLength={200} value={p.question} disabled={readOnly} onChange={(e) => setPredict({ question: e.target.value })} /></Field>
        <Field label={t('cj.predictCall')} help={t('cj.predictCallHelp')}><input className={cx(inputClass, 'font-mono')} maxLength={400} value={p.call} disabled={readOnly} onChange={(e) => setPredict({ call: e.target.value })} /></Field>
        <p className="text-[13px] font-semibold text-ink">{t('cj.predictOptions')}</p>
        {p.options.map((o, i) => (
          <div key={i} className="flex items-center gap-2">
            <input type="radio" aria-label={t('cj.rightOption', { n: i + 1 })} name="cj-predict" className="size-4 accent-[var(--brand-primary)]" checked={(p.answer ?? 0) === i} disabled={readOnly} onChange={() => setPredict({ answer: i })} />
            <input aria-label={t('cj.option', { n: i + 1 })} className={cx(inputClass, 'font-mono')} maxLength={80} value={o} disabled={readOnly} onChange={(e) => setPredict({ options: p.options.map((x, j) => (j === i ? e.target.value : x)) })} />
            {!readOnly && p.options.length > 2 && <IconButton label={t('ls.remove')} onClick={() => setPredict({ options: p.options.filter((_, j) => j !== i), answer: shiftAnswer(p.answer ?? 0, i) })}><Trash2 className="size-4" /></IconButton>}
          </div>
        ))}
        {!readOnly && p.options.length < 5 && <Button size="sm" variant="ghost" icon={<Plus className="size-4" />} onClick={() => setPredict({ options: [...p.options, ''] })}>{t('ss.addOption')}</Button>}
      </fieldset>

      <fieldset>
        <legend className="mb-1 text-[13px] font-semibold text-ink">{t('cj.issues')} <span className="font-normal text-muted">{t('cj.issuesLead')}</span></legend>
        {branch.trim() === '' ? <p className="text-[13px] text-muted">{t('cj.issuesEmpty')}</p> : (
          <ol className="max-h-72 overflow-auto rounded-xl bg-[#0f1720] py-2 font-mono text-[12.5px] text-[#d7e0ea]">
            {branch.split('\n').map((line, i) => {
              const n = i + 1;
              const on = issues.includes(n);
              return (
                <li key={n}>
                  <button type="button" aria-pressed={on} disabled={readOnly} onClick={() => onChange({ issues: on ? issues.filter((x) => x !== n) : [...issues, n].sort((x, y) => x - y) })}
                    className={cx('flex w-full gap-3 px-3 text-left hover:bg-white/5', on && 'bg-[#B42318]/35')}>
                    <span className="w-6 shrink-0 select-none text-right text-[#7d8a99]">{n}</span><span className="whitespace-pre">{line || ' '}</span>
                  </button>
                </li>
              );
            })}
          </ol>
        )}
      </fieldset>

      <fieldset className="flex flex-wrap items-center gap-4 text-[13px]">
        <legend className="mb-1 text-[13px] font-semibold text-ink">{t('cj.decision')}</legend>
        {(['request', 'approve'] as const).map((d) => (
          <label key={d} className="flex items-center gap-1.5 text-ink">
            <input type="radio" name="cj-decision" className="size-4 accent-[var(--brand-primary)]" checked={(review.decision ?? 'request') === d} disabled={readOnly} onChange={() => onChange({ decision: d })} />
            {t(`cj.decision.${d}` as MessageKey)}
          </label>
        ))}
      </fieldset>
    </Card>
  );
}

function PreviewFields({ preview, readOnly, t, onChange }: { preview: WorkbenchPreview | null; readOnly: boolean; t: T; onChange: (p: WorkbenchPreview | null) => void }) {
  const set = (x: Partial<WorkbenchPreview>) => onChange({ ...(preview ?? { kind: 'receipt', title: '', call: '', lines: [] }), ...x });
  return (
    <Card className="space-y-3 p-4">
      <SectionTitle title={t('cj.previewTitle')} lead={t('cj.previewLead')} />
      <Field label={t('cj.previewKind')}>
        <select className={inputClass} value={preview?.kind ?? ''} disabled={readOnly} onChange={(e) => (e.target.value === '' ? onChange(null) : set({ kind: e.target.value as WorkbenchPreview['kind'] }))}>
          <option value="">{t('cj.previewNone')}</option><option value="receipt">{t('cj.previewReceipt')}</option><option value="board">{t('cj.previewBoard')}</option>
        </select>
      </Field>
      {preview && (
        <>
          <div className="grid gap-3 sm:grid-cols-2">
            <Field label={t('cj.previewHeading')}><input className={inputClass} maxLength={80} value={preview.title} disabled={readOnly} onChange={(e) => set({ title: e.target.value })} /></Field>
            <Field label={t('cj.previewCall')}><input className={cx(inputClass, 'font-mono')} maxLength={400} value={preview.call} disabled={readOnly} onChange={(e) => set({ call: e.target.value })} /></Field>
          </div>
          {preview.kind === 'receipt' && (
            <fieldset className="space-y-2">
              <legend className="mb-1 text-[13px] font-semibold text-ink">{t('cj.previewLines')}</legend>
              {preview.lines.map((l, i) => (
                <div key={i} className="flex gap-2">
                  <input aria-label={t('cj.previewLabel', { n: i + 1 })} className={inputClass} maxLength={60} value={l.label} disabled={readOnly} onChange={(e) => set({ lines: preview.lines.map((x, j) => (j === i ? { ...x, label: e.target.value } : x)) })} />
                  <input aria-label={t('cj.previewValue', { n: i + 1 })} className={cx(inputClass, 'w-36')} maxLength={30} value={l.value} disabled={readOnly} onChange={(e) => set({ lines: preview.lines.map((x, j) => (j === i ? { ...x, value: e.target.value } : x)) })} />
                  {!readOnly && <IconButton label={t('ls.remove')} onClick={() => set({ lines: preview.lines.filter((_, j) => j !== i) })}><Trash2 className="size-4" /></IconButton>}
                </div>
              ))}
              {!readOnly && preview.lines.length < 12 && <Button size="sm" variant="ghost" icon={<Plus className="size-4" />} onClick={() => set({ lines: [...preview.lines, { label: '', value: '' }] })}>{t('cj.addLine')}</Button>}
            </fieldset>
          )}
        </>
      )}
    </Card>
  );
}

/** A list of checks: a name, the call made in the learner's code, and the value it must give. */
function Checks({ label, lead, tests, readOnly, t, onChange, onRemove }: {
  label: string; lead?: string; tests: WorkbenchTest[]; readOnly: boolean; t: T; onChange: (x: WorkbenchTest[]) => void; onRemove?: () => void;
}) {
  const setRow = (i: number, x: Partial<WorkbenchTest>) => onChange(tests.map((r, j) => (j === i ? { ...r, ...x } : r)));
  return (
    <fieldset className="space-y-2">
      <legend className="flex w-full items-center gap-2 text-[13px] font-semibold text-ink">
        <span>{label} {lead && <span className="font-normal text-muted">{lead}</span>}</span>
        {!readOnly && onRemove && <span className="ml-auto"><IconButton label={t('cj.removeSet')} onClick={onRemove}><Trash2 className="size-4" /></IconButton></span>}
      </legend>
      {tests.length > 0 && (
        <div className="hidden grid-cols-[1fr_1.2fr_1fr_2rem] gap-2 px-0.5 text-[12px] font-semibold text-muted sm:grid">
          <span>{t('cj.checkName')}</span><span>{t('cj.checkCall')}</span><span>{t('cj.checkExpect')}</span><span />
        </div>
      )}
      {tests.map((x, i) => (
        <div key={i} className="grid gap-2 rounded-xl border border-line p-2 sm:grid-cols-[1fr_1.2fr_1fr_2rem] sm:border-0 sm:p-0">
          <input aria-label={`${t('cj.checkName')} ${i + 1}`} className={inputClass} maxLength={120} value={x.name} disabled={readOnly} onChange={(e) => setRow(i, { name: e.target.value })} />
          <input aria-label={`${t('cj.checkCall')} ${i + 1}`} className={cx(inputClass, 'font-mono')} maxLength={400} value={x.call} disabled={readOnly} placeholder="total([12, 5])" onChange={(e) => setRow(i, { call: e.target.value })} />
          <ExpectInput key={showExpect(x.expect)} label={`${t('cj.checkExpect')} ${i + 1}`} value={x.expect} readOnly={readOnly} onChange={(expect) => setRow(i, { expect })} />
          {!readOnly ? <IconButton label={t('ls.remove')} onClick={() => onChange(tests.filter((_, j) => j !== i))}><Trash2 className="size-4" /></IconButton> : <span />}
        </div>
      ))}
      {!readOnly && tests.length < MAX_TESTS && <Button size="sm" variant="ghost" icon={<Plus className="size-4" />} onClick={() => onChange([...tests, { name: '', call: '', expect: null }])}>{t('cj.addCheck')}</Button>}
    </fieldset>
  );
}

/** The expected value as typed: JSON when it parses (12.5, [1, 2], "text"), committed when the field is left. */
function ExpectInput({ label, value, readOnly, onChange }: { label: string; value: unknown; readOnly: boolean; onChange: (v: unknown) => void }) {
  const [text, setText] = useState(showExpect(value));
  return <input aria-label={label} className={cx(inputClass, 'font-mono')} value={text} disabled={readOnly} placeholder="—" onChange={(e) => setText(e.target.value)} onBlur={() => { const v = parseExpect(text); if (showExpect(v) !== showExpect(value)) onChange(v); }} />;
}

function CodeField({ label, help, value, readOnly, onChange, language }: { label: string; help?: string; value: string; readOnly: boolean; onChange: (v: string) => void; language: Workbench['language'] }) {
  return (
    <div>
      <p className="mb-1.5 text-[13px] font-semibold text-ink">{label}</p>
      {readOnly ? <pre className="max-h-72 overflow-auto rounded-xl bg-[#0f1720] p-3 font-mono text-[12.5px] text-[#d7e0ea]">{value}</pre> : (
        <div className="h-64 overflow-hidden rounded-xl bg-[#0f1720]">
          <Suspense fallback={<textarea aria-label={label} className="size-full bg-transparent p-3 font-mono text-[12.5px] text-[#d7e0ea]" value={value} onChange={(e) => onChange(e.target.value)} />}>
            <CodeEditor value={value} onChange={onChange} onRun={noop} mark={null} label={label} language={language} />
          </Suspense>
        </div>
      )}
      {help && <p className="mt-1 text-[12px] text-muted">{help}</p>}
    </div>
  );
}
const noop = () => undefined;
/** The right option after option `removed` is taken out: later ones move up; the removed one falls back to the first. */
const shiftAnswer = (answer: number, removed: number) => (answer > removed ? answer - 1 : answer === removed ? 0 : answer);

function TextList({ label, lead, items, max, max_len, readOnly, t, onChange }: { label: string; lead: string; items: string[]; max: number; max_len: number; readOnly: boolean; t: T; onChange: (x: string[]) => void }) {
  return (
    <fieldset className="space-y-2">
      <legend className="mb-1 text-[13px] font-semibold text-ink">{label} <span className="font-normal text-muted">{lead}</span></legend>
      {items.map((x, i) => (
        <div key={i} className="flex items-center gap-2">
          <input aria-label={`${label} ${i + 1}`} className={inputClass} maxLength={max_len} value={x} disabled={readOnly} onChange={(e) => onChange(items.map((y, j) => (j === i ? e.target.value : y)))} />
          {!readOnly && <IconButton label={t('ls.remove')} onClick={() => onChange(items.filter((_, j) => j !== i))}><Trash2 className="size-4" /></IconButton>}
        </div>
      ))}
      {!readOnly && items.length < max && <Button size="sm" variant="ghost" icon={<Plus className="size-4" />} onClick={() => onChange([...items, ''])}>{t('cj.addItem')}</Button>}
    </fieldset>
  );
}

function SectionTitle({ title, lead }: { title: string; lead: string }) {
  return <div><p className="text-[14px] font-bold text-ink">{title}</p><p className="mt-0.5 text-[13px] text-muted">{lead}</p></div>;
}

function Field({ label, help, children }: { label: string; help?: string; children: ReactNode }) {
  return <label className="block"><span className="mb-1.5 block text-[13px] font-semibold text-ink">{label}</span>{children}{help && <span className="mt-1 block text-[12px] text-muted">{help}</span>}</label>;
}

function IconButton({ label, onClick, children }: { label: string; onClick: () => void; children: ReactNode }) {
  return <button type="button" aria-label={label} title={label} onClick={onClick} className="grid size-8 place-items-center rounded-lg text-muted hover:bg-surface-2 hover:text-ink">{children}</button>;
}

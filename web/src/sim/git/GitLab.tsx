/**
 * P2b-3: the Git simulator. A terminal, the repository's files (edited as in a real editor), a live commit graph,
 * and the job's goals. Any route that meets every goal passes: the goals are checked on the end state, not on the
 * commands typed. Practice shows which goals are met as you go; a real job shows them only when you check.
 */
import { useMemo, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';
import { CheckCircle2, Circle, FileCode2, GitBranch, Lightbulb, Save, Terminal, Ticket, X } from 'lucide-react';
import type { GitLevel, ScenarioStep, SimMode } from '@simuwork/core';
import { Button, cx } from '../../components/ui';
import { registerEnglish, useI18n } from '../../lib/i18n';
import enCode from 'virtual:locale/en/code';
import type { MessageKey } from '@simuwork/core/locales/en';
import { edit, goalMet, HELP, headId, run, startState, type GitState } from './engine';
import { Graph } from './Graph';

registerEnglish(enCode);

type Line = { kind: 'in' | 'out' | 'err'; text: string };

export default function GitLab({ level, step, mode, hintsUsed, timer, onHint, onType, onQuit }: {
  level: GitLevel; step: ScenarioStep; mode: SimMode; hintsUsed: number; timer?: ReactNode;
  onHint: () => void; onType: (object: string, text: string) => void; onQuit: () => void;
}) {
  const { t } = useI18n();
  const [s, setS] = useState<GitState>(() => startState(level.start));
  const [lines, setLines] = useState<Line[]>([{ kind: 'out', text: t('code.git.welcome') }]);
  const [input, setInput] = useState('');
  const [history, setHistory] = useState<string[]>([]);
  const [hi, setHi] = useState(-1);
  const [open, setOpen] = useState<string | null>(null);
  const [draft, setDraft] = useState('');
  const [tab, setTab] = useState<'term' | 'files' | 'job'>('term');
  const [checked, setChecked] = useState(false);
  const term = useRef<HTMLDivElement>(null);
  const practice = mode === 'practice';
  const met = useMemo(() => level.goals.map((g) => goalMet(s, g)), [s, level.goals]);
  const showMet = practice || checked;

  const submit = () => {
    const line = input.trim();
    if (!line) return;
    setInput('');
    setHistory((h) => [...h, line]);
    setHi(-1);
    if (line === 'clear') { setLines([]); return; }
    if (line === 'help') { setLines((l): Line[] => [...l, { kind: 'in', text: line }, { kind: 'out', text: HELP }]); return; }
    const r = run(s, line);
    setS(r.state);
    setLines((l): Line[] => [...l, { kind: 'in' as const, text: line }, ...r.out.filter(Boolean).map((text) => ({ kind: r.ok ? 'out' as const : 'err' as const, text }))].slice(-200));
    requestAnimationFrame(() => term.current?.scrollTo({ top: term.current.scrollHeight }));
  };
  const key = (e: KeyboardEvent<HTMLInputElement>) => {
    if (e.key === 'Enter') { e.preventDefault(); submit(); }
    if (e.key === 'ArrowUp' && history.length) { e.preventDefault(); const i = hi < 0 ? history.length - 1 : Math.max(0, hi - 1); setHi(i); setInput(history[i]!); }
    if (e.key === 'ArrowDown' && hi >= 0) { e.preventDefault(); const i = hi + 1; if (i >= history.length) { setHi(-1); setInput(''); } else { setHi(i); setInput(history[i]!); } }
  };
  const check = () => {
    setChecked(true);
    const n = met.filter(Boolean).length;
    onType('git', n === met.length ? 'pass' : `fail:${n}/${met.length}`);
  };

  // What the file list shows beside each file, as git status would.
  const tree = s.commits[headId(s) ?? '']?.tree ?? {};
  const mark = (p: string) => (!(p in tree) && !(p in s.index) ? 'U' : s.files[p] !== s.index[p] ? 'M' : s.index[p] !== tree[p] ? 'S' : '');
  const conflicted = (p: string) => (s.files[p] ?? '').includes('<<<<<<<');
  const hints = step.hints.slice(0, hintsUsed);

  const jobPanel = (
    <div className="space-y-4 p-4">
      {level.ticket && (
        <div className="rounded-xl border border-line bg-surface-2 p-3">
          <p className="text-[14px] font-bold text-ink">{level.ticket.from}</p>
          {level.ticket.role && <p className="text-[12px] text-muted">{level.ticket.role}</p>}
          <p className="mt-2 text-[14px] leading-relaxed text-ink">“{level.ticket.text}”</p>
        </div>
      )}
      <div>
        <p className="mb-1.5 text-[12px] font-bold text-muted">{t('code.git.goals')}</p>
        <ul className="space-y-1.5" aria-live="polite">
          {level.goals.map((g, i) => (
            <li key={i} className="flex items-start gap-2 text-[13.5px] text-ink">
              {showMet && met[i] ? <CheckCircle2 aria-label={t('code.git.met')} className="mt-0.5 size-4 shrink-0 text-[#0B7A5C]" /> : <Circle aria-label={t('code.git.notMet')} className="mt-0.5 size-4 shrink-0 text-muted" />}
              <span>{goalText(g, t)}</span>
            </li>
          ))}
        </ul>
      </div>
      {level.requirements.length > 0 && (
        <ul className="list-disc space-y-1 pl-5 text-[13.5px] leading-relaxed text-ink">{level.requirements.map((r) => <li key={r}>{r}</li>)}</ul>
      )}
      {practice && hints.map((h, i) => <p key={i} className="flex gap-2 text-[13.5px] text-ink"><Lightbulb className="mt-0.5 size-4 shrink-0 text-[#d97706]" />{h}</p>)}
    </div>
  );

  const terminal = (
    <div className="flex min-h-0 flex-1 flex-col overflow-hidden rounded-2xl border border-[#1d2147] bg-[#0b0e20]">
      <div className="flex items-start gap-3 border-b border-[#262b52] bg-[#1b1f45] px-4 py-3">
        <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-[#f05133]"><GitBranch className="size-5 text-white" /></span>
        <div className="min-w-0">
          <p className="text-[11.5px] font-bold tracking-wide text-[#ffb59f]">{t('code.git.task')}</p>
          <p className="mt-0.5 text-[15px] font-bold leading-snug text-white">{level.task.title}</p>
          {level.task.detail && <p className="mt-1 text-[13px] text-[#aab0d6]">{level.task.detail}</p>}
        </div>
      </div>
      <div ref={term} className="min-h-[220px] flex-1 overflow-auto p-3 font-mono text-[12.5px] leading-relaxed" role="log" aria-label={t('code.git.terminal')}>
        {lines.map((l, i) => (
          <pre key={i} className={cx('whitespace-pre-wrap break-words', l.kind === 'in' ? 'text-[#8ee6b4]' : l.kind === 'err' ? 'text-[#ff8fa3]' : 'text-[#c3c8e8]')}>
            {l.kind === 'in' ? `${s.head} $ ${l.text}` : l.text}
          </pre>
        ))}
      </div>
      <label className="flex items-center gap-2 border-t border-[#262b52] bg-[#13173a] px-3 py-2 font-mono text-[13px]">
        <span className="shrink-0 text-[#8ee6b4]">{s.head}{s.merging ? '|MERGING' : ''} $</span>
        <input data-obj="git" aria-label={t('code.git.command')} value={input} onChange={(e) => setInput(e.target.value)} onKeyDown={key}
          autoCapitalize="off" autoCorrect="off" spellCheck={false} placeholder="git status"
          className="min-w-0 flex-1 bg-transparent text-[#e6e8f5] outline-none placeholder:text-[#4d5585]" />
      </label>
    </div>
  );

  const files = (
    <div className="space-y-3 p-4">
      <ul className="space-y-1">
        {Object.keys(s.files).sort().map((p) => (
          <li key={p}>
            <button type="button" onClick={() => { setOpen(p); setDraft(s.files[p] ?? ''); }}
              className={cx('flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-left text-[13.5px] hover:bg-surface-2', open === p && 'bg-surface-2')}>
              <FileCode2 className="size-4 text-muted" /><span className="flex-1 font-mono">{p}</span>
              {conflicted(p) && <span className="rounded bg-[#FDECEA] px-1.5 text-[11px] font-bold text-[#B42318]">{t('code.git.conflict')}</span>}
              {mark(p) && !conflicted(p) && <span className="font-mono text-[12px] font-bold text-[#B45309]" title={t(`code.git.mark.${mark(p)}` as MessageKey)}>{mark(p)}</span>}
            </button>
          </li>
        ))}
      </ul>
      {open !== null && (
        <div className="space-y-2">
          <textarea aria-label={t('code.git.editing', { file: open })} value={draft} onChange={(e) => setDraft(e.target.value)} spellCheck={false} rows={12}
            className="block w-full rounded-xl border border-line bg-[#0f1226] p-3 font-mono text-[12.5px] leading-relaxed text-[#e6e8f5] outline-none focus:border-brand" />
          <div className="flex gap-2">
            <Button size="sm" icon={<Save className="size-4" />} onClick={() => { setS((x) => edit(x, open, draft)); setOpen(null); }}>{t('code.git.save')}</Button>
            <Button size="sm" variant="ghost" onClick={() => setOpen(null)}>{t('common.cancel')}</Button>
          </div>
        </div>
      )}
      <div>
        <p className="mb-1.5 text-[12px] font-bold text-muted">{t('code.git.history')}</p>
        <Graph state={s} />
      </div>
    </div>
  );

  const done = met.every(Boolean);
  return (
    <div className="@container flex min-w-0 flex-col gap-3">
      <div className="flex flex-wrap items-center gap-2">
        <span className="rounded-full bg-[#FFEDE8] px-2.5 py-1 text-[12px] font-semibold text-[#B4321A]">Git</span>
        {step.outcome && <span className="rounded-full bg-surface-2 px-2.5 py-1 font-mono text-[12px] text-muted">{step.outcome}</span>}
        {showMet && <span className={cx('rounded-full px-2.5 py-1 text-[12px] font-semibold', done ? 'bg-[#E7F6F0] text-[#0B7A5C]' : 'bg-surface-2 text-muted')}>{t('code.git.goalsN', { ok: met.filter(Boolean).length, n: met.length })}</span>}
        {timer}
        <span className="flex-1" />
        {practice && step.hints.length > hintsUsed && <Button variant="ghost" icon={<Lightbulb className="size-4" />} onClick={onHint}>{t('code.hint')}</Button>}
        <Button icon={<CheckCircle2 className="size-4" />} onClick={check}>{t('code.git.check')}</Button>
        <Button size="sm" variant="ghost" icon={<X className="size-4" />} onClick={onQuit}>{t('sim.quit')}</Button>
      </div>
      {checked && !done && <p role="alert" className="rounded-xl bg-[#FDECEA] px-3 py-2 text-[13.5px] font-semibold text-[#B42318]">{t('code.git.notYet')}</p>}

      <div className="flex rounded-xl border border-line bg-surface @3xl:hidden" role="tablist">
        {([['job', Ticket, t('code.job')], ['term', Terminal, t('code.git.terminal')], ['files', FileCode2, t('code.git.files')]] as const).map(([id, Icon, label]) => (
          <button key={id} type="button" role="tab" aria-selected={tab === id} onClick={() => setTab(id)}
            className={cx('flex h-11 flex-1 items-center justify-center gap-1.5 text-[13.5px] font-semibold', tab === id ? 'text-brand shadow-[inset_0_-2px_0_var(--color-brand)]' : 'text-muted')}>
            <Icon className="size-4" />{label}
          </button>
        ))}
      </div>

      <div className="grid grid-cols-[minmax(0,1fr)] gap-3 @3xl:h-[min(76vh,760px)] @3xl:grid-cols-[minmax(0,1fr)_320px] @6xl:grid-cols-[280px_minmax(0,1fr)_340px]">
        <section className={cx('min-w-0 overflow-auto rounded-2xl border border-line bg-surface @3xl:hidden @6xl:block', tab === 'job' ? 'block' : 'hidden')} aria-label={t('code.job')}>{jobPanel}</section>
        <section className={cx('min-h-[60vh] min-w-0 flex-col @3xl:flex @3xl:min-h-0', tab === 'term' ? 'flex' : 'hidden')} aria-label={t('code.git.terminal')}>{terminal}</section>
        <section className={cx('min-w-0 overflow-auto rounded-2xl border border-line bg-surface @3xl:block', tab === 'files' ? 'block' : 'hidden')} aria-label={t('code.git.files')}>
          <div className="hidden @3xl:block @6xl:hidden">{jobPanel}</div>
          {files}
        </section>
      </div>
    </div>
  );
}

type T = ReturnType<typeof useI18n>['t'];
function goalText(g: GitLevel['goals'][number], t: T): string {
  switch (g.kind) {
    case 'committed': return g.contains ? t('code.git.g.committedHas', { path: g.path, text: g.contains, branch: g.branch ?? 'HEAD' }) : t('code.git.g.committed', { path: g.path, branch: g.branch ?? 'HEAD' });
    case 'clean': return t('code.git.g.clean');
    case 'branch': return t('code.git.g.branch', { name: g.name });
    case 'no-branch': return t('code.git.g.noBranch', { name: g.name });
    case 'on': return t('code.git.g.on', { name: g.name });
    case 'merged': return t('code.git.g.merged', { from: g.from, into: g.into });
    case 'pushed': return t('code.git.g.pushed', { branch: g.branch });
    case 'pr': return t(g.merged ? 'code.git.g.prMerged' : 'code.git.g.pr', { branch: g.branch });
    case 'no-markers': return t('code.git.g.noMarkers');
    case 'remote-has': return t('code.git.g.remoteHas', { branch: g.branch, path: g.path, text: g.contains });
  }
}

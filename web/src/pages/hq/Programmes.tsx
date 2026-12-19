import { useMemo, useState } from 'react';
import { Link, useNavigate } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, MessageSquare, Minus, Plus, Sparkles, Upload } from 'lucide-react';
import type { ProgrammeSummary } from '@simuwork/core';
import { Button, Card, cx, Drawer, inputClass, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { can, useSession } from '../../lib/session';
import { BuildProgress } from './BuildProgress';

type Status = 'ready' | 'partly' | 'missing';
type PStatus = 'live' | 'building' | 'in_review' | 'paused' | 'needs_curriculum';
interface Topic { number: number; title: string; lessons: number; simulators: number; questions: number; videos: number; guided: boolean; practice: number; job: number; bank: number; validated: number; comments: number; status: Status }
interface Totals { lessons: number; videos: number; simulators: number; pools: number; quizzes: number; bank: number; bank_target: number; reviews: number }
interface Row { code: string; title: string; version: number | null; status: PStatus; topics: Topic[]; ready: number; partly: number; missing: number; percent: number; totals: Totals | null }
interface Month { spent: number; budget: number | null; left: number | null; calls: number }
interface Estimate { counts: Record<string, number>; make: { lessons: number; jobs: number; questions: number; repairs: number; quizzes?: number; quiz_questions?: number; pools?: number; pool_jobs?: number; }; estimate: { items: number; zar: number }; month: Month; ai: boolean }
type Kind = 'lesson' | 'simulator' | 'assessment';

const POOL = 6;
const rand = (n: number) => `R${n.toFixed(2)}`;
const STATUS_TONE: Record<PStatus, string> = { live: 'bg-[#E7F6F0] text-[#0B7A5C]', building: 'bg-surface-2 text-muted', in_review: 'bg-[#EEF0FF] text-[#4338CA]', paused: 'bg-surface-2 text-muted', needs_curriculum: 'bg-[#FFF1DB] text-[#B45309]' };
const of = (n: number, total: number) => cx('font-semibold tabular-nums', total === 0 ? 'text-muted' : n >= total ? 'text-[#0B7A5C]' : n === 0 ? 'text-[#B42318]' : 'text-[#B45309]');

/**
 * U5-3 (approved preview H1, 16 Dec 2026): HQ's Programmes page is the readiness table. Each programme shows what it
 * still needs (topics ready, lessons, videos, simulators in all three modes, full scenario pools, quizzes, the
 * assessment bank, open reviews) with one "Generate missing" button. Under it, the chosen programme's topic grid
 * (click a square to open that topic's editor) and the cost and budget before anything runs.
 */
export default function Programmes() {
  const { t } = useI18n();
  const { data: session } = useSession();
  const author = can(session, 'content.author');
  const list = useQuery({ queryKey: ['hq-programmes'], queryFn: async () => (await api<{ data: ProgrammeSummary[] }>('/platform/programmes')).data });
  const ready = useQuery({ queryKey: ['hq-readiness'], enabled: author, queryFn: async () => (await api<{ data: { programmes: Row[]; month: Month } }>('/platform/readiness')).data });
  const [view, setView] = useState<'active' | 'paused'>('active');
  const [routeFilter, setRouteFilter] = useState<'all' | 'qcto' | 'legacy' | 'none'>('all');
  const [picked, setPicked] = useState<string | null>(null);
  const [adding, setAdding] = useState(false);
  const rows = useMemo(() => {
    const byCode = new Map((ready.data?.programmes ?? []).map((r) => [r.code, r]));
    return (list.data ?? []).map((p) => ({ p, r: byCode.get(p.code) ?? null }));
  }, [list.data, ready.data]);
  const paused = rows.filter(({ p }) => p.status === 'paused').length;
  const shown = rows.filter(({ p }) => (p.status === 'paused') === (view === 'paused')
    && (routeFilter === 'all' || (routeFilter === 'none' ? !p.route : p.route === routeFilter)));
  const status = (p: ProgrammeSummary, r: Row | null): PStatus => r?.status ?? (p.status === 'paused' ? 'paused' : p.draft?.status === 'in_review' ? 'in_review' : p.version ? 'live' : 'needs_curriculum');
  const count = (s: PStatus) => rows.filter(({ p, r }) => status(p, r) === s).length;
  const current = shown.find(({ p }) => p.code === picked) ?? shown.find(({ r }) => r && r.version !== null && r.ready < r.topics.length) ?? shown[0] ?? null;

  return (
    <div className="sw-in space-y-5">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-[28px] font-bold tracking-tight text-ink">{t('prog.title')}</h1>
          <p className="text-[14px] text-muted">{t('hp.summary', { n: rows.length, live: count('live'), review: count('in_review'), building: count('building') + count('needs_curriculum') })}</p>
        </div>
        <div className="flex flex-wrap gap-2">
          {can(session, 'programmes.manage') && <Link to={`/hq/build${current ? `?p=${current.p.code}` : ''}`} className="inline-flex h-10 items-center gap-1.5 rounded-xl border border-line bg-surface px-4 text-[14px] font-semibold text-ink hover:border-brand"><Upload className="size-4" />{t('hp.import')}</Link>}
          {can(session, 'programmes.manage') && <Button icon={<Plus className="size-4" />} onClick={() => setAdding(true)}>{t('hp.new')}</Button>}
        </div>
      </div>

      {paused > 0 && (
        <div role="radiogroup" aria-label={t('pstat.show')} className="inline-flex rounded-xl bg-surface-2 p-1">
          {(['active', 'paused'] as const).map((v) => (
            <button key={v} type="button" role="radio" aria-checked={view === v} onClick={() => setView(v)} className={cx('h-8 rounded-lg px-3 text-[13px] font-semibold', view === v ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink')}>
              {t(v === 'active' ? 'pstat.active' : 'pstat.pausedN', { n: paused })}
            </button>
          ))}
        </div>
      )}

      <label className="ml-0 inline-flex items-center gap-2 text-[13px] font-semibold text-ink">{t('rt.filter')}
        <select className="h-9 rounded-lg border border-line bg-surface px-2 text-[13px] font-normal" value={routeFilter} onChange={(e) => setRouteFilter(e.target.value as typeof routeFilter)}>
          {(['all', 'qcto', 'legacy', 'none'] as const).map((v) => <option key={v} value={v}>{t(`rt.f.${v}`)}</option>)}
        </select>
      </label>

      {list.isPending ? <Skeleton className="h-72 rounded-2xl" /> : (
        <Card className="overflow-x-auto p-0">
          <table className="w-full min-w-[900px] text-left text-[13px]">
            <thead className="bg-surface-2 text-[12px] text-muted"><tr>
              {['hp.programme', 'hp.status', 'hp.topics', 'hp.lessons', 'hp.h.videos', 'hp.sims', 'hp.pools', 'hp.quizzes', 'hp.h.bank', 'hp.reviews'].map((k) => <th key={k} className="px-2 py-2.5 align-bottom font-semibold">{t(k as 'hp.programme')}</th>)}
              <th className="px-2 py-2.5"><span className="sr-only">{t('hp.actions')}</span></th>
            </tr></thead>
            <tbody className="divide-y divide-line">
              {shown.map(({ p, r }) => {
                const s = status(p, r);
                const n = r?.topics.length ?? 0;
                const tt = r?.totals;
                const todo = r ? r.topics.length - r.ready : 0;
                return (
                  <tr key={p.code} aria-selected={current?.p.code === p.code} onClick={() => setPicked(p.code)} className={cx('cursor-pointer align-top text-ink hover:bg-surface-2/60', current?.p.code === p.code && 'bg-brand-soft/30')}>
                    <td className="px-2 py-3"><Link to={`/hq/programmes/${p.code}`} onClick={(e) => e.stopPropagation()} className="font-bold hover:text-brand">{p.title}</Link>
                      <span className="block text-[12px] text-muted">{p.prefix}{n > 0 ? ` · ${t('hp.nTopics', { n })}` : ''}{p.version ? ` · v${p.version}` : ''}</span>
                      <span className={cx('mt-1 inline-block rounded-md px-1.5 py-0.5 text-[11px] font-semibold', p.route ? 'bg-surface-2 text-ink' : 'bg-[#FFF1DB] text-[#B45309]')}>
                        {p.route ? `${t(p.route === 'qcto' ? 'rt.qcto' : 'rt.legacy')}${p.quality_body ? ` · ${p.quality_body}` : ''}` : t('rt.notSetShort')}</span></td>
                    <td className="px-2 py-3"><span className={cx('whitespace-nowrap rounded-full px-2.5 py-0.5 text-[12px] font-bold', STATUS_TONE[s])}>{t(`hp.st.${s}`)}</span></td>
                    <td className="w-28 px-2 py-3">{n > 0 ? <>
                      <span className="font-bold tabular-nums">{r!.ready} / {n}</span>
                      <span className="mt-1 block h-2 rounded-full bg-surface-2"><span className={cx('block h-2 rounded-full', r!.percent === 100 ? 'bg-[#0B7A5C]' : 'bg-brand')} style={{ width: `${r!.percent}%` }} /></span>
                    </> : <span className="text-muted">–</span>}</td>
                    {tt ? <>
                      <td className={cx('px-2 py-3', of(tt.lessons, n))}>{tt.lessons}/{n}</td>
                      <td className={cx('px-2 py-3', of(tt.videos, n))}>{tt.videos}/{n}</td>
                      <td className={cx('px-2 py-3', of(tt.simulators, n))}>{tt.simulators}/{n}</td>
                      <td className={cx('px-2 py-3', of(tt.pools, n))}>{tt.pools}/{n}</td>
                      <td className={cx('px-2 py-3', of(tt.quizzes, n))}>{tt.quizzes}/{n}</td>
                      <td className={cx('px-2 py-3', of(tt.bank, tt.bank_target))}>{tt.bank >= tt.bank_target ? t('hp.bank', { n: tt.bank }) : t('hp.bankNeed', { n: tt.bank, need: tt.bank_target })}</td>
                      <td className="px-2 py-3 tabular-nums">{tt.reviews > 0 ? t('hp.open', { n: tt.reviews }) : '0'}</td>
                    </> : <td colSpan={7} className="whitespace-normal px-2 py-3 text-muted">{p.version ? '' : t('hp.noCurriculum')}</td>}
                    <td className="px-2 py-3 text-right">
                      {r && r.version !== null && todo > 0 && author
                        ? <Button size="sm" icon={<Sparkles className="size-4" />} onClick={(e) => { e.stopPropagation(); setPicked(p.code); document.getElementById('hq-generate')?.scrollIntoView({ behavior: 'smooth', block: 'center' }); }}>{t('hp.generateShort', { n: todo })}</Button>
                        : <Link to={p.version ? `/hq/programmes/${p.code}` : `/hq/build?p=${p.code}`} onClick={(e) => e.stopPropagation()} className="inline-flex h-8 items-center whitespace-nowrap rounded-lg border border-line px-3 text-[13px] font-semibold text-ink hover:border-brand">{t(p.version ? 'hp.openBtn' : 'hp.import')}</Link>}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </Card>
      )}

      {current?.r && current.r.topics.length > 0 && (
        <div className="grid gap-5 xl:grid-cols-[3fr_2fr]">
          <TopicGrid row={current.r} />
          {author && ready.data && <Generate key={current.r.code} row={current.r} month={ready.data.month} canBudget={can(session, 'settings.manage')} />}
        </div>
      )}
      {adding && <NewProgramme onClose={() => setAdding(false)} />}
    </div>
  );
}

/** The chosen programme's topics × what each needs; any square opens that topic's editor. */
function TopicGrid({ row }: { row: Row }) {
  const { t } = useI18n();
  const [all, setAll] = useState(false);
  const topics = all ? row.topics : row.topics.slice(0, 8);
  const to = (n: number) => `/hq/programmes/${row.code}?tab=topics&topic=${n}`;
  const yes = (ok: boolean, label: string) => ok
    ? <span role="img" aria-label={`${label}: ${t('hp.yes')}`} className="grid size-7 place-items-center rounded-md bg-[#E7F6F0] text-[#0B7A5C]"><Check className="size-4" /></span>
    : <span role="img" aria-label={`${label}: ${t('hp.no')}`} className="grid size-7 place-items-center rounded-md bg-[#FDE8E7] text-[#B42318]"><Minus className="size-4" /></span>;
  const num = (n: number, label: string) => <span role="img" aria-label={`${label}: ${n}`} className={cx('grid size-7 place-items-center rounded-md text-[12px] font-bold', n >= POOL ? 'bg-[#E7F6F0] text-[#0B7A5C]' : n > 0 ? 'bg-[#FFF1DB] text-[#B45309]' : 'bg-[#FDE8E7] text-[#B42318]')}>{n}</span>;
  const cols = ['hp.c.lesson', 'hp.c.video', 'hp.c.guided', 'hp.c.practice', 'hp.c.job', 'hp.c.quiz', 'hp.c.reviewed'] as const;
  return (
    <section aria-label={t('hp.gridTitle', { title: row.title })} className="rounded-2xl border border-line bg-surface p-5">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 className="text-[13px] font-bold uppercase tracking-wide text-muted">{t('hp.gridTitle', { title: row.title })}</h2>
        <span className="text-[12px] text-muted">{t('hp.gridHint')}</span>
      </div>
      <div className="overflow-x-auto">
        <table className="mt-3 w-full min-w-[560px] text-left text-[13px]">
          <thead className="bg-surface-2 text-[12px] text-muted"><tr><th className="px-2.5 py-2 font-semibold">{t('hp.topic')}</th>{cols.map((c) => <th key={c} className="px-1.5 py-2 font-semibold">{t(c)}</th>)}</tr></thead>
          <tbody className="divide-y divide-line">
            {topics.map((x) => (
              <tr key={x.number}>
                <td className="px-2.5 py-2"><Link to={to(x.number)} className="text-ink hover:text-brand">{x.number} {x.title}</Link></td>
                {[yes(x.lessons > 0, t('hp.c.lesson')), yes(x.videos > 0, t('hp.c.video')), yes(x.guided, t('hp.c.guided')), num(x.practice, t('hp.c.practice')), num(x.job, t('hp.c.job')), yes(x.questions >= 5, t('hp.c.quiz')),
                  x.comments > 0 ? <span role="img" aria-label={`${t('hp.c.reviewed')}: ${t('hp.comments', { n: x.comments })}`} className="inline-flex h-7 items-center gap-1 rounded-md bg-[#FFF1DB] px-1.5 text-[12px] font-bold text-[#B45309]"><MessageSquare className="size-3.5" />{x.comments}</span>
                    : x.simulators > 0 && x.validated >= x.simulators ? yes(true, t('hp.c.reviewed')) : <span role="img" aria-label={`${t('hp.c.reviewed')}: ${t('hp.notYet')}`} className="grid size-7 place-items-center rounded-md bg-surface-2 text-muted">·</span>,
                ].map((cell, i) => <td key={i} className="px-1.5 py-2"><Link to={to(x.number)} className="inline-block">{cell}</Link></td>)}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {row.topics.length > 8 && <button type="button" onClick={() => setAll((a) => !a)} className="mt-2 text-[12px] font-semibold text-brand hover:underline">{all ? t('hp.fewer') : t('hp.more', { n: row.topics.length - 8 })}</button>}
      <p className="mt-1 text-[12px] text-muted">{t('hp.gridNote', { n: POOL })}</p>
    </section>
  );
}

/** Generate missing for the chosen programme: what, how many, the cost, and this month's budget before anything runs. */
function Generate({ row, month, canBudget }: { row: Row; month: Month; canBudget: boolean }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [kinds, setKinds] = useState<Kind[]>(['lesson', 'simulator', 'assessment']);
  const est = useQuery({ queryKey: ['hq-build-estimate', row.code, kinds.join()], enabled: kinds.length > 0,
    queryFn: async () => (await api<{ data: Estimate }>(`/platform/programmes/${row.code}/build/estimate?${kinds.map((k) => `kinds[]=${k}`).join('&')}`)).data });
  const start = useMutation({
    mutationFn: () => api(`/platform/programmes/${row.code}/build`, { method: 'POST', body: { kinds, videos: false } }),
    onSuccess: () => { toast(t('rd.started')); void qc.invalidateQueries({ queryKey: ['hq-readiness'] }); void qc.invalidateQueries({ queryKey: ['build', row.code] }); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const e = est.data;
  const over = !!e && e.month.left !== null && e.estimate.zar > e.month.left;
  const videos = row.topics.filter((x) => x.lessons > 0 && x.videos === 0).length;
  return (
    <section id="hq-generate" aria-label={t('hp.genTitle', { title: row.title })} className="rounded-2xl border border-line bg-surface p-5">
      <h2 className="text-[13px] font-bold uppercase tracking-wide text-muted">{t('hp.genTitle', { title: row.title })}</h2>
      <fieldset className="mt-3 grid gap-2">
        <legend className="sr-only">{t('rd.what')}</legend>
        {(['lesson', 'simulator', 'assessment'] as const).map((k) => (
          <label key={k} className="flex items-center gap-2 text-[14px] text-ink">
            <input type="checkbox" checked={kinds.includes(k)} onChange={(x) => setKinds((ks) => (x.target.checked ? [...ks, k] : ks.filter((y) => y !== k)))} />
            {t(`rd.kind.${k}`)}{e && kinds.includes(k) ? <span className="text-muted"> · {t('rd.missingN', { n: e.counts[k] ?? 0 })}</span> : null}
          </label>
        ))}
      </fieldset>
      {videos > 0 && <p className="mt-2 text-[13px] text-muted">{t('hp.videos', { n: videos })} <Link to={`/hq/programmes/${row.code}?tab=topics`} className="font-semibold text-brand hover:underline">{t('hp.videosLink')}</Link></p>}
      {e && (
        <div className="mt-3 rounded-xl bg-surface-2 p-3 text-[14px] text-ink">
          {e.estimate.items === 0 ? <p className="font-semibold">{t('bq.planNothing')}</p> : <>
            {/* 19 Dec 2026: the same plan, in the same words, as Build a programme. */}
            <p>{t('bq.planMakes', { lessons: e.make.lessons, jobs: e.make.jobs, questions: e.make.questions })}</p>
            {e.make.repairs > 0 && <p className="mt-0.5">{t('bq.planRepairs', { n: e.make.repairs })}</p>}
            {(e.make.quizzes ?? 0) > 0 && <p className="mt-0.5">{t('bq.planQuizzes', { n: e.make.quizzes ?? 0, q: e.make.quiz_questions ?? 0 })}</p>}
            {(e.make.pools ?? 0) > 0 && <p className="mt-0.5">{t('bq.planPools', { n: e.make.pools ?? 0, jobs: e.make.pool_jobs ?? 0 })}</p>}
            <p className="mt-1 font-semibold">{t('bq.planAi')}: ≈ {rand(e.estimate.zar)}</p>
          </>}
          <p className="mt-1 text-[13px] text-muted">{e.month.budget === null ? t('rd.noBudgetSet', { spent: rand(e.month.spent) }) : t('rd.budgetLine', { spent: rand(e.month.spent), budget: rand(e.month.budget), left: rand(e.month.left ?? 0) })}</p>
          {!e.ai && <p className="mt-2 font-semibold text-[#B42318]">{t('rd.noAi')}</p>}
          {over && <p className="mt-2 font-semibold text-[#B42318]">{t('rd.over')}</p>}
          <p className="mt-2 text-[12px] text-muted">{t('rd.publishNote')}</p>
        </div>
      )}
      <div className="mt-4 flex flex-wrap gap-2">
        <Button icon={<Sparkles className="size-4" />} loading={start.isPending} disabled={!e || !e.ai || over || e.estimate.items === 0} onClick={() => start.mutate()}>{e ? t('bq.planBuild', { zar: rand(e.estimate.zar) }) : t('rd.generate')}</Button>
        <Link to={`/hq/programmes/${row.code}?tab=topics`} className="inline-flex h-10 items-center rounded-xl border border-line px-4 text-[14px] font-semibold text-ink hover:border-brand">{t('hp.choose')}</Link>
      </div>
      <BuildProgress code={row.code} canControl />
      <Budget month={month} canEdit={canBudget} />
    </section>
  );
}

function Budget({ month, canEdit }: { month: Month; canEdit: boolean }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [value, setValue] = useState(month.budget === null ? '' : String(month.budget));
  const save = useMutation({
    mutationFn: () => api('/platform/readiness/budget', { method: 'PUT', body: { zar: value.trim() === '' ? null : Number(value) } }),
    onSuccess: () => { toast(t('rd.budgetSaved')); void qc.invalidateQueries({ queryKey: ['hq-readiness'] }); void qc.invalidateQueries({ queryKey: ['hq-build-estimate'] }); },
    onError: () => toast(t('common.error'), 'error'),
  });
  return (
    <div className="mt-4 border-t border-line pt-3">
      <p className="text-[12px] text-muted">{t('rd.spent')}: <b className="text-ink">{rand(month.spent)}</b>{month.budget !== null && <> / {rand(month.budget)} · {t('rd.left', { zar: rand(month.left ?? 0) })}</>}</p>
      {canEdit && (
        <form className="mt-2 flex items-end gap-2" onSubmit={(e) => { e.preventDefault(); save.mutate(); }}>
          <label className="text-[12px] font-semibold text-muted">{t('rd.budget')}<input value={value} onChange={(e) => setValue(e.target.value.replace(/[^0-9.]/g, ''))} inputMode="decimal" placeholder={t('rd.noBudget')} className={cx(inputClass, 'mt-1 h-9 w-32')} /></label>
          <Button size="sm" variant="secondary" type="submit" loading={save.isPending}>{t('rd.saveBudget')}</Button>
        </form>
      )}
    </div>
  );
}

/** "+ New programme": a name and a short code; then import its curriculum or module pack. */
function NewProgramme({ onClose }: { onClose: () => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const navigate = useNavigate();
  const [title, setTitle] = useState('');
  const [prefix, setPrefix] = useState('');
  const save = useMutation({
    mutationFn: async () => (await api<{ data: { code: string } }>('/platform/programmes', { method: 'POST', body: { title: title.trim(), prefix } })).data,
    onSuccess: (r) => { toast(t('hp.created')); void qc.invalidateQueries({ queryKey: ['hq-programmes'] }); void qc.invalidateQueries({ queryKey: ['hq-readiness'] }); void navigate(`/hq/build?p=${r.code}`); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  return (
    <Drawer open onClose={onClose} title={t('hp.new')} subtitle={t('hp.newLead')}
      footer={<div className="flex justify-end gap-2"><Button variant="secondary" onClick={onClose}>{t('common.cancel')}</Button><Button loading={save.isPending} disabled={title.trim().length < 3 || prefix.length < 2} onClick={() => save.mutate()}>{t('hp.create')}</Button></div>}>
      <div className="grid gap-4">
        <label className="text-[14px] font-semibold text-ink">{t('hp.name')}<input value={title} onChange={(e) => setTitle(e.target.value)} maxLength={150} placeholder="Cyber Security Analyst" className={cx(inputClass, 'mt-1.5 h-10')} /></label>
        <label className="text-[14px] font-semibold text-ink">{t('hp.prefix')}<input value={prefix} onChange={(e) => setPrefix(e.target.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 10))} placeholder="CSA" className={cx(inputClass, 'mt-1.5 h-10 w-32 font-mono')} />
          <span className="mt-1 block text-[12px] font-normal text-muted">{t('hp.prefixLead')}</span></label>
      </div>
    </Drawer>
  );
}

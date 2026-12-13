import { lazy, Suspense, useMemo, useState, type DragEvent } from 'react';
import { Link, useParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowDown, ArrowLeft, ArrowUp, BookOpen, Box, ChevronRight, Clapperboard, GripVertical, Plus, Search, Sparkles } from 'lucide-react';
import type { StudioActivity } from '@simuwork/core';
import type { MessageKey } from '@simuwork/core/locales/en';
import { Badge, Button, Card, cx, EmptyState, PageHeader, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { useSignedIn } from '../../app/access';
import { can } from '../../lib/session';

// W11: "describe a use case → draft simulator"; loaded only for scenario authors.
const DescribeSimulator = lazy(() => import('./DescribeSimulator'));
const NewActivity = lazy(async () => ({ default: (await import('./ContentTab')).NewActivity }));

type Item = StudioActivity & { steps?: number };
type Group = { code: string; title: string; prefix?: string; outcomes?: number; covered?: number; activities: Item[] };
type Kind = 'scenario' | 'lesson';
type Filter = 'all' | 'live' | 'awaiting' | 'draft' | 'novideo';

const useGroups = (kind: Kind) => useQuery({ queryKey: ['studio-all', kind], queryFn: () => api<{ data: Group[] }>(`/platform/activities?kind=${kind}`) });
const base = (kind: Kind) => (kind === 'scenario' ? '/hq/studio/scenarios' : '/hq/studio/courses');
const stateOf = (a: Item): Exclude<Filter, 'all' | 'novideo'> => (a.status !== 'published' ? 'draft' : a.awaiting_review ? 'awaiting' : 'live');

/**
 * Scenario Studio / Course Studio home (13 Dec 2026): one card per programme instead of one long list, with what HQ
 * needs to decide what to build next: how many items, how far they cover the curriculum, what is live or waiting,
 * and (for courses) how many lessons have a presenter video. A card opens the programme's own page.
 */
export default function StudioHome({ kind }: { kind: Kind }) {
  const { t } = useI18n();
  const q = useGroups(kind);
  const session = useSignedIn();
  const [search, setSearch] = useState('');
  const Icon = kind === 'scenario' ? Box : BookOpen;
  const groups = (q.data?.data ?? []).filter((g) => g.title.toLowerCase().includes(search.trim().toLowerCase()));
  return (
    <div className="sw-in">
      <PageHeader title={t(kind === 'scenario' ? 'nav.hq.studio.scenarios' : 'nav.hq.studio.courses')} lead={t(kind === 'scenario' ? 'ss.homeLead' : 'ss.homeLeadCourses')} />
      {kind === 'scenario' && can(session, 'content.author') && q.data && q.data.data.length > 0 && (
        <Suspense fallback={<Skeleton className="mb-6 h-40 rounded-2xl" />}><DescribeSimulator programmes={q.data.data.map((g) => ({ code: g.code, title: g.title, count: g.activities.length }))} /></Suspense>
      )}
      {!q.data ? <Skeleton className="h-64 rounded-2xl" /> : q.data.data.length === 0 ? <Card><EmptyState icon={<Icon className="size-6" />} title={t('cs.notPublished')} body={t('cs.notPublishedBody')} /></Card> : (
        <>
          {q.data.data.length > 6 && (
            <label className="relative mb-4 block max-w-sm">
              <Search aria-hidden className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
              <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('st.findProgramme')} aria-label={t('st.findProgramme')}
                className="h-10 w-full rounded-lg border-[1.5px] border-line bg-surface pl-9 pr-3 text-[14px] text-ink focus:border-brand focus:outline-none" />
            </label>
          )}
          <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            {groups.map((g) => <li key={g.code}><ProgrammeCard g={g} kind={kind} /></li>)}
          </ul>
        </>
      )}
    </div>
  );
}

function ProgrammeCard({ g, kind }: { g: Group; kind: Kind }) {
  const { t } = useI18n();
  const count = (s: ReturnType<typeof stateOf>) => g.activities.filter((a) => stateOf(a) === s).length;
  const videos = g.activities.filter((a) => a.has_video).length;
  const pct = g.outcomes ? Math.round(((g.covered ?? 0) * 100) / g.outcomes) : 0;
  return (
    <Link to={`${base(kind)}/${g.code}`} className="group flex h-full flex-col rounded-2xl border border-line bg-surface p-5 transition hover:border-brand hover:shadow-sm focus-visible:outline-2 focus-visible:outline-brand">
      <span className="flex items-start gap-3">
        <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-soft font-mono text-[13px] font-bold text-brand">{g.prefix ?? g.code.slice(0, 2).toUpperCase()}</span>
        <span className="min-w-0">
          <span className="block text-[16px] font-bold leading-snug text-ink">{g.title}</span>
          <span className="block text-[13px] text-muted">{t(kind === 'scenario' ? 'st.simulators' : 'st.lessons', { n: g.activities.length })}</span>
        </span>
      </span>
      {g.outcomes ? (
        <span className="mt-4 block">
          <span className="flex justify-between text-[12px] text-muted"><span>{t(kind === 'scenario' ? 'st.coveredSim' : 'st.coveredLesson', { n: g.covered ?? 0, of: g.outcomes })}</span><span className="font-semibold text-ink">{pct}%</span></span>
          <span className="mt-1 block h-2 overflow-hidden rounded-full bg-surface-2" role="meter" aria-valuemin={0} aria-valuemax={100} aria-valuenow={pct} aria-label={t('st.coverage')}>
            <span className="block h-full rounded-full bg-brand" style={{ width: `${pct}%` }} />
          </span>
        </span>
      ) : null}
      <span className="mt-4 flex flex-wrap gap-x-3 gap-y-1 text-[12.5px]">
        <span className="text-[#0B7A5C] dark:text-[#5FD3B1]">● {t('st.live', { n: count('live') + count('awaiting') })}</span>
        {count('awaiting') > 0 && <span className="text-brand">● {t('st.awaiting', { n: count('awaiting') })}</span>}
        {count('draft') > 0 && <span className="text-muted">● {t('st.drafts', { n: count('draft') })}</span>}
      </span>
      {kind === 'lesson' && <span className="mt-1.5 flex items-center gap-1.5 text-[12.5px] text-muted"><Clapperboard aria-hidden className="size-3.5" />{t('st.videos', { n: videos, of: g.activities.length })}</span>}
      <span className="mt-auto flex items-center justify-end gap-1 pt-4 text-[13px] font-semibold text-brand">{t('st.open')}<ChevronRight aria-hidden className="size-4 transition group-hover:translate-x-0.5" /></span>
    </Link>
  );
}

/**
 * One programme's lessons (or simulators) on its own page: add one, filter and search, and drag (or move with the
 * arrows) into the order learners meet them.
 */
export function StudioProgramme({ kind }: { kind: Kind }) {
  const { code = '' } = useParams();
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const session = useSignedIn();
  const author = can(session, 'content.author');
  const q = useGroups(kind);
  const g = q.data?.data.find((x) => x.code === code);
  const [filter, setFilter] = useState<Filter>('all');
  const [search, setSearch] = useState('');
  const [adding, setAdding] = useState(false);
  const [order, setOrder] = useState<string[] | null>(null);
  const [dragging, setDragging] = useState<string | null>(null);
  const outcomes = useQuery({
    queryKey: ['studio-outcomes', code], enabled: adding,
    queryFn: async () => (await api<{ data: { outcomes: { code: string; statement: string }[] } }>(`/platform/programmes/${code}/activities`)).data.outcomes,
  });
  const save = useMutation({
    mutationFn: (ids: string[]) => api(`/platform/programmes/${code}/activities/order`, { method: 'PUT', body: { kind, ids } }),
    onSuccess: () => { toast(t('st.orderSaved')); void qc.invalidateQueries({ queryKey: ['studio-all', kind] }); },
    onError: (e) => { setOrder(null); toast(e instanceof ApiError ? e.message : t('common.error'), 'error'); },
  });
  const items = useMemo(() => {
    const all = g?.activities ?? [];
    return order ? order.map((id) => all.find((a) => a.id === id)).filter((a): a is Item => !!a) : all;
  }, [g, order]);
  if (!q.data) return <Skeleton className="h-96 rounded-2xl" />;
  if (!g) return <Card><EmptyState icon={<BookOpen className="size-6" />} title={t('cs.notPublished')} body={t('cs.notPublishedBody')} /></Card>;

  const needle = search.trim().toLowerCase();
  const shown = items.filter((a) => (filter === 'all' || (filter === 'novideo' ? !a.has_video : stateOf(a) === filter))
    && (!needle || `${a.title} ${a.code} ${a.outcomes.join(' ')}`.toLowerCase().includes(needle)));
  const canMove = author && filter === 'all' && !needle;
  const move = (from: number, to: number) => {
    if (to < 0 || to >= items.length || from === to) return;
    const ids = items.map((a) => a.id);
    const [id] = ids.splice(from, 1);
    ids.splice(to, 0, id!);
    setOrder(ids);
    save.mutate(ids);
  };
  const drop = (e: DragEvent, to: number) => {
    e.preventDefault();
    const from = items.findIndex((a) => a.id === dragging);
    setDragging(null);
    move(from, to);
  };
  const filters: Filter[] = kind === 'lesson' ? ['all', 'live', 'awaiting', 'draft', 'novideo'] : ['all', 'live', 'awaiting', 'draft'];
  const Icon = kind === 'scenario' ? Box : BookOpen;
  return (
    <div className="sw-in">
      <Link to={base(kind)} className="mb-3 inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('st.allProgrammes')}</Link>
      <div className="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div className="min-w-0">
          <h1 className="text-[24px] font-bold tracking-tight text-ink">{g.title}</h1>
          <p className="text-[14px] text-muted">{t(kind === 'scenario' ? 'st.simulators' : 'st.lessons', { n: g.activities.length })}{g.outcomes ? ` · ${t(kind === 'scenario' ? 'st.coveredSim' : 'st.coveredLesson', { n: g.covered ?? 0, of: g.outcomes })}` : ''}</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Link to={`/hq/programmes/${code}?tab=production`} className="inline-flex h-10 items-center gap-2 rounded-xl border border-line bg-surface px-4 text-sm font-semibold text-ink hover:bg-surface-2"><Sparkles className="size-4 text-brand" />{t(kind === 'scenario' ? 'st.draftMissingSims' : 'st.draftMissing')}</Link>
          {author && <Button icon={<Plus className="size-4" />} onClick={() => setAdding(true)}>{t(kind === 'scenario' ? 'cs.newScenario' : 'cs.newLesson')}</Button>}
        </div>
      </div>
      <div className="mb-3 flex flex-wrap items-center gap-2">
        <div role="radiogroup" aria-label={t('st.filter')} className="inline-flex flex-wrap rounded-xl bg-surface-2 p-1">
          {filters.map((f) => (
            <button key={f} type="button" role="radio" aria-checked={filter === f} onClick={() => setFilter(f)}
              className={cx('h-8 rounded-lg px-3 text-[13px] font-semibold transition', filter === f ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink')}>{t(`st.f.${f}` as MessageKey)}</button>
          ))}
        </div>
        <label className="relative min-w-[200px] flex-1">
          <Search aria-hidden className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
          <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('st.findItem')} aria-label={t('st.findItem')}
            className="h-10 w-full rounded-lg border-[1.5px] border-line bg-surface pl-9 pr-3 text-[14px] text-ink focus:border-brand focus:outline-none" />
        </label>
      </div>
      {canMove && items.length > 1 && <p className="mb-2 text-[12.5px] text-muted">{t('st.dragHint')}</p>}
      {shown.length === 0 ? <Card><EmptyState icon={<Icon className="size-6" />} title={t('st.noneMatch')} body={t('st.noneMatchBody')} /></Card> : (
        <Card className="overflow-hidden p-0">
          <ul className="divide-y divide-line">
            {shown.map((a) => {
              const i = items.indexOf(a);
              return (
                <li key={a.id} draggable={canMove} onDragStart={() => setDragging(a.id)} onDragOver={(e) => canMove && e.preventDefault()} onDrop={(e) => drop(e, i)}
                  className={cx('flex items-center gap-2 pr-3', dragging === a.id && 'opacity-50')}>
                  {canMove && <GripVertical aria-hidden className="ml-3 size-4 shrink-0 cursor-grab text-muted" />}
                  <Link to={`/hq/programmes/${code}/${kind === 'scenario' ? 'scenarios' : 'lessons'}/${a.id}`} className="flex min-w-0 flex-1 items-center gap-3 px-3 py-3 hover:bg-surface-2">
                    <span className={cx('flex size-9 shrink-0 items-center justify-center rounded-xl', kind === 'scenario' ? 'bg-nav text-white' : 'bg-brand-soft text-brand')}><Icon className="size-4" /></span>
                    <span className="min-w-0 flex-1">
                      <span className="flex items-center gap-1.5 font-semibold text-ink">{a.title}
                        {a.has_video && <Clapperboard className="size-3.5 text-brand" aria-label={t('st.hasVideo')} />}
                        {a.review?.en === 'ai' && a.status !== 'published' && <Sparkles className="size-3.5 text-brand" aria-label={t('ss.ai.badgeShort')} />}</span>
                      <span className="block truncate text-[12px] text-muted">{a.code} · {a.outcomes.join(', ') || t('st.noOutcomes')}</span>
                    </span>
                    <Badge tone={a.status === 'published' ? (a.has_draft ? 'warning' : a.awaiting_review ? 'brand' : 'success') : 'neutral'}>{t(a.status === 'published' ? (a.has_draft ? 'cs.status.changed' : a.awaiting_review ? 'cs.status.awaiting' : 'cs.status.published') : 'cs.status.draft')}</Badge>
                  </Link>
                  {canMove && (
                    <span className="flex shrink-0 gap-0.5">
                      <button type="button" onClick={() => move(i, i - 1)} disabled={i === 0} aria-label={t('st.moveUp', { title: a.title })} className="rounded-md p-1.5 text-muted hover:bg-surface-2 hover:text-ink disabled:opacity-30"><ArrowUp className="size-4" /></button>
                      <button type="button" onClick={() => move(i, i + 1)} disabled={i === items.length - 1} aria-label={t('st.moveDown', { title: a.title })} className="rounded-md p-1.5 text-muted hover:bg-surface-2 hover:text-ink disabled:opacity-30"><ArrowDown className="size-4" /></button>
                    </span>
                  )}
                </li>
              );
            })}
          </ul>
        </Card>
      )}
      {adding && outcomes.data && (
        <Suspense fallback={null}>
          <NewActivity code={code} kind={kind} outcomes={outcomes.data} onClose={() => { setAdding(false); void qc.invalidateQueries({ queryKey: ['studio-all', kind] }); }} />
        </Suspense>
      )}
    </div>
  );
}

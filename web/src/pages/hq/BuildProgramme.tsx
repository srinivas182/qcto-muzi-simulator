import { Fragment, useEffect, useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, BookOpen, Box, CheckCircle2, ClipboardCheck, FileUp, Loader2, Sparkles, Upload } from 'lucide-react';
import type { ProgrammeRoute, ProgrammeSummary } from '@simuwork/core';
import type { MessageKey } from '@simuwork/core/locales/en';
import { Badge, Button, Card, PageHeader, Skeleton, useToast, cx } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { useSignedIn } from '../../app/access';
import { can } from '../../lib/session';
import { PackDiff } from './PackDiff';
import { PackCheck } from './PackCheck';
import { PlanCard } from './PlanCard';
import { BuildProgress, type BuildState } from './BuildProgress';
import { intlLocale } from '@simuwork/core';

type Kind = 'lesson' | 'simulator' | 'assessment';
type Item = { id: string; code: string; title: string; status: string; ai: boolean; reviewed: boolean; changed: boolean; problems?: string[] } | null;
type Row = { code: string; statement: string; plain_words: string | null; area: number; area_title: string } & Record<Kind, Item>;
type Progress = BuildState;
type Board = { version: number | null; outcomes: Row[]; missing: Record<Kind, number>; progress: Progress | null; avatar: boolean };
type Structure = {
  summary: string; purpose: string; file: string; to_confirm: string[];
  qualifications: { title: string; saqa_id: string | null; nqf_level: number | null; credits: number | null }[];
  duty_areas: { title: string; outcomes: { statement: string; plain_words: string | null }[]; evidence: { description: string; type: string }[] }[];
};

const KINDS: Kind[] = ['lesson', 'simulator', 'assessment'];
const ICON = { lesson: BookOpen, simulator: Box, assessment: ClipboardCheck } as const;
const LABEL: Record<Kind, MessageKey> = { lesson: 'bd.lesson', simulator: 'bd.simulator', assessment: 'bd.assessment' };

/**
 * B1 "Build a programme in one go": 1. import the QCTO curriculum, 2. generate the avatar lesson, hands-on simulator
 * and assessment for every outcome, 3. review and publish them on one page. Every draft needs an expert's review.
 */
export default function BuildProgramme() {
  const { t } = useI18n();
  const session = useSignedIn();
  const [params, setParams] = useSearchParams();
  const programmes = useQuery({ queryKey: ['hq-programmes'], queryFn: async () => (await api<{ data: ProgrammeSummary[] }>('/platform/programmes')).data });
  const code = params.get('p') ?? 'systems-support';
  const current = programmes.data?.find((p) => p.code === code);

  return (
    <div className="mx-auto max-w-5xl">
      <PageHeader title={t('bd.title')} lead={t('bd.lead')} />
      <label className="mb-6 flex flex-wrap items-center gap-3 text-[14px] font-semibold text-ink">
        {t('bd.programme')}
        <select value={code} onChange={(e) => setParams({ p: e.target.value })} className="h-10 min-w-64 rounded-lg border-[1.5px] border-line bg-surface px-3 text-[14px] font-normal text-ink focus:border-brand focus:outline-none">
          {(programmes.data ?? []).map((p) => <option key={p.code} value={p.code}>{p.title}</option>)}
        </select>
        {current?.counts && <span className="text-[13px] font-normal text-muted">{t('bd.current', { v: current.version ?? 0, areas: current.counts.duty_areas, outcomes: current.counts.outcomes })}</span>}
      </label>
      {can(session, 'programmes.manage') && <CurriculumStep code={code} hasDraft={!!current?.draft} />}
      <PackCheck code={code} canEdit={can(session, 'content.author')} />
      <PlanCard code={code} canBuild={can(session, 'content.author')} canGoLive={can(session, 'roles.manage_platform')} />
      <BuildSteps code={code} />
    </div>
  );
}

function Step({ n, title, lead, children }: { n: number; title: string; lead: string; children: React.ReactNode }) {
  return (
    <Card className="mb-5 p-5 sm:p-6">
      <div className="mb-4 flex items-start gap-3">
        <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-nav text-[14px] font-bold text-white">{n}</span>
        <div><h2 className="text-[17px] font-bold text-ink">{title}</h2><p className="mt-0.5 text-[13px] text-muted">{lead}</p></div>
      </div>
      {children}
    </Card>
  );
}

type PackReport = {
  version: number; status: string;
  /** SS-1: a legacy qualification built on unit standards (topics are unit standards, activities learning outcomes). */
  kind?: 'unit_standards' | 'unit_standard_folders'; saqa_id?: string | null;
  /** U2-3: with "Import, build and publish", the build started straight after the import. */
  launched?: boolean;
  modules: { code: string; title: string; credits: number | null; topics: number; skills: number; activities: number; documents: number }[];
  totals: { modules: number; topics: number; activities: number; documents: number; words: number; duplicates: number; credits: number | null };
  to_confirm: string[];
  /** U7-0: the route the curriculum points to, for HQ to confirm on the programme. */
  route?: ProgrammeRoute;
};

/** What a module pack brought in: every module with its topics, activities and documents, and anything to confirm. */
type PackState = { status: 'queued' | 'reading' | 'done' | 'failed'; file?: string; publish?: boolean; report?: PackReport; message?: string; at: string };

function PackResult({ report, code }: { report: PackReport; code: string }) {
  const { t, locale } = useI18n();
  const n = (x: number) => x.toLocaleString(intlLocale(locale));
  const us = report.kind === 'unit_standards' || report.kind === 'unit_standard_folders';
  return (
    <div className="mb-4">
      <p className="flex flex-wrap items-center gap-2 text-[14px] font-semibold text-ink">
        <CheckCircle2 className="size-4 text-[#0B7A5C]" />{t(report.status === 'published' ? 'bd.packDonePublished' : 'bd.packDoneReview', { n: report.version })}
      </p>
      {report.launched && <p className="mt-1 flex items-center gap-1.5 text-[13px] font-semibold text-brand"><Loader2 className="size-4 animate-spin" />{t('bd.packBuilding')}</p>}
      {report.route?.suggested && !report.route.confirmed && (
        <p className="mt-1 text-[13px] text-ink">{t('rt.import', { route: t(report.route.suggested.route === 'qcto' ? 'rt.qcto' : 'rt.legacy'), reason: report.route.suggested.reason })}{' '}
          <Link to={`/hq/programmes/${code}`} className="font-semibold text-brand hover:underline">{t('rt.importConfirm')}</Link></p>
      )}
      <p className="mt-1 text-[13px] text-muted">{t(us ? 'bd.usTotals' : 'bd.packTotals', { modules: report.totals.modules, topics: report.totals.topics, activities: report.totals.activities, documents: report.totals.documents, words: n(report.totals.words), credits: report.totals.credits ?? '—', saqa: report.saqa_id ?? '—' })}</p>
      {report.to_confirm.length > 0 && (
        <div className="mt-3 rounded-xl border border-[#F59E0B]/50 bg-[#FFF8E6] p-3 text-[13px] text-[#5C3B00]">
          <p className="flex items-center gap-1.5 font-semibold"><AlertTriangle className="size-4" />{t('bd.toConfirm')}</p>
          <ul className="mt-1 list-disc pl-5">{report.to_confirm.map((x) => <li key={x}>{x}</li>)}</ul>
        </div>
      )}
      <div className="mt-3 overflow-x-auto rounded-xl border border-line">
        <table className="w-full min-w-[34rem] text-left text-[13px]">
          <thead className="bg-surface-2 text-muted">
            <tr><th className="px-3 py-2 font-semibold">{t('bd.packModule')}</th><th className="px-3 py-2 text-right font-semibold">{t('bd.packCredits')}</th><th className="px-3 py-2 text-right font-semibold">{t(us ? 'bd.usStandards' : 'bd.packTopics')}</th><th className="px-3 py-2 text-right font-semibold">{t(us ? 'bd.usOutcomes' : 'bd.packActivities')}</th><th className="px-3 py-2 text-right font-semibold">{t('bd.packDocs')}</th></tr>
          </thead>
          <tbody>
            {report.modules.map((m) => (
              <tr key={m.code} className="border-t border-line">
                <td className="px-3 py-2 text-ink"><span className="font-mono text-[12px] font-bold text-brand">{m.code}</span> {m.title}</td>
                <td className="px-3 py-2 text-right tabular-nums">{m.credits ?? '—'}</td>
                <td className="px-3 py-2 text-right tabular-nums">{m.topics || '—'}</td>
                <td className="px-3 py-2 text-right tabular-nums">{m.activities || (m.skills ? m.skills : '—')}</td>
                <td className={cx('px-3 py-2 text-right tabular-nums', m.documents === 0 && 'font-semibold text-[#B42318]')}>{m.documents}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}

function CurriculumStep({ code, hasDraft }: { code: string; hasDraft: boolean }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const session = useSignedIn();
  const file = useRef<HTMLInputElement>(null);
  const [preview, setPreview] = useState<Structure | null>(null);
  // P1b (14 Dec 2026): a module pack (.zip) is read exactly and imported in one step, after a confirmation.
  const [pack, setPack] = useState<File | null>(null);
  useEffect(() => { setPreview(null); setPack(null); }, [code]);
  // 16 Dec 2026: the worker imports the pack (a big pack takes longer than a web request may run). The page follows
  // it every few seconds; the result, or why it failed, stays here (also after leaving and coming back).
  const state = useQuery({
    queryKey: ['pack-import', code], enabled: can(session, 'programmes.manage'),
    queryFn: async () => (await api<{ data: PackState | null }>(`/platform/programmes/${code}/module-pack`)).data,
    refetchInterval: (q) => (q.state.data?.status === 'queued' || q.state.data?.status === 'reading' ? 3000 : false),
  });
  const s = state.data ?? null;
  const busy = s?.status === 'queued' || s?.status === 'reading';
  const report = s?.status === 'done' ? s.report ?? null : null;
  const done = useRef<string | null>(null);
  useEffect(() => {
    if (s?.status === 'done' && done.current !== s.at) { done.current = s.at; void qc.invalidateQueries({ queryKey: ['hq-programmes'] }); void qc.invalidateQueries({ queryKey: ['build', code] }); }
  }, [s, qc, code]);
  const importPack = useMutation({
    mutationFn: ({ f, publish }: { f: File; publish: boolean }) => { const body = new FormData(); body.append('file', f); body.append('publish', publish ? '1' : '0'); return api<{ data: PackState }>(`/platform/programmes/${code}/module-pack`, { method: 'POST', body }); },
    onSuccess: (r) => { setPack(null); qc.setQueryData(['pack-import', code], r.data); void state.refetch(); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const read = useMutation({
    mutationFn: (f: File) => { const body = new FormData(); body.append('file', f); return api<{ data: Structure }>(`/platform/programmes/${code}/curriculum/read`, { method: 'POST', body }); },
    onSuccess: (r) => setPreview(r.data),
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const apply = useMutation({
    mutationFn: (publish: boolean) => api(`/platform/programmes/${code}/curriculum`, { method: 'POST', body: { structure: preview, publish } }),
    onSuccess: (_r, publish) => { toast(t(publish ? 'bd.published' : 'bd.sentForReview')); setPreview(null); void qc.invalidateQueries({ queryKey: ['hq-programmes'] }); void qc.invalidateQueries({ queryKey: ['build', code] }); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const outcomes = preview?.duty_areas.reduce((n, d) => n + d.outcomes.length, 0) ?? 0;

  return (
    <Step n={1} title={t('bd.s1')} lead={t('bd.s1Lead')}>
      <input ref={file} type="file" accept=".pdf,.docx,.txt,.md,.zip" className="hidden" onChange={(e) => { const f = e.target.files?.[0]; if (f) { if (f.name.toLowerCase().endsWith('.zip')) setPack(f); else read.mutate(f); } e.target.value = ''; }} />
      {pack && (
        <div className="rounded-xl border-[1.5px] border-brand/40 bg-brand-soft/40 p-4">
          <p className="flex items-center gap-2 text-[14px] font-semibold text-ink"><FileUp className="size-4 text-brand" />{pack.name}</p>
          <p className="mt-1 text-[13px] text-muted">{t('bd.packLead')}</p>
          <PackDiff code={code} file={pack} />
          <div className="mt-3 flex flex-wrap gap-2">
            {can(session, 'roles.manage_platform') && <Button loading={importPack.isPending} disabled={busy} onClick={() => importPack.mutate({ f: pack, publish: true })}>{t('bd.packPublish')}</Button>}
            <Button variant={can(session, 'roles.manage_platform') ? 'secondary' : 'primary'} loading={importPack.isPending} onClick={() => importPack.mutate({ f: pack, publish: false })}>{t('bd.packReview')}</Button>
            <Button variant="ghost" disabled={importPack.isPending} onClick={() => setPack(null)}>{t('bd.discard')}</Button>
          </div>
          {importPack.isPending && <p className="mt-2 flex items-center gap-2 text-[13px] text-muted"><Loader2 className="size-4 animate-spin" />{t('bd.packUploading')}</p>}
        </div>
      )}
      {busy && (
        <div role="status" className="mb-4 rounded-xl border-[1.5px] border-brand/40 bg-brand-soft/40 p-4">
          <p className="flex items-center gap-2 text-[14px] font-semibold text-ink"><Loader2 className="size-4 animate-spin text-brand" />{t('bd.packBackground', { file: s?.file ?? '' })}</p>
          <p className="mt-1 text-[13px] text-muted">{t('bd.packLeave')}</p>
        </div>
      )}
      {s?.status === 'failed' && (
        <div role="alert" className="mb-4 rounded-xl border-[1.5px] border-[#F5C2C0] bg-[#FDE8E7] p-4 text-[#7A1C14]">
          <p className="flex items-center gap-2 text-[14px] font-bold"><AlertTriangle className="size-4" />{t('bd.packFailed', { file: s.file ?? '' })}</p>
          <p className="mt-1 text-[13px]">{s.message}</p>
        </div>
      )}
      {report && <PackResult report={report} code={code} />}
      {!preview && !pack && !busy && (
        <div className="flex flex-wrap items-center gap-3">
          <Button icon={read.isPending ? <Loader2 className="size-4 animate-spin" /> : <Upload className="size-4" />} disabled={read.isPending || hasDraft} onClick={() => file.current?.click()}>
            {read.isPending ? t('bd.reading') : t('bd.upload')}
          </Button>
          <span className="text-[13px] text-muted">{hasDraft ? t('bd.hasDraft') : t('bd.uploadHint')}</span>
        </div>
      )}
      {preview && (
        <div>
          <p className="flex items-center gap-2 text-[14px] font-semibold text-ink"><FileUp className="size-4 text-brand" />{preview.file}<Badge tone="brand">{t('bd.found', { areas: preview.duty_areas.length, outcomes })}</Badge></p>
          {preview.qualifications[0] && (
            <p className="mt-1 text-[13px] text-muted">{[preview.qualifications[0].title, preview.qualifications[0].saqa_id && `SAQA ${preview.qualifications[0].saqa_id}`, preview.qualifications[0].nqf_level && `NQF ${preview.qualifications[0].nqf_level}`, preview.qualifications[0].credits && `${preview.qualifications[0].credits} credits`].filter(Boolean).join(' · ')}</p>
          )}
          {preview.to_confirm.length > 0 && (
            <div className="mt-3 rounded-xl border border-[#F59E0B]/50 bg-[#FFF8E6] p-3 text-[13px] text-[#5C3B00]">
              <p className="flex items-center gap-1.5 font-semibold"><AlertTriangle className="size-4" />{t('bd.toConfirm')}</p>
              <ul className="mt-1 list-disc pl-5">{preview.to_confirm.map((x) => <li key={x}>{x}</li>)}</ul>
            </div>
          )}
          <ol className="mt-4 max-h-[26rem] space-y-3 overflow-y-auto pr-1">
            {preview.duty_areas.map((d, i) => (
              <li key={d.title} className="rounded-xl border border-line p-3">
                <p className="text-[14px] font-semibold text-ink">{i + 1}. {d.title}</p>
                <ul className="mt-1.5 space-y-1">
                  {d.outcomes.map((o, k) => (
                    <li key={o.statement} className="text-[13px] text-ink"><span className="font-mono text-[12px] text-muted">M{i + 1}.{k + 1}</span> {o.statement}{o.plain_words && <span className="block pl-7 text-muted">{o.plain_words}</span>}</li>
                  ))}
                </ul>
              </li>
            ))}
          </ol>
          {/* C6c: content always comes across; outcomes are numbered by module and linked through the confirmed crosswalk. */}
          <p className="mt-4 rounded-xl border-[1.5px] border-line p-3 text-[14px] text-ink">
            <span className="font-semibold">{t('bd.carry')}</span><span className="block text-[13px] text-muted">{t('bd.carryHint')}</span>
          </p>
          <div className="mt-4 flex flex-wrap gap-2">
            {can(session, 'roles.manage_platform')
              ? <Button loading={apply.isPending} onClick={() => apply.mutate(true)}>{t('bd.usePublish')}</Button>
              : <Button loading={apply.isPending} onClick={() => apply.mutate(false)}>{t('bd.useReview')}</Button>}
            <Button variant="secondary" onClick={() => setPreview(null)}>{t('bd.discard')}</Button>
          </div>
        </div>
      )}
    </Step>
  );
}

function BuildSteps({ code }: { code: string }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const session = useSignedIn();
  const board = useQuery({
    queryKey: ['build', code],
    queryFn: async () => (await api<{ data: Board }>(`/platform/programmes/${code}/build`)).data,
    refetchInterval: (q) => (q.state.data?.progress?.status === 'running' ? 5000 : false),
  });
  const [kinds, setKinds] = useState<Kind[]>(KINDS);
  const [videos, setVideos] = useState(false);
  const start = useMutation({
    mutationFn: () => api(`/platform/programmes/${code}/build`, { method: 'POST', body: { kinds, videos } }),
    onSuccess: () => { toast(t('bd.started')); void qc.invalidateQueries({ queryKey: ['build', code] }); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const publish = useMutation({
    mutationFn: () => api<{ data: { published: string[]; waiting: number } }>(`/platform/programmes/${code}/build/publish`, { method: 'POST' }),
    onSuccess: (r) => { toast(t('bd.publishedN', { n: r.data.published.length, waiting: r.data.waiting })); void qc.invalidateQueries({ queryKey: ['build', code] }); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const b = board.data;
  if (!b) return <Skeleton className="h-64 rounded-2xl" />;
  const p = b.progress;
  const running = p?.status === 'running' || p?.status === 'paused';
  const toMake = kinds.reduce((n, k) => n + b.missing[k], 0);
  const ready = b.outcomes.flatMap((o) => KINDS.map((k) => o[k])).filter((i) => i && i.reviewed && (i.status !== 'published' || i.changed)).length;
  const live = b.outcomes.flatMap((o) => KINDS.map((k) => o[k])).filter((i) => i?.status === 'published' && !i.changed).length;

  return (
    <>
      <Step n={2} title={t('bd.s2')} lead={t('bd.s2Lead', { n: b.outcomes.length })}>
        <div className="grid gap-2 sm:grid-cols-3">
          {KINDS.map((k) => {
            const Icon = ICON[k];
            const on = kinds.includes(k);
            return (
              <label key={k} className={cx('flex cursor-pointer items-start gap-2.5 rounded-xl border-[1.5px] p-3 transition', on ? 'border-brand bg-brand-soft/60' : 'border-line')}>
                <input type="checkbox" className="mt-1" checked={on} disabled={running} onChange={() => setKinds((x) => (on ? x.filter((y) => y !== k) : [...x, k]))} />
                <span>
                  <span className="flex items-center gap-1.5 text-[14px] font-semibold text-ink"><Icon className="size-4 text-brand" />{t(LABEL[k])}</span>
                  <span className="block text-[12px] text-muted">{t('bd.missing', { n: b.missing[k] })}{k === 'lesson' && !b.avatar ? ` · ${t('bd.noAvatar')}` : ''}</span>
                </span>
              </label>
            );
          })}
        </div>
        <BuildProgress code={code} canControl={can(session, 'content.author')} />
        {b.avatar && kinds.includes('lesson') && (
          <label className="mt-3 flex gap-2.5 text-[14px] text-ink">
            <input type="checkbox" className="mt-1 size-4 shrink-0 accent-[var(--color-brand)]" checked={videos} disabled={running} onChange={(e) => setVideos(e.target.checked)} />
            <span><span className="font-semibold">{t('bd.videos', { min: Math.max(1, Math.round(b.missing.lesson * 0.75)) })}</span><span className="block text-[13px] text-muted">{t('bd.videosHint')}</span></span>
          </label>
        )}
        {can(session, 'content.author') && (
          <div className="mt-4 flex flex-wrap items-center gap-3">
            <Button icon={<Sparkles className="size-4" />} loading={start.isPending} disabled={running || toMake === 0 || kinds.length === 0} onClick={() => start.mutate()}>{t('bd.generate', { n: toMake })}</Button>
            <span className="text-[13px] text-muted">{toMake === 0 ? t('bd.nothing') : t('bd.time', { min: Math.max(1, Math.round(toMake * 0.7)) })}</span>
          </div>
        )}
      </Step>

      <Step n={3} title={t('bd.s3')} lead={t('bd.s3Lead')}>
        <div className="mb-3 flex flex-wrap items-center gap-3">
          {can(session, 'content.publish') && <Button loading={publish.isPending} disabled={ready === 0} onClick={() => publish.mutate()}>{t('bd.publishReviewed', { n: ready })}</Button>}
          <span className="text-[13px] text-muted">{t('bd.liveCount', { n: live })}</span>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full min-w-[640px] text-left text-[13px]">
            <thead><tr className="border-b border-line text-muted">
              <th className="py-2 pr-3 font-semibold">{t('bd.outcome')}</th>
              {KINDS.map((k) => <th key={k} className="py-2 pr-3 font-semibold">{t(LABEL[k])}</th>)}
            </tr></thead>
            <tbody>
              {b.outcomes.map((o, i) => (
                <Fragment key={o.code}>
                  {(i === 0 || b.outcomes[i - 1]!.area !== o.area) && (
                    <tr><td colSpan={4} className="pt-4 pb-1 text-[12px] font-bold uppercase tracking-wide text-muted">{o.area}. {o.area_title}</td></tr>
                  )}
                  <tr className="border-b border-line/60 align-top">
                    <td className="py-2 pr-3"><span className="font-mono text-[12px] text-muted">{o.code}</span><span className="block max-w-xs text-ink">{o.plain_words || o.statement}</span></td>
                    {KINDS.map((k) => <td key={k} className="py-2 pr-3"><Chip code={code} kind={k} item={o[k]} queued={!!p && running && p.items.some((x) => x.status === 'queued' && ((x.outcome === o.code && x.kind === k) || (k === 'assessment' && x.kind === 'repair' && (x.code === o.assessment?.code || x.outcome === o.code))))} /></td>)}
                  </tr>
                </Fragment>
              ))}
            </tbody>
          </table>
        </div>
      </Step>
    </>
  );
}

function Chip({ code, kind, item, queued }: { code: string; kind: Kind; item: Item; queued: boolean }) {
  const { t } = useI18n();
  if (!item) return queued ? <span className="inline-flex items-center gap-1 text-muted"><Loader2 className="size-3.5 animate-spin" />{t('bd.queued')}</span> : <span className="text-muted">{t('bd.none')}</span>;
  const to = `/hq/programmes/${code}/${kind === 'lesson' ? 'lessons' : kind === 'simulator' ? 'scenarios' : 'assessment'}/${item.id}`;
  const live = item.status === 'published' && !item.changed;
  return (
    <Link to={to} className="group block rounded-lg border border-line px-2 py-1.5 hover:border-brand/50 hover:bg-brand-soft/50">
      <span className="block font-mono text-[11px] text-muted">{item.code}</span>
      <span className={cx('mt-0.5 inline-flex items-center gap-1 text-[12px] font-semibold', live ? 'text-[#0B7A5C]' : item.reviewed ? 'text-brand' : 'text-[#B45309]')}>
        {live ? <><CheckCircle2 className="size-3.5" />{t('bd.live')}</> : item.reviewed ? t('bd.reviewed') : item.ai ? t('bd.aiDraft') : t('bd.draft')}
      </span>
      {/* 19 Dec 2026: why a test is held, and that the next build repairs it */}
      {!live && (item.problems?.length ?? 0) > 0 && <span className="mt-0.5 block text-[11px] leading-snug text-[#B45309]" title={item.problems!.join(' ')}>{t('bd.held', { reason: item.problems![0]! })}</span>}
    </Link>
  );
}

import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { BookOpen, Box, Check, GitMerge, PlayCircle, Sparkles, X } from 'lucide-react';
import type { CoverageChannel, CoverageStatus, ProgrammeCoverage, ProgrammeVersionContent } from '@simuwork/core';
import type { MessageKey } from '@simuwork/core/locales/en';
import { Badge, Button, Card, cx, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { ReadinessRing } from './ReadinessRing';
import { useSignedIn } from '../../app/access';
import { can } from '../../lib/session';

const STATUSES: CoverageStatus[] = ['planned', 'in_production', 'linked'];
const TONE: Record<CoverageStatus | 'none', string> = {
  none: 'border-dashed border-line text-muted bg-transparent',
  planned: 'border-transparent bg-brand-soft text-brand',
  in_production: 'border-transparent bg-[#FDF4E1] text-[#8A5A00] dark:bg-[#8A5A00]/25 dark:text-[#F5C46B]',
  linked: 'border-transparent bg-[#E6F6F1] text-[#0B7A5C] dark:bg-[#0B7A5C]/20 dark:text-[#5FD3B1]',
};
type Filter = 'all' | 'gaps' | 'planned' | 'ready';

const coverageKey = (code: string) => ['hq-coverage', code] as const;

/** HQ coverage map: per outcome, how a simulator and a course cover it; readiness for the programme. */
export function CoverageTab({ code, content, editable }: { code: string; content: ProgrammeVersionContent; editable: boolean }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [filter, setFilter] = useState<Filter>('all');
  const map = useQuery({ queryKey: coverageKey(code), queryFn: async () => (await api<{ data: ProgrammeCoverage }>(`/platform/programmes/${code}/coverage`)).data });
  const save = useMutation({
    mutationFn: ({ outcome, channel, status }: { outcome: string; channel: CoverageChannel; status: CoverageStatus | null }) =>
      api<{ data: ProgrammeCoverage }>(`/platform/programmes/${code}/coverage/${outcome}`, { method: 'PUT', body: { channel, status } }),
    onSuccess: (res) => {
      qc.setQueryData(coverageKey(code), res.data);
      void qc.invalidateQueries({ queryKey: ['hq-coverage-overview'] });
    },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });

  if (!map.data) return <Skeleton className="h-96" />;
  const { summary, outcomes } = map.data;
  const gaps = summary.outcomes - summary.ready - summary.planned;
  const stateOf = (c: string): Exclude<Filter, 'all'> => {
    const row = outcomes[c];
    if (row?.simulator?.status === 'linked' || row?.course?.status === 'linked') return 'ready';
    return row?.simulator || row?.course ? 'planned' : 'gaps';
  };

  return (
    <div className="space-y-5">
      <Card className="flex flex-col gap-6 p-5 sm:flex-row sm:items-center">
        <ReadinessRing value={summary.readiness} size={112} label={t('cov.readiness')} />
        <div className="grid flex-1 grid-cols-3 gap-3">
          <Stat label={t('cov.ready')} value={summary.ready} tone="text-[#0B7A5C] dark:text-[#5FD3B1]" />
          <Stat label={t('cov.inProgress')} value={summary.planned} tone="text-brand" />
          <Stat label={t('cov.gaps')} value={gaps} tone="text-[#B42328] dark:text-[#FF9A9E]" />
          <p className="col-span-3 text-[13px] text-muted">{t('cov.explain')}</p>
        </div>
      </Card>

      <CrosswalkPanel code={code} />

      <TeachingPanel code={code} />

      <div role="radiogroup" aria-label={t('cov.filter')} className="inline-flex rounded-xl bg-surface-2 p-1">
        {(['all', 'gaps', 'planned', 'ready'] as Filter[]).map((f) => (
          <button key={f} role="radio" aria-checked={filter === f} onClick={() => setFilter(f)} className={cx('h-8 rounded-lg px-3 text-[13px] font-semibold transition', filter === f ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink')}>
            {t(`cov.filter.${f}` as MessageKey)}
          </button>
        ))}
      </div>

      {content.duty_areas.map((area) => {
        const rows = area.outcomes.filter((o) => filter === 'all' || stateOf(o.code) === filter);
        if (rows.length === 0) return null;
        return (
          <Card key={area.number} className="overflow-hidden p-0">
            <div className="flex items-center gap-3 border-b border-line bg-surface-2/50 px-5 py-3">
              <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-brand text-[12px] font-bold text-white">{area.number}</span>
              <h3 className="text-[15px] font-bold text-ink">{area.title}</h3>
            </div>
            <ul className="divide-y divide-line">
              {rows.map((o) => (
                <li key={o.code} className="flex flex-col gap-3 px-5 py-3 md:flex-row md:items-center">
                  <span className="h-fit w-fit shrink-0 rounded-md bg-surface-2 px-1.5 py-0.5 font-mono text-[11px] font-bold text-muted">{o.code}</span>
                  <p className="min-w-0 flex-1 text-[14px] text-ink">{o.statement}</p>
                  <div className="flex shrink-0 gap-2">
                    {(['simulator', 'course'] as CoverageChannel[]).map((channel) => (
                      <StatusPicker
                        key={channel}
                        channel={channel}
                        outcome={o.code}
                        value={outcomes[o.code]?.[channel]?.status ?? null}
                        title={outcomes[o.code]?.[channel]?.title ?? null}
                        editable={editable}
                        onChange={(status) => save.mutate({ outcome: o.code, channel, status })}
                      />
                    ))}
                  </div>
                </li>
              ))}
            </ul>
          </Card>
        );
      })}
    </div>
  );
}

function Stat({ label, value, tone }: { label: string; value: number; tone: string }) {
  return (
    <div className="rounded-xl bg-surface-2/60 px-3 py-2.5">
      <div className={cx('text-[24px] font-bold tabular-nums', tone)}>{value}</div>
      <div className="text-[12px] font-semibold text-muted">{label}</div>
    </div>
  );
}

function StatusPicker({ channel, outcome, value, title, editable, onChange }: {
  channel: CoverageChannel; outcome: string; value: CoverageStatus | null; title: string | null; editable: boolean; onChange: (s: CoverageStatus | null) => void;
}) {
  const { t } = useI18n();
  const Icon = channel === 'simulator' ? Box : PlayCircle;
  const label = `${t(`cov.channel.${channel}` as MessageKey)} · ${outcome}`;
  const text = t(`cov.status.${value ?? 'none'}` as MessageKey);
  const cls = cx('inline-flex h-8 min-w-[9.5rem] items-center gap-1.5 rounded-full border px-2.5 text-[12px] font-semibold', TONE[value ?? 'none']);

  if (!editable) {
    return <span className={cls} title={title ?? undefined}><Icon className="size-3.5" aria-hidden />{t(`cov.channel.${channel}` as MessageKey)}: {text}</span>;
  }
  return (
    <label className={cx(cls, 'relative cursor-pointer focus-within:ring-2 focus-within:ring-brand/40')} title={title ?? undefined}>
      <Icon className="size-3.5 shrink-0" aria-hidden />
      <span className="truncate">{t(`cov.channel.${channel}` as MessageKey)}: {text}</span>
      <select aria-label={label} value={value ?? ''} onChange={(e) => onChange((e.target.value || null) as CoverageStatus | null)} className="absolute inset-0 cursor-pointer opacity-0">
        <option value="">{t('cov.status.none')}</option>
        {STATUSES.map((s) => <option key={s} value={s}>{t(`cov.status.${s}` as MessageKey)}</option>)}
      </select>
    </label>
  );
}

interface CrosswalkLink { to: string; statement: string | null; status: 'proposed' | 'ai' | 'mcs' | 'confirmed'; reason: string | null }
interface CrosswalkView {
  sources: { code: string; statement: string | null; items: number; links: CrosswalkLink[] }[];
  outcomes: { code: string; statement: string; area: string }[];
  unconfirmed: number;
}

/**
 * C6c: content that came across from an earlier outcome framework keeps the codes it was tagged with. Here the AI
 * proposes which curriculum outcomes each earlier one serves, and an expert confirms, rejects or adds each link: only
 * confirmed links reach the content and the readiness above. Shown only while some content carries earlier codes.
 */
function CrosswalkPanel({ code }: { code: string }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const session = useSignedIn();
  const expert = can(session, 'content.review');
  const proposer = can(session, 'programmes.manage') || can(session, 'content.publish');
  const key = ['hq-crosswalk', code] as const;
  const q = useQuery({ queryKey: key, queryFn: async () => (await api<{ data: CrosswalkView }>(`/platform/programmes/${code}/crosswalk`)).data });
  const [adding, setAdding] = useState<Record<string, string>>({});
  const done = (data: CrosswalkView) => { qc.setQueryData(key, data); void qc.invalidateQueries({ queryKey: coverageKey(code) }); };
  const fail = (e: unknown) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error');
  const propose = useMutation({
    mutationFn: () => api<{ data: CrosswalkView; proposed: number }>(`/platform/programmes/${code}/crosswalk/propose`, { method: 'POST' }),
    onSuccess: (r) => { done(r.data); toast(t('cw.proposed', { n: r.proposed })); }, onError: fail,
  });
  const confirmAll = useMutation({
    mutationFn: () => api<{ data: CrosswalkView; confirmed: number }>(`/platform/programmes/${code}/crosswalk/confirm-all`, { method: 'POST' }),
    onSuccess: (r) => { done(r.data); toast(t('cw.confirmedAll', { n: r.confirmed })); }, onError: fail,
  });
  const decide = useMutation({
    mutationFn: ({ from, to, ok }: { from: string; to: string; ok: boolean }) =>
      api<{ data: CrosswalkView }>(`/platform/programmes/${code}/crosswalk`, { method: ok ? 'PUT' : 'DELETE', body: { from, to } }),
    onSuccess: (r) => done(r.data), onError: fail,
  });
  const v = q.data;
  if (!v || v.sources.length === 0) return null;
  return (
    <Card className="p-5">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="max-w-2xl">
          <h3 className="flex items-center gap-2 text-[16px] font-bold text-ink"><GitMerge aria-hidden className="size-4.5 text-brand" />{t('cw.title')}</h3>
          <p className="mt-1 text-[13px] text-muted">{t('cw.lead')}</p>
          {v.unconfirmed > 0 && <p className="mt-2 text-[13px] font-semibold text-[#8A5A00] dark:text-[#F5C46B]">{t('cw.waiting', { n: v.unconfirmed })}</p>}
        </div>
        <div className="flex flex-wrap gap-2">
          {proposer && <Button variant="secondary" loading={propose.isPending} onClick={() => propose.mutate()}><Sparkles className="size-4" />{t('cw.propose')}</Button>}
          {expert && v.sources.some((s) => s.links.some((l) => l.status !== 'confirmed')) && (
            <Button loading={confirmAll.isPending} onClick={() => confirmAll.mutate()}><Check className="size-4" />{t('cw.confirmAll')}</Button>
          )}
        </div>
      </div>
      <ul className="mt-4 divide-y divide-line">
        {v.sources.map((s) => (
          <li key={s.code} className="grid gap-2 py-3 md:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
            <div>
              <span className="rounded-md bg-surface-2 px-1.5 py-0.5 font-mono text-[11px] font-bold text-muted">{s.code}</span>
              <p className="mt-1 text-[14px] text-ink">{s.statement ?? t('cw.noStatement')}</p>
              <p className="text-[12px] text-muted">{t('cw.items', { n: s.items })}</p>
            </div>
            <div className="flex flex-col gap-2">
              {s.links.length === 0 && <p className="text-[13px] text-muted">{t('cw.none')}</p>}
              {s.links.map((l) => (
                <div key={l.to} className={cx('rounded-lg border p-2.5', l.status === 'confirmed' ? 'border-[#0B7A5C]/40' : 'border-dashed border-line')}>
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="font-mono text-[11px] font-bold text-muted">{l.to}</span>
                    <span className="min-w-0 flex-1 text-[13px] text-ink">{l.statement}</span>
                    {l.status === 'confirmed' ? <Badge tone="success">{t('cw.confirmed')}</Badge> : l.status === 'ai' ? <Badge tone="brand">{t('cw.aiLinked')}</Badge> : l.status === 'mcs' ? <Badge tone="brand">{t('cw.mcsLinked')}</Badge> : <Badge tone="warning">{t('cw.proposedBadge')}</Badge>}
                  </div>
                  {l.reason && <p className="mt-1 text-[12px] text-muted">{l.reason}</p>}
                  {expert && (
                    <div className="mt-2 flex gap-2">
                      {l.status !== 'confirmed' && <Button size="sm" disabled={decide.isPending} onClick={() => decide.mutate({ from: s.code, to: l.to, ok: true })}><Check className="size-3.5" />{t('cw.confirm')}</Button>}
                      <Button size="sm" variant="ghost" disabled={decide.isPending} onClick={() => decide.mutate({ from: s.code, to: l.to, ok: false })}><X className="size-3.5" />{t(l.status === 'proposed' ? 'cw.reject' : 'cw.remove')}</Button>
                    </div>
                  )}
                </div>
              ))}
              {expert && (
                <div className="flex gap-2">
                  <select aria-label={t('cw.addFor', { code: s.code })} value={adding[s.code] ?? ''} onChange={(e) => setAdding({ ...adding, [s.code]: e.target.value })}
                    className="h-9 min-w-0 flex-1 rounded-lg border-[1.5px] border-line bg-surface px-2 text-[13px] text-ink">
                    <option value="">{t('cw.choose')}</option>
                    {v.outcomes.filter((o) => !s.links.some((l) => l.to === o.code)).map((o) => <option key={o.code} value={o.code}>{o.code}: {o.statement}</option>)}
                  </select>
                  <Button size="sm" variant="secondary" disabled={!adding[s.code] || decide.isPending} onClick={() => { decide.mutate({ from: s.code, to: adding[s.code]!, ok: true }); setAdding({ ...adding, [s.code]: '' }); }}>{t('cw.add')}</Button>
                </div>
              )}
            </div>
          </li>
        ))}
      </ul>
    </Card>
  );
}

interface TeachingRow { code: string; unit: number; area: string; title: string; lessons: { id: string; code: string; title: string; status: string }[]; questions: number; simulators: number }
interface TeachingView { version: number | null; target: number; summary: { outcomes: number; lessons: number; banked: number; simulators: number }; outcomes: TeachingRow[] }

/**
 * P3-2: what teaches each outcome, counted from the content: its lessons, its questions (the target is a bank of
 * ten for the mastery quizzes) and its simulators. Opens on the gaps: outcomes with no lesson or a small bank.
 */
function TeachingPanel({ code }: { code: string }) {
  const { t } = useI18n();
  const [all, setAll] = useState(false);
  const q = useQuery({ queryKey: ['hq-teaching', code], queryFn: async () => (await api<{ data: TeachingView }>(`/platform/programmes/${code}/teaching`)).data });
  if (!q.data || q.data.outcomes.length === 0) return null;
  const { summary, target } = q.data;
  const gap = (r: TeachingRow) => r.lessons.length === 0 || r.questions < target;
  const rows = q.data.outcomes.filter((r) => all || gap(r));
  return (
    <Card className="space-y-4 p-5">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h3 className="flex items-center gap-2 text-[16px] font-bold text-ink"><BookOpen className="size-5 text-brand" />{t('cov.t.title')}</h3>
          <p className="mt-1 max-w-2xl text-[13px] text-muted">{t('cov.t.lead', { n: target })}</p>
        </div>
        <Button size="sm" variant="ghost" onClick={() => setAll((x) => !x)}>{t(all ? 'cov.t.gapsOnly' : 'cov.t.showAll')}</Button>
      </div>
      <div className="grid grid-cols-3 gap-3">
        <Stat label={t('cov.t.lessons', { n: summary.outcomes })} value={summary.lessons} tone="text-brand" />
        <Stat label={t('cov.t.banked', { n: target })} value={summary.banked} tone="text-[#0B7A5C] dark:text-[#5FD3B1]" />
        <Stat label={t('cov.t.simulators')} value={summary.simulators} tone="text-ink" />
      </div>
      {rows.length === 0 ? <p className="text-[13px] text-[#0B7A5C]">{t('cov.t.none')}</p> : (
        <div className="overflow-x-auto rounded-xl border border-line">
          <table className="w-full min-w-[40rem] text-left text-[13px]">
            <thead className="bg-surface-2 text-muted">
              <tr><th className="px-3 py-2 font-semibold">{t('cov.t.outcome')}</th><th className="px-3 py-2 font-semibold">{t('cov.t.lesson')}</th><th className="px-3 py-2 text-right font-semibold">{t('cov.t.questions')}</th><th className="px-3 py-2 text-right font-semibold">{t('cov.t.sims')}</th></tr>
            </thead>
            <tbody>
              {rows.map((r) => (
                <tr key={r.code} className="border-t border-line align-top">
                  <td className="px-3 py-2"><span className="font-mono text-[11px] font-bold text-muted">{r.code}</span><span className="block text-ink">{r.title}</span></td>
                  <td className="px-3 py-2">{r.lessons.length === 0 ? <span className="font-semibold text-[#B42318]">{t('cov.t.noLesson')}</span> : r.lessons.map((l) => <span key={l.id} className="block text-ink">{l.title} <span className="text-muted">· {l.status}</span></span>)}</td>
                  <td className={cx('px-3 py-2 text-right tabular-nums', r.questions < target ? 'font-semibold text-[#B42318]' : 'text-[#0B7A5C]')}>{r.questions}/{target}</td>
                  <td className="px-3 py-2 text-right tabular-nums">{r.simulators || '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </Card>
  );
}

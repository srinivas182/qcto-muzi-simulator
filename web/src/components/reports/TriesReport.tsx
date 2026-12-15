import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Download } from 'lucide-react';
import type { AttemptsReport } from '@simuwork/core';
import { Button, Card, cx, Skeleton, useToast } from '../ui';
import { api, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { can, useSession } from '../../lib/session';

const mins = (s: number) => `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;

/**
 * U3-2: a learner's every try for the provider: the consolidated mark (best real job per topic, averaged), the topics,
 * the mid-course and final apart with every attempt, and every simulator try with its marks by outcome. Excel (CSV).
 */
export function TriesReport({ eid, name }: { eid: string; name: string }) {
  const { t, locale } = useI18n();
  const toast = useToast();
  const { data: session } = useSession();
  const [mode, setMode] = useState<'all' | 'job' | 'practice'>('all');
  const q = useQuery({ queryKey: ['report-attempts', eid], queryFn: async () => (await api<{ data: AttemptsReport }>(`/enrolments/${eid}/attempts`)).data });
  const r = q.data;
  if (!r) return <Skeleton className="h-64 rounded-2xl" />;
  const date = (d: string | null) => (d ? new Date(d).toLocaleString(locale, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '–');
  const tries = r.simulators.filter((x) => mode === 'all' || x.mode === mode);
  const stage = (s: AttemptsReport['mid']) => (s.tries === 0 ? t('mb.none') : `${s.best ?? '–'}% · ${t('mb.tries', { n: s.tries })}${s.passed ? ` · ${t('mb.passed')}` : ''}`);
  return (
    <section aria-label={t('mb.title')} className="space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <h2 className="flex-1 text-[18px] font-bold text-ink">{t('mb.title')}</h2>
        {can(session, 'reports.export') && <Button size="sm" variant="secondary" icon={<Download className="size-4" />} onClick={() => downloadFile(`/enrolments/${eid}/attempts.csv`, `attempts-${name}.csv`).catch(() => toast(t('common.error'), 'error'))}>{t('mb.excel')}</Button>}
      </div>
      <div className="grid gap-3 sm:grid-cols-3">
        <Card className="p-4"><p className="text-[12px] font-semibold text-muted">{t('mb.consolidated')}</p><p className="mt-1 text-[26px] font-bold text-ink">{r.consolidated.mark ?? '–'}%</p><p className="text-[12px] text-muted">{t('mb.consolidatedLead', { n: r.consolidated.with_job, total: r.consolidated.topics })}</p></Card>
        <Card className="p-4"><p className="text-[12px] font-semibold text-muted">{t('ca.mid')}</p><p className="mt-1 text-[16px] font-bold text-ink">{stage(r.mid)}</p></Card>
        <Card className="p-4"><p className="text-[12px] font-semibold text-muted">{t('ca.final')}</p><p className="mt-1 text-[16px] font-bold text-ink">{stage(r.final)}</p></Card>
      </div>
      {r.topics.length > 0 && (
        <Card className="overflow-x-auto p-0">
          <table className="w-full text-left text-[13px]">
            <caption className="px-4 py-2.5 text-left text-[14px] font-bold text-ink">{t('mb.topics')}</caption>
            <thead className="text-muted"><tr><th className="px-4 py-2">{t('mb.topic')}</th><th className="px-2 py-2">{t('mb.practiceTries')}</th><th className="px-2 py-2">{t('mb.jobTries')}</th><th className="px-2 py-2">{t('mb.bestJob')}</th></tr></thead>
            <tbody>{r.topics.map((x) => (
              <tr key={x.unit} className="border-t border-line text-ink"><td className="px-4 py-2">{x.title}</td><td className="px-2 py-2">{x.practice}</td><td className="px-2 py-2">{x.jobs}</td>
                <td className={cx('px-2 py-2 font-semibold', x.passed ? 'text-[#0B7A5C]' : x.best_job === null ? 'text-muted' : 'text-[#B45309]')}>{x.best_job === null ? '–' : `${x.best_job}%`}</td></tr>
            ))}</tbody>
          </table>
        </Card>
      )}
      {r.assessments.length > 0 && (
        <Card className="overflow-x-auto p-0">
          <table className="w-full text-left text-[13px]">
            <caption className="px-4 py-2.5 text-left text-[14px] font-bold text-ink">{t('mb.assessments')}</caption>
            <thead className="text-muted"><tr><th className="px-4 py-2">{t('mb.which')}</th><th className="px-2 py-2">{t('mb.when')}</th><th className="px-2 py-2">{t('ca.colA')}</th><th className="px-2 py-2">{t('ca.colB')}</th><th className="px-2 py-2">{t('ca.colScore')}</th><th className="px-2 py-2">{t('ca.colTime')}</th></tr></thead>
            <tbody>{r.assessments.map((a) => (
              <tr key={a.id} className="border-t border-line align-top text-ink">
                <td className="px-4 py-2">{t(a.stage === 'mid' ? 'ca.mid' : 'ca.final')} · {a.attempt}</td><td className="px-2 py-2">{date(a.started_at)}</td>
                <td className="px-2 py-2">{a.part_a.score ?? '–'}%<span className="block text-[11px] text-muted">{a.part_a.units.map((u) => `${u.unit}: ${u.right}/${u.asked}`).join(' · ')}</span></td>
                <td className="px-2 py-2">{a.part_b.score ?? '–'}%<span className="block text-[11px] text-muted">{a.part_b.jobs.map((j) => `${j.title} ${j.score ?? 0}%`).join(' · ')}</span></td>
                <td className="px-2 py-2 font-semibold">{a.score ?? '–'}% {a.passed === true ? `· ${t('mb.passed')}` : a.finished ? `· ${t('ca.notPassed')}` : `· ${t('mb.inProgress')}`}</td>
                <td className="px-2 py-2">{a.minutes_taken ? t('lp.minutes', { n: a.minutes_taken }) : '–'}</td>
              </tr>
            ))}</tbody>
          </table>
        </Card>
      )}
      <Card className="overflow-x-auto p-0">
        <div className="flex flex-wrap items-center gap-2 px-4 py-2.5">
          <h3 className="flex-1 text-[14px] font-bold text-ink">{t('mb.allTries', { n: r.simulators.length })}</h3>
          <div role="radiogroup" aria-label={t('mb.show')} className="flex gap-1">
            {(['all', 'job', 'practice'] as const).map((m) => <button key={m} type="button" role="radio" aria-checked={mode === m} onClick={() => setMode(m)} className={cx('rounded-full px-3 py-1 text-[12px] font-semibold', mode === m ? 'bg-brand-soft text-brand' : 'bg-surface-2 text-muted')}>{t(`mb.f.${m}`)}</button>)}
          </div>
        </div>
        {tries.length === 0 ? <p className="px-4 pb-4 text-[13px] text-muted">{t('mb.noTries')}</p> : (
          <table className="w-full text-left text-[13px]">
            <thead className="text-muted"><tr><th className="px-4 py-2">{t('mb.when')}</th><th className="px-2 py-2">{t('mb.simulator')}</th><th className="px-2 py-2">{t('mb.mode')}</th><th className="px-2 py-2">{t('mb.time')}</th><th className="px-2 py-2">{t('mb.score')}</th><th className="px-2 py-2">{t('mb.criteria')}</th></tr></thead>
            <tbody>{tries.map((x) => (
              <tr key={x.id} className="border-t border-line align-top text-ink">
                <td className="px-4 py-2 whitespace-nowrap">{date(x.at)}</td>
                <td className="px-2 py-2">{x.title}<span className="block text-[11px] text-muted">{x.family}{x.level ? ` · L${x.level}` : ''}</span></td>
                <td className="px-2 py-2">{t(x.mode === 'job' ? 'mb.f.job' : 'mb.f.practice')}</td>
                <td className="px-2 py-2 whitespace-nowrap">{mins(x.seconds)}{x.limit_seconds ? ` / ${Math.round(x.limit_seconds / 60)} min` : ''}{x.timed_out ? <span className="block text-[11px] font-semibold text-[#B42318]">{t('mb.timedOut')}</span> : null}{x.away > 0 ? <span className="block text-[11px] text-muted">{t('mb.away', { n: x.away })}</span> : null}</td>
                <td className={cx('px-2 py-2 font-semibold', x.passed ? 'text-[#0B7A5C]' : 'text-ink')}>{x.score ?? '–'}%{x.passed ? ` · ${t('mb.passed')}` : ''}</td>
                <td className="px-2 py-2 text-[12px]">{x.criteria.map((c) => `${c.outcome} ${c.right}/${c.total}`).join(' · ')}</td>
              </tr>
            ))}</tbody>
          </table>
        )}
      </Card>
    </section>
  );
}

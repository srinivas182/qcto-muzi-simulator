import { useMemo, useState } from 'react';
import { Link } from 'react-router';
import { AlertTriangle, Play } from 'lucide-react';
import type { AttemptsReport, TryRow } from '@simuwork/core';
import { cx, Skeleton } from '../ui';
import { useI18n } from '../../lib/i18n';
import { useSession } from '../../lib/session';
import { intlLocale } from '@simuwork/core';

const clock = (s: number) => `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
const hm = (s: number) => `${Math.floor(s / 3600)}h ${String(Math.round((s % 3600) / 60)).padStart(2, '0')}m`;
const tone = (n: number | null | undefined, pass = 70) => (n === null || n === undefined ? 'text-muted' : n >= pass ? 'text-[#0B7A5C]' : n >= 50 ? 'text-[#B45309]' : 'text-[#B42318]');

/**
 * U5-4a (approved preview T2): a learner's simulator attempts for the provider. Six totals (attempts, scenarios seen,
 * real jobs passed, best and average, time in simulators, the consolidated mark); every try with its job, time against
 * the limit, marks by criterion, total, result and replay; consolidated by topic; and the weakest criteria.
 */
export function SimAttempts({ r, mode, topic }: { r: AttemptsReport | undefined; mode: 'all' | 'job' | 'practice'; topic: number | 'all' }) {
  const { t, locale } = useI18n();
  const { data: session } = useSession();
  const canReplay = !!session?.navigation.some((n) => n.id === 'assess');
  const [all, setAll] = useState(false);
  const tries = useMemo(() => (r?.simulators ?? []).filter((x) => (mode === 'all' || x.mode === mode) && (topic === 'all' || x.unit === topic)), [r, mode, topic]);
  if (!r) return <Skeleton className="h-96 rounded-2xl" />;
  const jobs = r.simulators.filter((x) => x.mode === 'job');
  const scored = jobs.filter((x) => x.score !== null);
  const avg = scored.length ? Math.round(scored.reduce((n, x) => n + (x.score ?? 0), 0) / scored.length) : null;
  const best = scored.length ? Math.max(...scored.map((x) => x.score ?? 0)) : null;
  const seen = new Set(r.simulators.map((x) => x.activity_id)).size;
  const seconds = r.simulators.reduce((n, x) => n + x.seconds, 0);
  const date = (d: string | null) => (d ? new Date(d).toLocaleString(intlLocale(locale), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '–');
  const shown = all ? tries : tries.slice(0, 12);
  const result = (x: TryRow) => x.critical ? ['lr.r.critical', 'bg-[#FDE8E7] text-[#B42318]'] as const : x.mode === 'practice' ? ['lr.r.practice', 'bg-surface-2 text-muted'] as const
    : x.passed ? ['lr.r.pass', 'bg-[#E7F6F0] text-[#0B7A5C]'] as const : ['lr.r.fail', 'bg-[#FFF1DB] text-[#B45309]'] as const;
  return (
    <div className="space-y-5">
      <section aria-label={t('lr.totals')} className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
        <Tile label={t('lr.attempts')} value={String(r.simulators.length)} sub={t('lr.attemptsSub', { practice: r.simulators.length - jobs.length, job: jobs.length })} />
        <Tile label={t('lr.seen')} value={String(seen)} sub={seen === r.simulators.length && seen > 0 ? t('lr.allDifferent') : undefined} />
        <Tile label={t('lr.jobsPassed')} value={`${jobs.filter((x) => x.passed).length} / ${jobs.length}`} />
        <Tile label={t('lr.bestAvg')} value={best === null ? '–' : `${best} · ${avg}`} sub={t('lr.realOnly')} />
        <Tile label={t('lr.time')} value={hm(seconds)} />
        <Tile label={t('mb.consolidated')} value={r.consolidated.mark === null ? '–' : `${r.consolidated.mark}%`} sub={t('lr.consolidatedSub')} valueClass={tone(r.consolidated.mark)} />
      </section>

      <section aria-label={t('mb.allTries', { n: tries.length })} className="overflow-x-auto rounded-2xl border border-line bg-surface">
        {tries.length === 0 ? <p className="p-5 text-[14px] text-muted">{t('mb.noTries')}</p> : (
          <table className="w-full min-w-[980px] text-left text-[13px]">
            <thead className="bg-surface-2 text-[12px] text-muted"><tr>
              {['#', t('lr.when'), t('lr.topic'), t('lr.modeLevel'), t('lr.job'), t('lr.timeCol'), t('lr.criteria'), t('lr.total'), t('lr.result')].map((h) => <th key={h} className="whitespace-nowrap px-3 py-2.5 font-semibold">{h}</th>)}
              <th className="px-3 py-2.5"><span className="sr-only">{t('lr.replay')}</span></th>
            </tr></thead>
            <tbody className="divide-y divide-line">
              {shown.map((x, i) => {
                const [key, cls] = result(x);
                return (
                  <tr key={x.id} className="align-top text-ink">
                    <td className="px-3 py-2.5 tabular-nums text-muted">{tries.length - i}</td>
                    <td className="whitespace-nowrap px-3 py-2.5">{date(x.at)}</td>
                    <td className="px-3 py-2.5">T{x.unit}</td>
                    <td className="whitespace-nowrap px-3 py-2.5">{t(x.mode === 'job' ? 'lr.real' : 'lr.practice')}{x.level ? ` · L${x.level}` : ''}</td>
                    <td className="px-3 py-2.5">{x.title}</td>
                    <td className="whitespace-nowrap px-3 py-2.5 tabular-nums">{clock(x.seconds)}{x.limit_seconds ? ` / ${clock(x.limit_seconds)}` : ''}{x.timed_out && <span className="ml-1 text-[11px] font-semibold text-[#B42318]">{t('lr.auto')}</span>}{x.away > 0 && <span className="block text-[11px] text-muted">{t('mb.away', { n: x.away })}</span>}</td>
                    <td className="px-3 py-2.5 text-[12px]">
                      {x.criteria.length === 0 ? <span className="text-muted">–</span> : <span className="flex flex-wrap gap-1">{x.criteria.map((c) => (
                        <span key={c.outcome} className={cx('rounded px-1.5 py-0.5 tabular-nums', c.right === c.total ? 'bg-[#E7F6F0] text-[#0B7A5C]' : c.right === 0 ? 'bg-[#FDE8E7] text-[#B42318]' : 'bg-[#FFF1DB] text-[#B45309]')}>{c.outcome} {c.right}/{c.total}</span>
                      ))}</span>}
                    </td>
                    <td className={cx('px-3 py-2.5 font-bold tabular-nums', tone(x.score))}>{x.score ?? '–'}{x.critical && <AlertTriangle className="ml-1 inline size-3.5 text-[#B42318]" aria-label={t('lr.r.critical')} />}</td>
                    <td className="px-3 py-2.5"><span className={cx('rounded-full px-2 py-0.5 text-[12px] font-bold', cls)}>{t(key)}</span></td>
                    <td className="px-3 py-2.5">{canReplay && <Link to={`/assess/runs/${x.id}`} aria-label={t('lr.replayOf', { title: x.title })} className="inline-flex size-7 items-center justify-center rounded-lg hover:bg-surface-2"><Play className="size-4 fill-current" /></Link>}</td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        )}
        {tries.length > 12 && <button type="button" onClick={() => setAll((a) => !a)} className="block w-full border-t border-line py-2.5 text-center text-[13px] text-muted hover:text-ink">{all ? t('lr.fewer') : t('lr.more', { n: tries.length - 12 })}</button>}
      </section>

      <div className="grid gap-5 xl:grid-cols-[3fr_2fr]">
        <section aria-label={t('lr.byTopic')} className="overflow-x-auto rounded-2xl border border-line bg-surface p-5">
          <h3 className="text-[13px] font-bold uppercase tracking-wide text-muted">{t('lr.byTopic')}</h3>
          <table className="mt-3 w-full text-left text-[13px]">
            <thead className="bg-surface-2 text-[12px] text-muted"><tr>{[t('lr.topic'), t('lr.tries'), t('lr.best'), t('lr.average'), t('lr.trend'), t('lr.levelReached')].map((h) => <th key={h} className="px-2.5 py-2 font-semibold">{h}</th>)}</tr></thead>
            <tbody className="divide-y divide-line">
              {r.topics.map((x) => (
                <tr key={x.unit} className="text-ink">
                  <td className="px-2.5 py-2">T{x.unit} {x.title}</td>
                  <td className="px-2.5 py-2 tabular-nums">{x.jobs}</td>
                  <td className={cx('px-2.5 py-2 font-bold tabular-nums', tone(x.best_job))}>{x.best_job ?? '–'}</td>
                  <td className="px-2.5 py-2 tabular-nums">{x.avg_job ?? '–'}</td>
                  <td className="px-2.5 py-2 tabular-nums text-muted">{x.first_job != null && x.best_job != null && x.best_job > x.first_job ? `↗ ${x.first_job}→${x.best_job}` : '–'}</td>
                  <td className="px-2.5 py-2">{x.level ? `L${x.level}` : '–'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>
        <section aria-label={t('lr.weak')} className="rounded-2xl border border-line bg-surface p-5">
          <h3 className="text-[13px] font-bold uppercase tracking-wide text-muted">{t('lr.weak')}</h3>
          {(r.weak ?? []).length === 0 ? <p className="mt-3 text-[13px] text-muted">{t('mb.noTries')}</p> : (
            <ul className="mt-3 grid gap-2.5">
              {(r.weak ?? []).map((w) => (
                <li key={w.outcome} className="grid grid-cols-[90px_1fr_44px] items-center gap-3 text-[13px] text-ink">
                  <span className="font-semibold">{w.outcome}</span>
                  <span className="h-2 overflow-hidden rounded-full bg-surface-2"><span className={cx('block h-full rounded-full', w.percent >= 70 ? 'bg-[#0B7A5C]' : 'bg-[#B45309]')} style={{ width: `${w.percent}%` }} /></span>
                  <span className="text-right font-bold tabular-nums">{w.percent}%</span>
                </li>
              ))}
            </ul>
          )}
          <p className="mt-3 text-[12px] text-muted">{t('lr.weakNote')}</p>
        </section>
      </div>
    </div>
  );
}

function Tile({ label, value, sub, valueClass }: { label: string; value: string; sub?: string; valueClass?: string }) {
  return (
    <div className="rounded-2xl border border-line bg-surface p-4">
      <span className="block text-[12px] font-bold uppercase tracking-wide text-muted">{label}</span>
      <span className={cx('mt-1 block text-[26px] font-bold leading-tight tracking-tight text-ink', valueClass)}>{value}</span>
      {sub && <span className="block text-[12px] text-muted">{sub}</span>}
    </div>
  );
}

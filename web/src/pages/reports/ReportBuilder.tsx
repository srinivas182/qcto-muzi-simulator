import { useState, type ReactNode } from 'react';
import { Link, useNavigate } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Download, Printer } from 'lucide-react';
import type { ClassConsolidated, ProviderReport } from '@simuwork/core';
import { Button, Card, cx, inputClass, Skeleton, useToast } from '../../components/ui';
import { api, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { can, useSession } from '../../lib/session';
import { intlLocale } from '@simuwork/core';

type What = 'sims' | 'assess' | 'progress' | 'outcomes';
type Range = 'month' | '30' | '90' | 'all' | 'custom';
interface Choice { what: What[]; cohort: string | null; learner: string | null; range: Range; from: string; to: string; show: { attempts: boolean; consolidated: boolean; criteria: boolean } }

const SAVED = 'sw.report.saved';
const day = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; // local date
const rangeDates = (c: Choice): { from: string | null; to: string | null } => {
  const now = new Date();
  if (c.range === 'all') return { from: null, to: null };
  if (c.range === 'custom') return { from: c.from || null, to: c.to || null };
  if (c.range === 'month') return { from: day(new Date(now.getFullYear(), now.getMonth(), 1)), to: day(now) };
  return { from: day(new Date(now.getTime() - Number(c.range) * 86_400_000)), to: day(now) };
};
const hm = (s: number) => `${Math.floor(s / 3600)}h ${String(Math.round((s % 3600) / 60)).padStart(2, '0')}m`;
const tone = (n: number | null | undefined) => (n === null || n === undefined ? 'text-muted' : n >= 70 ? 'text-[#0B7A5C]' : n >= 50 ? 'text-[#B45309]' : 'text-[#B42318]');

/**
 * U5-4b (approved preview T4): "Build a report" in three choices (what, who, when), then the report beside it. For a
 * class: one row per learner with every try consolidated (simulator tries, real jobs, best and average, level, the
 * mid-course and final, time, consolidated mark, status), the class row, and the real jobs the class finds hardest.
 * Until a report is chosen the academy overview shows under the prompt, so the page is never empty.
 * One learner opens their own report; "Progress & time" is the academy overview. The choice can be saved as my default.
 */
export function ReportBuilder({ overview }: { overview: ReactNode }) {
  const { t } = useI18n();
  const toast = useToast();
  const navigate = useNavigate();
  const classes = useQuery({ queryKey: ['provider-report'], queryFn: () => api<{ data: ProviderReport }>('/reports/provider'), select: (r) => r.data });
  const saved = (() => { try { return JSON.parse(localStorage.getItem(SAVED) ?? 'null') as Choice | null; } catch { return null; } })();
  const [c, setC] = useState<Choice>(saved ?? { what: ['sims', 'assess'], cohort: null, learner: null, range: 'month', from: '', to: '', show: { attempts: true, consolidated: true, criteria: true } });
  const [shown, setShown] = useState<Choice | null>(saved);
  const cohort = c.cohort ?? classes.data?.classes[0]?.id ?? null;
  const toggle = (w: What) => setC((x) => ({ ...x, what: x.what.includes(w) ? x.what.filter((y) => y !== w) : [...x.what, w] }));
  const choice = (on: boolean, label: string, onClick: () => void) => (
    <button type="button" aria-pressed={on} onClick={onClick} className={cx('w-full rounded-xl border-[1.5px] px-3.5 py-2.5 text-left text-[14px] font-semibold', on ? 'border-brand bg-brand-soft/60 text-brand' : 'border-line bg-surface text-ink hover:border-brand/50')}>{label}</button>
  );
  const show = () => {
    const pick = { ...c, cohort };
    if (pick.learner) { void navigate(`/reports/learners/${pick.learner}${pick.what.includes('assess') && !pick.what.includes('sims') ? '?tab=assessments' : ''}`); return; }
    setShown(pick);
  };
  const save = () => { try { localStorage.setItem(SAVED, JSON.stringify({ ...c, cohort })); toast(t('rb.saved')); } catch { toast(t('common.error'), 'error'); } };
  return (
    <div className="sw-in grid gap-6 xl:grid-cols-[320px_1fr]">
      <aside aria-label={t('rb.title')} className="h-fit rounded-2xl border border-line bg-surface p-5 xl:sticky xl:top-20">
        <h1 className="text-[20px] font-bold text-ink">{t('rb.title')}</h1>
        <p className="mt-3 text-[12px] font-bold uppercase tracking-wide text-muted">1 · {t('rb.what')}</p>
        <div className="mt-2 grid gap-2">
          {(['sims', 'assess', 'progress', 'outcomes'] as const).map((w) => <div key={w}>{choice(c.what.includes(w), t(`rb.w.${w}`), () => toggle(w))}</div>)}
        </div>
        <p className="mt-4 text-[12px] font-bold uppercase tracking-wide text-muted">2 · {t('rb.who')}</p>
        <label className="mt-2 block text-[13px] font-semibold text-ink">{t('rb.class')}
          <select value={cohort ?? ''} onChange={(e) => setC((x) => ({ ...x, cohort: e.target.value, learner: null }))} className={cx(inputClass, 'mt-1 h-10 text-[14px]')}>
            {(classes.data?.classes ?? []).map((k) => <option key={k.id} value={k.id}>{k.name} ({k.learners})</option>)}
          </select>
        </label>
        {cohort && <LearnerPick cohort={cohort} value={c.learner} onChange={(v) => setC((x) => ({ ...x, learner: v }))} />}
        <p className="mt-4 text-[12px] font-bold uppercase tracking-wide text-muted">3 · {t('rb.when')}</p>
        <select aria-label={t('rb.when')} value={c.range} onChange={(e) => setC((x) => ({ ...x, range: e.target.value as Range }))} className={cx(inputClass, 'mt-2 h-10 text-[14px]')}>
          {(['month', '30', '90', 'all', 'custom'] as const).map((r) => <option key={r} value={r}>{t(`rb.r.${r}`)}</option>)}
        </select>
        {c.range === 'custom' && (
          <div className="mt-2 grid grid-cols-2 gap-2">
            <label className="text-[12px] font-semibold text-muted">{t('rb.from')}<input type="date" value={c.from} onChange={(e) => setC((x) => ({ ...x, from: e.target.value }))} className={cx(inputClass, 'mt-1 h-9 text-[13px]')} /></label>
            <label className="text-[12px] font-semibold text-muted">{t('rb.to')}<input type="date" value={c.to} onChange={(e) => setC((x) => ({ ...x, to: e.target.value }))} className={cx(inputClass, 'mt-1 h-9 text-[13px]')} /></label>
          </div>
        )}
        <p className="mt-4 text-[12px] font-bold uppercase tracking-wide text-muted">{t('rb.show')}</p>
        <div className="mt-2 grid gap-1.5 text-[13px] text-ink">
          {(['attempts', 'consolidated', 'criteria'] as const).map((k) => (
            <label key={k} className="flex items-center gap-2"><input type="checkbox" checked={c.show[k]} onChange={(e) => setC((x) => ({ ...x, show: { ...x.show, [k]: e.target.checked } }))} />{t(`rb.s.${k}`)}</label>
          ))}
        </div>
        <div className="mt-5 flex flex-wrap gap-2">
          <Button onClick={show} disabled={c.what.length === 0 || !cohort}>{t('rb.showReport')}</Button>
          <Button variant="secondary" onClick={save}>{t('rb.save')}</Button>
        </div>
      </aside>
      <div className="min-w-0">
        {!shown ? <div className="space-y-6"><Card className="p-6 text-[14px] text-muted">{t('rb.pick')}</Card>{overview}</div>
          : shown.what.includes('sims') || shown.what.includes('assess') ? <ClassMarks c={shown} />
            : shown.what.includes('outcomes') && shown.cohort ? <Card className="p-6 text-[14px]"><Link to={`/admin/cohorts/${shown.cohort}/report`} className="font-semibold text-brand hover:underline">{t('rb.openOutcomes')}</Link></Card>
              : overview}
        {shown && (shown.what.includes('sims') || shown.what.includes('assess')) && shown.what.includes('progress') && <div className="mt-8">{overview}</div>}
      </div>
    </div>
  );
}

function LearnerPick({ cohort, value, onChange }: { cohort: string; value: string | null; onChange: (v: string | null) => void }) {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['class-consolidated', cohort, 'all'], queryFn: async () => (await api<{ data: ClassConsolidated }>(`/cohorts/${cohort}/consolidated`)).data });
  return (
    <label className="mt-2 block text-[13px] font-semibold text-ink">{t('rb.oneLearner')}
      <select value={value ?? ''} onChange={(e) => onChange(e.target.value || null)} className={cx(inputClass, 'mt-1 h-10 text-[14px]')}>
        <option value="">{t('rb.wholeClass')}</option>
        {(q.data?.rows ?? []).map((r) => <option key={r.enrolment_id} value={r.enrolment_id}>{r.name}</option>)}
      </select>
    </label>
  );
}

function ClassMarks({ c }: { c: Choice }) {
  const { t, locale } = useI18n();
  const toast = useToast();
  const { data: session } = useSession();
  const { from, to } = rangeDates(c);
  const qs = [from && `from=${from}`, to && `to=${to}`].filter(Boolean).join('&');
  const q = useQuery({ queryKey: ['class-consolidated', c.cohort, qs], enabled: !!c.cohort, queryFn: async () => (await api<{ data: ClassConsolidated }>(`/cohorts/${c.cohort}/consolidated${qs ? `?${qs}` : ''}`)).data });
  const d = q.data;
  const [all, setAll] = useState(false);
  if (!d) return <Skeleton className="h-96 rounded-2xl" />;
  const sims = c.what.includes('sims');
  const assess = c.what.includes('assess');
  const fmt = (s: string | null) => (s ? new Date(s).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'short' }) : '');
  const stage = (s: ClassConsolidated['rows'][number]['mid']) => (s.tries === 0 ? '–' : <span>{s.tries} · <b className={tone(s.best)}>{s.best ?? '–'}%</b></span>);
  const STATUS = { ready: 'bg-[#E7F6F0] text-[#0B7A5C]', on_track: 'bg-[#EEF0FF] text-[#4338CA]', retake: 'bg-[#FFF1DB] text-[#B45309]', at_risk: 'bg-[#FDE8E7] text-[#B42318]' } as const;
  const rows = all ? d.rows : d.rows.slice(0, 15);
  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 className="text-[26px] font-bold tracking-tight text-ink">{t('rb.classTitle', { name: d.class.name })}</h2>
          <p className="text-[14px] text-muted">{t('rb.classLead', { n: d.totals.learners })} · {from || to ? `${from ? fmt(from) : '…'} – ${to ? fmt(to) : '…'}` : t('rb.r.all')}</p>
        </div>
        <div className="flex gap-2">
          <Button size="sm" variant="secondary" icon={<Printer className="size-4" />} onClick={() => window.print()}>PDF</Button>
          {can(session, 'reports.export') && <Button size="sm" variant="secondary" icon={<Download className="size-4" />} onClick={() => downloadFile(`/cohorts/${c.cohort}/marks.csv`, `marks-${d.class.name}.csv`).catch(() => toast(t('common.error'), 'error'))}>Excel</Button>}
        </div>
      </div>
      <section aria-label={t('rb.marks')} className="overflow-x-auto rounded-2xl border border-line bg-surface">
        <table className="w-full min-w-[960px] text-left text-[13px]">
          <thead className="bg-surface-2 text-[12px] text-muted"><tr>
            <th className="px-3 py-2.5 font-semibold">{t('rb.learner')}</th>
            {sims && <><th className="px-3 py-2.5 font-semibold">{t('rb.simTries')}</th><th className="px-3 py-2.5 font-semibold">{t('rb.realJobs')}</th><th className="px-3 py-2.5 font-semibold">{t('rb.bestAvg')}</th><th className="px-3 py-2.5 font-semibold">{t('rb.level')}</th></>}
            {assess && <><th className="px-3 py-2.5 font-semibold">{t('rb.mid')}</th><th className="px-3 py-2.5 font-semibold">{t('rb.final')}</th></>}
            {sims && <th className="px-3 py-2.5 font-semibold">{t('rb.time')}</th>}
            {c.show.consolidated && <th className="px-3 py-2.5 font-semibold">{t('mb.consolidated')}</th>}
            <th className="px-3 py-2.5 font-semibold">{t('rb.status')}</th>
          </tr></thead>
          <tbody className="divide-y divide-line">
            {rows.map((r) => (
              <tr key={r.enrolment_id} className="whitespace-nowrap text-ink">
                <td className="px-3 py-2.5"><Link to={`/reports/learners/${r.enrolment_id}`} className="font-semibold hover:text-brand">{r.name}</Link></td>
                {sims && <><td className="px-3 py-2.5 tabular-nums">{r.sim_tries}</td><td className="px-3 py-2.5 tabular-nums">{r.jobs_passed} / {r.job_tries}</td><td className="px-3 py-2.5 tabular-nums">{r.best_job ?? '–'} · {r.avg_job ?? '–'}</td><td className="px-3 py-2.5">{r.level ? `L${r.level}` : '–'}</td></>}
                {assess && <><td className="px-3 py-2.5 tabular-nums">{stage(r.mid)}</td><td className="px-3 py-2.5 tabular-nums">{stage(r.final)}</td></>}
                {sims && <td className="px-3 py-2.5 tabular-nums">{hm(r.seconds)}</td>}
                {c.show.consolidated && <td className={cx('px-3 py-2.5 font-bold tabular-nums', tone(r.consolidated))}>{r.consolidated === null ? '–' : `${r.consolidated}%`}</td>}
                <td className="px-3 py-2.5"><span className={cx('rounded-full px-2.5 py-0.5 text-[12px] font-bold', STATUS[r.status])}>{r.status === 'retake' ? t('rb.st.retakeOn', { day: fmt(r.retake_on) }) : t(`rb.st.${r.status}`)}</span></td>
              </tr>
            ))}
          </tbody>
          <tfoot className="border-t-2 border-line bg-surface-2/60 font-bold text-ink"><tr className="whitespace-nowrap">
            <td className="px-3 py-2.5">{t('rb.classRow')}</td>
            {sims && <><td className="px-3 py-2.5 tabular-nums">{d.totals.sim_tries}</td><td className="px-3 py-2.5 tabular-nums">{d.totals.jobs_passed} / {d.totals.job_tries}</td><td className="px-3 py-2.5 tabular-nums">– · {d.totals.avg_job ?? '–'}</td><td className="px-3 py-2.5" /></>}
            {assess && <><td className="px-3 py-2.5 tabular-nums">{t('rb.avg', { n: d.totals.mid_avg ?? '–' })}</td><td className="px-3 py-2.5 tabular-nums">{t('rb.passedOf', { n: d.totals.final_passed, of: d.totals.final_tried })}</td></>}
            {sims && <td className="px-3 py-2.5 tabular-nums">{hm(d.totals.seconds)}</td>}
            {c.show.consolidated && <td className="px-3 py-2.5 tabular-nums">{d.totals.consolidated === null ? '–' : `${d.totals.consolidated}%`}</td>}
            <td />
          </tr></tfoot>
        </table>
        {d.rows.length > 15 && <button type="button" onClick={() => setAll((v) => !v)} className="block w-full border-t border-line py-2.5 text-[13px] text-muted hover:text-ink">{all ? t('lr.fewer') : t('rb.more', { n: d.rows.length - 15 })}</button>}
      </section>
      {sims && c.show.criteria && d.hardest.length > 0 && (
        <section aria-label={t('rb.hardest')} className="overflow-x-auto rounded-2xl border border-line bg-surface p-5">
          <h3 className="text-[13px] font-bold uppercase tracking-wide text-muted">{t('rb.hardest')}</h3>
          <table className="mt-3 w-full text-left text-[13px]">
            <thead className="bg-surface-2 text-[12px] text-muted"><tr>{[t('lr.job'), t('rb.topicLevel'), t('lr.tries'), t('lr.average'), t('rb.lostOn')].map((h) => <th key={h} className="px-3 py-2 font-semibold">{h}</th>)}</tr></thead>
            <tbody className="divide-y divide-line">
              {d.hardest.map((j) => (
                <tr key={j.activity_id} className="text-ink">
                  <td className="px-3 py-2.5">{j.title}</td><td className="px-3 py-2.5">T{j.unit}{j.level ? ` · L${j.level}` : ''}</td><td className="px-3 py-2.5 tabular-nums">{j.tries}</td>
                  <td className={cx('px-3 py-2.5 font-bold tabular-nums', tone(j.avg))}>{j.avg}</td>
                  <td className="px-3 py-2.5">{j.lost_on.join(' · ') || '–'}{j.critical > 0 && <span className="ml-1 font-semibold text-[#B42318]">{t('rb.critical', { n: j.critical })}</span>}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>
      )}
    </div>
  );
}

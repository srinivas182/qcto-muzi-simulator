import { useState } from 'react';
import { Link } from 'react-router';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { MessageSquare, Play } from 'lucide-react';
import type { StaffTodayData } from '@simuwork/core';
import { useSignedIn } from '../../app/access';
import { Button, cx, Drawer, useToast } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';

type Data = Required<Pick<StaffTodayData, 'board'>> & StaffTodayData;
type Case = Data['board']['cases'][number];

const TAG = {
  safety: 'bg-[#FDE8E7] text-[#B42318]', stuck: 'bg-[#FDE8E7] text-[#B42318]', quiet: 'bg-[#FFF1DB] text-[#B45309]', retake: 'bg-[#FFF1DB] text-[#B45309]',
  registers: 'bg-[#E8F0FF] text-[#1D4ED8]', judge: 'bg-[#EFE8FF] text-[#6D28D9]', assessments: 'bg-[#FFF1DB] text-[#B45309]', workplace: 'bg-[#E8F0FF] text-[#1D4ED8]',
  seats_ending: 'bg-[#FFF1DB] text-[#B45309]', seats_free: 'bg-surface-2 text-muted',
} as const;

/**
 * U5-2 (approved preview T1): the provider home. Five headline numbers; "Needs you today" per learner with a
 * one-click fix (replay a safety fail, message a stuck learner, remind the quiet ones, open a retake plan); who is
 * online and how it is going; and my classes as one table.
 */
export function ProviderBoard({ d }: { d: Data }) {
  const { t } = useI18n();
  const { kpis, classes } = d.board;
  return (
    <div className="mb-10 grid gap-5">
      <section aria-label={t('r1.numbers')} className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
        <Kpi label={t('pv.active')} value={String(kpis.active_week)} of={kpis.learners} />
        <Kpi label={t('pv.jobs')} value={String(kpis.jobs_passed)} sub={kpis.jobs_week > 0 ? t('pv.thisWeek', { n: kpis.jobs_week }) : undefined} good />
        <Kpi label={t('pv.mid')} value={kpis.mid_avg === null ? '–' : `${kpis.mid_avg}%`} sub={t('pv.pass', { n: kpis.mid_pass })} />
        <Kpi label={t('pv.ready')} value={String(kpis.ready_final)} />
        {d.seats && <Kpi label={t('pv.seats')} value={String(d.seats.used)} of={d.seats.total} bar={d.seats.total ? d.seats.used / d.seats.total : 0} to="/admin/licences" />}
      </section>
      <div className="grid gap-5 xl:grid-cols-2">
        <Needs d={d} />
        <Live live={d.live ?? null} />
      </div>
      {classes.length > 0 && <Classes rows={classes} />}
    </div>
  );
}

function Kpi({ label, value, of, sub, good, bar, to }: { label: string; value: string; of?: number; sub?: string; good?: boolean; bar?: number; to?: string }) {
  const body = (
    <>
      <span className="block text-[12px] font-bold uppercase tracking-wide text-muted">{label}</span>
      <span className="mt-1 block text-[28px] font-bold leading-tight tracking-tight text-ink">{value}{of !== undefined && <span className="text-[14px] font-semibold text-muted"> / {of}</span>}</span>
      {sub && <span className={cx('block text-[12px] font-semibold', good ? 'text-[#0B7A5C]' : 'text-muted')}>{sub}</span>}
      {bar !== undefined && <span className="mt-2 block h-2 overflow-hidden rounded-full bg-surface-2"><span className="block h-full rounded-full bg-brand" style={{ width: `${Math.min(100, bar * 100)}%` }} /></span>}
    </>
  );
  return to ? <Link to={to} className="rounded-2xl border border-line bg-surface p-4 hover:border-brand">{body}</Link> : <div className="rounded-2xl border border-line bg-surface p-4">{body}</div>;
}

function Needs({ d }: { d: Data }) {
  const { t, locale } = useI18n();
  const session = useSignedIn();
  const toast = useToast();
  const qc = useQueryClient();
  const [helping, setHelping] = useState<Case | null>(null);
  const canAssess = session.navigation.some((n) => n.id === 'assess');
  const nudge = useMutation({
    mutationFn: async () => (await api<{ data: { sent: number; skipped: number } }>('/staff/today/nudge-quiet', { method: 'POST' })).data,
    onSuccess: (r) => { toast(t('r1.n.sent', { n: r.sent, skipped: r.skipped })); void qc.invalidateQueries({ queryKey: ['staff-today'] }); },
    onError: () => toast(t('common.error'), 'error'),
  });
  const day = (iso: string) => new Date(iso).toLocaleDateString(intlLocale(locale), { weekday: 'short', day: 'numeric', month: 'short' });
  const groups = (d.needs ?? []).filter((n) => n.id !== 'assessments'); // retakes are listed per learner below
  const count = d.board.cases.length + groups.length;
  const btn = 'inline-flex h-8 shrink-0 items-center gap-1.5 rounded-lg border border-line px-3 text-[13px] font-semibold text-ink hover:border-brand';
  return (
    <section aria-label={t('r1.n.title')} className="rounded-2xl border border-line bg-surface p-5">
      <div className="flex items-baseline justify-between gap-2">
        <h2 className="text-[13px] font-bold uppercase tracking-wide text-[#B42318]">{t('r1.n.title')} · {count}</h2>
        <span className="text-[12px] text-muted">{t('pv.sorted')}</span>
      </div>
      {count === 0 ? <p className="mt-3 text-[14px] text-muted">{t('r1.n.none')}</p> : (
        <ul className="mt-2 divide-y divide-line">
          {d.board.cases.map((c, i) => (
            <li key={`${c.kind}-${c.enrolment_id}-${i}`} className="flex items-start gap-3 py-2.5">
              <span className={cx('mt-0.5 w-20 shrink-0 rounded-md px-2 py-0.5 text-center text-[12px] font-bold', TAG[c.kind])}>{t(`pv.k.${c.kind}`)}</span>
              <span className="min-w-0 flex-1 text-[14px] text-ink"><b>{c.learner}</b>{' '}
                {c.kind === 'safety' ? t('pv.safety', { title: c.activity ?? '' }) : c.kind === 'stuck' ? t('pv.stuck', { n: c.tries ?? 0, title: c.activity ?? '', score: c.score ?? 0 })
                  : t(c.stage === 'final' ? 'pv.retakeFinal' : 'pv.retakeMid', { score: c.score ?? 0, day: c.at ? day(c.at) : '' })}</span>
              {c.kind === 'safety' && <Link className={btn} to={canAssess && c.attempt_id ? `/assess/runs/${c.attempt_id}` : `/reports/learners/${c.enrolment_id}`}><Play className="size-3.5" />{t('pv.replay')}</Link>}
              {c.kind === 'stuck' && <button type="button" className={btn} onClick={() => setHelping(c)}><MessageSquare className="size-3.5" />{t('pv.help')}</button>}
              {c.kind === 'retake' && <Link className={btn} to={`/reports/learners/${c.enrolment_id}`}>{t('pv.view')}</Link>}
            </li>
          ))}
          {groups.map((n) => (
            <li key={n.id} className="flex items-start gap-3 py-2.5">
              <span className={cx('mt-0.5 w-20 shrink-0 rounded-md px-2 py-0.5 text-center text-[12px] font-bold', TAG[n.id])}>{t(`pv.g.${n.id}`)}</span>
              <span className="min-w-0 flex-1 text-[14px] text-ink">{t(`r1.n.${n.id}`, { n: n.count })}</span>
              {n.action === 'nudge' ? <Button size="sm" variant="secondary" loading={nudge.isPending} onClick={() => nudge.mutate()}>{t('pv.nudge')}</Button> : <Link className={btn} to={n.to}>{t('r1.n.open')}</Link>}
            </li>
          ))}
        </ul>
      )}
      <HelpDrawer c={helping} onClose={() => setHelping(null)} />
    </section>
  );
}

/** "Assign help": a short message to the stuck learner (it shows under their bell and in Coming up). */
function HelpDrawer({ c, onClose }: { c: Case | null; onClose: () => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const [text, setText] = useState('');
  const send = useMutation({
    mutationFn: () => api(`/enrolments/${c!.enrolment_id}/messages`, { method: 'POST', body: { body: text } }),
    onSuccess: () => { toast(t('pv.sent', { name: c?.learner ?? '' })); setText(''); onClose(); },
    onError: () => toast(t('common.error'), 'error'),
  });
  const suggested = c ? t('pv.helpText', { title: c.activity ?? '' }) : '';
  return (
    <Drawer open={c !== null} onClose={onClose} title={t('pv.helpTitle', { name: c?.learner ?? '' })} subtitle={t('pv.helpLead')}
      footer={<div className="flex justify-end gap-2"><Button variant="secondary" onClick={onClose}>{t('common.cancel')}</Button><Button loading={send.isPending} disabled={(text || suggested).trim().length < 2} onClick={() => { if (!text) setText(suggested); send.mutate(); }}>{t('pv.send')}</Button></div>}>
      <label className="block text-[14px] font-semibold text-ink">{t('pv.message')}
        <textarea value={text || suggested} onChange={(e) => setText(e.target.value)} maxLength={500} rows={5} className="mt-2 w-full rounded-xl border-[1.5px] border-line bg-surface p-3 text-[14px] font-normal text-ink focus:border-brand focus:outline-none" />
      </label>
    </Drawer>
  );
}

function Live({ live }: { live: StaffTodayData['live'] | null }) {
  const { t } = useI18n();
  if (!live) return null;
  const status = (p: NonNullable<StaffTodayData['live']>['people'][number]) => p.mode === 'mid' || p.mode === 'final' ? ['pv.s.exam', 'bg-surface-2 text-muted'] as const
    : p.mode === 'job' ? (p.left !== null && p.left !== undefined && p.left <= 2 ? ['pv.s.late', 'bg-[#FFF1DB] text-[#B45309]'] as const : ['pv.s.track', 'bg-[#E7F6F0] text-[#0B7A5C]'] as const)
      : p.mode === 'lesson' ? ['pv.s.reading', 'bg-surface-2 text-muted'] as const : ['pv.s.practising', 'bg-[#E8F0FF] text-[#1D4ED8]'] as const;
  const doing = (p: NonNullable<StaffTodayData['live']>['people'][number]) => p.mode === 'mid' || p.mode === 'final'
    ? t('pv.doing.exam', { stage: t(p.mode === 'mid' ? 'ca.mid' : 'ca.final'), part: p.activity }) : t(`pv.doing.${p.mode === 'job' ? 'job' : p.mode === 'lesson' ? 'lesson' : 'practice'}`, { title: p.activity });
  return (
    <section aria-label={t('r1.n.live')} className="rounded-2xl border border-line bg-surface p-5">
      <div className="flex items-center justify-between gap-2">
        <h2 className="text-[13px] font-bold uppercase tracking-wide text-muted">{t('pv.liveNow', { n: live.count })}</h2>
        {live.count > 0 && <span className="inline-flex items-center gap-1.5 rounded-full bg-[#E7F6F0] px-2.5 py-0.5 text-[12px] font-bold text-[#0B7A5C]"><span className="size-2 animate-pulse rounded-full bg-[#16A34A]" />{t('pv.live')}</span>}
      </div>
      {live.count === 0 ? <p className="mt-3 text-[14px] text-muted">{t('r1.n.nobody')}</p> : (
        <table className="mt-3 w-full text-left text-[13px]">
          <thead className="bg-surface-2 text-[12px] text-muted"><tr><th className="px-2.5 py-2 font-semibold">{t('pv.learner')}</th><th className="px-2.5 py-2 font-semibold">{t('pv.doing')}</th><th className="px-2.5 py-2 font-semibold">{t('pv.time')}</th><th className="px-2.5 py-2 font-semibold">{t('pv.status')}</th></tr></thead>
          <tbody className="divide-y divide-line">
            {live.people.map((p, i) => {
              const [key, tone] = status(p);
              return (
                <tr key={i}>
                  <td className="px-2.5 py-2 font-semibold text-ink">{p.enrolment_id ? <Link to={`/reports/learners/${p.enrolment_id}`} className="hover:text-brand">{p.name}</Link> : p.name}</td>
                  <td className="px-2.5 py-2 text-ink">{doing(p)}</td>
                  <td className="px-2.5 py-2 tabular-nums text-muted">{p.left !== null && p.left !== undefined ? t('pv.left', { n: p.left }) : t('lp.minutes', { n: p.minutes })}</td>
                  <td className="px-2.5 py-2"><span className={cx('rounded-full px-2 py-0.5 text-[12px] font-bold', tone)}>{t(key)}</span></td>
                </tr>
              );
            })}
          </tbody>
        </table>
      )}
    </section>
  );
}

function Classes({ rows }: { rows: Data['board']['classes'] }) {
  const { t } = useI18n();
  const tone = (v: number | null, pass = 70) => v === null ? 'text-muted' : v >= pass ? 'text-[#0B7A5C]' : 'text-[#B45309]';
  return (
    <section aria-label={t('mc.title')} className="overflow-x-auto rounded-2xl border border-line bg-surface p-5">
      <h2 className="text-[13px] font-bold uppercase tracking-wide text-muted">{t('mc.title')}</h2>
      <table className="mt-3 w-full min-w-[720px] text-left text-[14px]">
        <thead className="bg-surface-2 text-[12px] text-muted"><tr>
          {['pv.class', 'pv.programme', 'pv.learners', 'pv.progress', 'pv.jobs', 'pv.midAvg', 'pv.final'].map((k) => <th key={k} className="px-2.5 py-2 font-semibold">{t(k as 'pv.class')}</th>)}<th className="px-2.5 py-2"><span className="sr-only">{t('pv.open')}</span></th>
        </tr></thead>
        <tbody className="divide-y divide-line">
          {rows.map((c) => (
            <tr key={c.id}>
              <td className="px-2.5 py-2.5 font-semibold text-ink">{c.name}</td>
              <td className="px-2.5 py-2.5 text-ink">{c.programme}</td>
              <td className="px-2.5 py-2.5 tabular-nums">{c.learners}</td>
              <td className="px-2.5 py-2.5"><span className="flex items-center gap-2"><span className="block h-2 w-32 overflow-hidden rounded-full bg-surface-2"><span className="block h-full rounded-full bg-brand" style={{ width: `${c.progress}%` }} /></span><span className="text-[12px] tabular-nums text-muted">{c.progress}%</span></span></td>
              <td className="px-2.5 py-2.5 tabular-nums">{c.jobs_passed}</td>
              <td className={cx('px-2.5 py-2.5 font-bold tabular-nums', tone(c.mid_avg))}>{c.mid_avg === null ? '–' : `${c.mid_avg}%`}</td>
              <td className="px-2.5 py-2.5 tabular-nums">{c.final_passed}</td>
              <td className="px-2.5 py-2.5 text-right"><Link to={`/admin/cohorts/${c.id}`} className="inline-flex h-8 items-center rounded-lg border border-line px-3 text-[13px] font-semibold text-ink hover:border-brand">{t('pv.open')}</Link></td>
            </tr>
          ))}
        </tbody>
      </table>
    </section>
  );
}

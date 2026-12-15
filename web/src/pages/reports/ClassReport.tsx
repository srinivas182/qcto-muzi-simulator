import { Link, useParams } from 'react-router';
import { useMutation, useQuery } from '@tanstack/react-query';
import { ArrowLeft, BellRing, ClipboardList, Phone, Radio, Target, TrendingUp } from 'lucide-react';
import type { ClassReport as Report, SkillStatus, Risk } from '@simuwork/core';
import { Badge, Button, Card, cx, Skeleton, useToast } from '../../components/ui';
import { api } from '../../lib/api';
import { MarksBook } from '../../components/reports/MarksBook';
import { useI18n } from '../../lib/i18n';
import { can, useSession } from '../../lib/session';

const CELL: Record<SkillStatus | 'none', string> = { strong: 'bg-[#16A34A]', growing: 'bg-[#F59E0B]', weak: 'bg-[#DC2626]', untried: 'bg-[#D1D5DB]', none: 'bg-surface-2' };

/**
 * One class on one page (Sprint 9.2): the pipeline to the Statement of Results, the outcome heatmap, the steps the
 * class finds hardest (practise them together in class mode), and who needs attention, each with one action.
 */
export default function ClassReport() {
  const { id = '' } = useParams();
  const { t } = useI18n();
  const toast = useToast();
  const { data: session } = useSession();
  const q = useQuery({ queryKey: ['class-report', id], queryFn: () => api<{ data: Report }>(`/cohorts/${id}/report`) });
  const nudge = useMutation({ mutationFn: (eid: string) => api(`/enrolments/${eid}/nudge`, { method: 'POST' }), onSuccess: () => toast(t('pg.nudged')), onError: () => toast(t('common.error'), 'error') });
  const r = q.data?.data;
  if (!r) return <Skeleton className="h-96 rounded-2xl" />;
  const top = r.pipeline[0]?.count || 1;

  const action = (eid: string, k: Risk) => {
    if (k.action === 'nudge' && can(session, 'classes.manage')) return <Button size="sm" variant="secondary" icon={<BellRing className="size-3.5" />} onClick={() => nudge.mutate(eid)}>{t('pg.nudge')}</Button>;
    if (k.action === 'practise' && k.activity_id && can(session, 'live_classroom.run')) return <Link to={`/admin/cohorts/${id}/class`} className="inline-flex h-8 items-center gap-1 rounded-lg border border-line px-2.5 text-[13px] font-semibold text-ink hover:bg-surface-2"><Radio className="size-3.5" />{t('cr.inClass')}</Link>;
    if (k.action === 'plan') return <Link to="/assess" className="inline-flex h-8 items-center gap-1 rounded-lg border border-line px-2.5 text-[13px] font-semibold text-ink hover:bg-surface-2"><ClipboardList className="size-3.5" />{t('cr.plan')}</Link>;
    if (k.action === 'call') return <span className="inline-flex items-center gap-1 text-[13px] text-muted"><Phone className="size-3.5" />{t('cr.call')}</span>;
    return null;
  };

  return (
    <div className="sw-in space-y-5">
      <Link to={`/admin/cohorts/${id}/progress`} className="inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('pg.title')}</Link>
      <div className="flex flex-wrap items-end gap-3">
        <div className="flex-1"><h1 className="text-[26px] font-bold tracking-tight text-ink">{t('cr.title', { name: r.cohort.name })}</h1><p className="text-[14px] text-muted">{t('cr.lead')}</p></div>
        {r.attendance.average !== null && <Badge tone={r.attendance.average < 80 ? 'danger' : 'success'}>{t('pg.attendance', { n: r.attendance.average })}</Badge>}
      </div>

      <Card className="p-5">
        <h2 className="text-[16px] font-bold text-ink">{t('cr.pipeline')}</h2>
        <ol className="mt-3 grid gap-2 sm:grid-cols-6" aria-label={t('cr.pipeline')}>
          {r.pipeline.map((p) => (
            <li key={p.stage} className="rounded-xl bg-surface-2 p-3">
              <p className="text-[22px] font-bold tabular-nums text-ink">{p.count}</p>
              <p className="text-[12px] text-muted">{t(`cr.stage.${p.stage}`)}</p>
              <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-line"><div className="sw-grow h-full rounded-full bg-brand" style={{ width: `${(100 * p.count) / top}%` }} /></div>
            </li>
          ))}
        </ol>
      </Card>

      {r.hardest.length > 0 && (
        <Card className="p-5">
          <h2 className="flex items-center gap-2 text-[16px] font-bold text-ink"><Target className="size-5 text-[#DC2626]" />{t('cr.hardest')}</h2>
          <p className="text-[13px] text-muted">{t('cr.hardestLead')}</p>
          <ul className="mt-3 grid gap-3 md:grid-cols-2">
            {r.hardest.map((h) => (
              <li key={`${h.activity_id}-${h.step}`} className="rounded-xl border border-line p-4">
                <p className="text-[12px] font-semibold text-muted">{h.code} · {h.title}</p>
                <p className="mt-1 font-semibold text-ink">{h.prompt}</p>
                <p className="mt-1 text-[13px] text-[#B42328]">{t('cr.wrongRate', { rate: h.rate, wrong: h.wrong, reached: h.reached })}</p>
                {h.common_wrong && <p className="text-[13px] text-muted">{t('cr.commonWrong', { answer: h.common_wrong })}</p>}
                {can(session, 'live_classroom.run') && <Link to={`/admin/cohorts/${id}/class`} className="mt-2 inline-flex items-center gap-1 text-[13px] font-semibold text-brand hover:underline"><Radio className="size-3.5" />{t('cr.inClass')}</Link>}
              </li>
            ))}
          </ul>
        </Card>
      )}

      {r.most_improved && (
        <Card className="flex items-center gap-3 border-[#0E7C66]/30 bg-[#E6F4F0] p-4 dark:bg-[#0E7C66]/15">
          <TrendingUp aria-hidden className="size-6 shrink-0 text-[#0E7C66]" />
          <p className="text-[14px] text-ink"><b>{t('cr.improved')}</b> {t('cr.improvedBody', { name: r.most_improved.name ?? '', from: r.most_improved.from, to: r.most_improved.to })}</p>
        </Card>
      )}

      <Card className="p-5">
        <h2 className="text-[16px] font-bold text-ink">{t('cr.atRisk', { n: r.at_risk.length })}</h2>
        {r.at_risk.length === 0 ? <p className="mt-2 text-[14px] text-muted">{t('cr.noneAtRisk')}</p> : (
          <ul className="mt-2 divide-y divide-line">
            {r.at_risk.map((l) => (
              <li key={l.enrolment_id} className="flex flex-wrap items-center gap-x-3 gap-y-2 py-3">
                <Link to={`/reports/learners/${l.enrolment_id}`} className="min-w-40 flex-1 font-semibold text-ink hover:text-brand">{l.name}</Link>
                {l.risks.map((k) => (
                  <span key={k.reason} className="flex items-center gap-2">
                    <Badge tone={k.reason === 'quiet' ? 'warning' : 'danger'}>{t(`cr.risk.${k.reason}`, { n: k.detail ?? 0, title: k.title ?? '' })}</Badge>
                    {action(l.enrolment_id, k)}
                  </span>
                ))}
              </li>
            ))}
          </ul>
        )}
      </Card>

      <Card className="overflow-x-auto p-5">
        <h2 className="text-[16px] font-bold text-ink">{t('cr.heatmap')}</h2>
        <p className="text-[13px] text-muted">{t('cr.heatmapLead')}</p>
        <table className="mt-3 border-separate border-spacing-1 text-[12px]">
          <thead>
            <tr>
              <th className="sticky left-0 bg-surface" />
              {r.outcomes.map((o) => <th key={o.code} title={o.text} className="whitespace-nowrap px-1 font-mono font-medium text-muted [writing-mode:vertical-rl]">{o.code}</th>)}
            </tr>
          </thead>
          <tbody>
            {r.learners.map((l) => (
              <tr key={l.enrolment_id}>
                <th scope="row" className="sticky left-0 whitespace-nowrap bg-surface pr-3 text-left text-[13px] font-semibold"><Link to={`/reports/learners/${l.enrolment_id}`} className="text-ink hover:text-brand">{l.name}</Link></th>
                {l.cells.map((c, i) => <td key={r.outcomes[i]!.code}><span className={cx('block size-5 rounded', CELL[c])} title={`${r.outcomes[i]!.code}: ${c === 'none' ? t('cr.noSim') : t(`rw.st.${c}`)}`} /></td>)}
              </tr>
            ))}
            <tr>
              <th scope="row" className="sticky left-0 bg-surface pr-3 text-left text-[12px] font-semibold text-muted">{t('cr.classStrong')}</th>
              {r.outcomes.map((o) => <td key={o.code} className="text-center tabular-nums text-muted">{o.tried ? `${Math.round((100 * o.strong) / o.tried)}%` : '–'}</td>)}
            </tr>
          </tbody>
        </table>
        <p className="mt-3 flex flex-wrap gap-3 text-[12px] text-muted">
          {(['strong', 'growing', 'weak', 'untried'] as const).map((k) => <span key={k} className="inline-flex items-center gap-1.5"><span className={cx('size-3 rounded', CELL[k])} />{t(`rw.st.${k}`)}</span>)}
          <span className="inline-flex items-center gap-1.5"><span className={cx('size-3 rounded', CELL.none)} />{t('cr.noSim')}</span>
        </p>
      </Card>
      <MarksBook cohortId={id} name={r.cohort.name} />
    </div>
  );
}

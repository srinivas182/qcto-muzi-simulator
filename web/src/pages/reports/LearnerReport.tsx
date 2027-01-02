import { Link, useParams, useSearchParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { ChevronRight, Download, FileDown } from 'lucide-react';
import type { AttemptsReport, LearnerReport as Report } from '@simuwork/core';
import { AssessmentAttempts } from '../../components/reports/AssessmentAttempts';
import { LearnerReportView } from '../../components/reports/LearnerReportView';
import { SimAttempts } from '../../components/reports/SimAttempts';
import { Card, cx, inputClass, Skeleton, useToast } from '../../components/ui';
import { API_BASE, api, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { can, useSession } from '../../lib/session';

type Tab = 'simulators' | 'assessments' | 'progress';

/**
 * Staff, moderators and QCTO verifiers: one learner's report (Sprint 9.2). U5-4a (approved previews T2 and T3): three
 * tabs: every simulator attempt, every mid-course and final attempt with its paper, and the progress overview; filters
 * by mode and topic, and PDF and Excel downloads.
 */
export default function LearnerReport() {
  const { eid = '' } = useParams();
  const { t } = useI18n();
  const toast = useToast();
  const { data: session } = useSession();
  const [params, setParams] = useSearchParams();
  const tab = (['simulators', 'assessments', 'progress'] as const).find((x) => x === params.get('tab')) ?? 'simulators';
  const mode = (['job', 'practice'] as const).find((x) => x === params.get('mode')) ?? 'all';
  const topic = params.get('topic') ? Number(params.get('topic')) : 'all';
  const set = (k: string, v: string | null) => setParams((p) => { const n = new URLSearchParams(p); if (v === null) n.delete(k); else n.set(k, v); return n; }, { replace: true });
  const q = useQuery({ queryKey: ['learner-report', eid], queryFn: () => api<{ data: Report }>(`/enrolments/${eid}/report`) });
  const a = useQuery({ queryKey: ['report-attempts', eid], queryFn: async () => (await api<{ data: AttemptsReport }>(`/enrolments/${eid}/attempts`)).data });
  const l = q.data?.data.learner;
  const btn = 'inline-flex h-9 items-center gap-1.5 rounded-xl border border-line bg-surface px-3 text-[13px] font-semibold text-ink hover:border-brand';
  return (
    <div className="sw-in space-y-5">
      <nav aria-label={t('lr.crumbs')} className="flex items-center gap-1 text-[13px] font-semibold text-muted">
        <Link to="/admin/reports" className="hover:text-ink">{t('nav.admin.reports')}</Link><ChevronRight className="size-3.5" /><span>{t('lr.learnerReport')}</span><ChevronRight className="size-3.5" /><span className="text-ink">{t(`lr.tab.${tab}`)}</span>
      </nav>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-[28px] font-bold tracking-tight text-ink">{l ? `${l.name} · ${t(`lr.h.${tab}`)}` : <Skeleton className="h-8 w-80" />}</h1>
          {l && <p className="text-[14px] text-muted">{l.programme} · {l.cohort}</p>}
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {tab === 'simulators' && (
            <>
              <label className="sr-only" htmlFor="lr-mode">{t('lr.mode')}</label>
              <select id="lr-mode" value={mode} onChange={(e) => set('mode', e.target.value === 'all' ? null : e.target.value)} style={{ width: 150 }} className={cx(inputClass, 'h-9 text-[13px] font-semibold')}>
                <option value="all">{t('lr.modeAll')}</option><option value="job">{t('lr.real')}</option><option value="practice">{t('lr.practice')}</option>
              </select>
              <label className="sr-only" htmlFor="lr-topic">{t('lr.topic')}</label>
              <select id="lr-topic" value={topic} onChange={(e) => set('topic', e.target.value === 'all' ? null : e.target.value)} style={{ width: 200 }} className={cx(inputClass, 'h-9 text-[13px] font-semibold')}>
                <option value="all">{t('lr.topicAll')}</option>
                {(a.data?.topics ?? []).map((x) => <option key={x.unit} value={x.unit}>T{x.unit} {x.title}</option>)}
              </select>
            </>
          )}
          <a href={`${API_BASE}/enrolments/${eid}/report.pdf`} className={btn}><FileDown className="size-4" />PDF</a>
          {can(session, 'reports.export') && <button type="button" className={btn} onClick={() => downloadFile(`/enrolments/${eid}/attempts.csv`, `attempts-${l?.name ?? eid}.csv`).catch(() => toast(t('common.error'), 'error'))}><Download className="size-4" />Excel</button>}
        </div>
      </div>
      {/* Varad, 2 Jan 2027: this report is for one programme; the learner's other programmes, with what was done there. */}
      {(q.data?.data.other_programmes ?? []).length > 0 && (
        <Card className="border-[#F5D58A] bg-[#FFF8E6] p-4 text-[13px]">
          <p className="font-semibold text-ink">{t('lr.oneProgramme', { name: l?.name ?? '', programme: l?.programme ?? '' })}</p>
          <ul className="mt-1.5 space-y-1">
            {q.data!.data.other_programmes!.map((o) => (
              <li key={o.enrolment_id}>
                <Link to={`/reports/learners/${o.enrolment_id}?tab=${tab}`} className="font-semibold text-brand hover:underline">{o.programme} · {o.cohort}</Link>
                <span className="text-muted"> · {t('lr.otherDone', { tries: o.tries, assessments: o.assessments })}</span>
              </li>
            ))}
          </ul>
        </Card>
      )}
      <div role="tablist" aria-label={t('lr.learnerReport')} className="inline-flex rounded-xl bg-surface-2 p-1">
        {(['simulators', 'assessments', 'progress'] as Tab[]).map((x) => (
          <button key={x} type="button" role="tab" aria-selected={tab === x} onClick={() => set('tab', x === 'simulators' ? null : x)}
            className={cx('h-9 rounded-lg px-4 text-[14px] font-semibold', tab === x ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink')}>{t(`lr.tab.${x}`)}</button>
        ))}
      </div>
      {tab === 'simulators' && <SimAttempts r={a.data} mode={mode} topic={topic} />}
      {tab === 'assessments' && <AssessmentAttempts eid={eid} r={a.data} consolidated={a.data?.consolidated.mark ?? null} />}
      {tab === 'progress' && (q.data ? <div className="max-w-4xl"><LearnerReportView r={q.data.data} eid={eid} mode="staff" /></div> : <Skeleton className="h-96 rounded-2xl" />)}
    </div>
  );
}

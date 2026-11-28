import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Archive, Check, Clock, FileText, Minus } from 'lucide-react';
import type { AssessmentComponent, CohortItem, CohortReadiness, Readiness } from '@simuwork/core';
import { Badge, Button, Card, cx, EmptyState, inputClass, PageHeader, Skeleton, useToast } from '../../components/ui';
import { API_BASE, api } from '../../lib/api';
import { downloadWhenReady } from '../../lib/download';
import { useI18n } from '../../lib/i18n';

const COMPONENTS: AssessmentComponent[] = ['knowledge', 'practical', 'workplace'];

/** EISA readiness (Sprint 5.5): each learner's three components, what blocks, and the Statement of Results. */
export default function Eisa() {
  const { t } = useI18n();
  const cohorts = useQuery({ queryKey: ['cohorts', false], queryFn: () => api<{ data: CohortItem[] }>('/cohorts') });
  const [cohort, setCohort] = useState('');
  const id = cohort || cohorts.data?.data[0]?.id || '';
  const q = useQuery({ queryKey: ['readiness', id], enabled: id !== '', queryFn: () => api<{ data: CohortReadiness }>(`/cohorts/${id}/readiness`) });
  const r = q.data?.data;
  const toast = useToast();
  const [exporting, setExporting] = useState(false);
  return (
    <div className="sw-in max-w-6xl">
      <PageHeader title={t('sr.title')} lead={t('sr.lead')} actions={
        <div className="flex flex-wrap gap-2">
          <select aria-label={t('rv.cohort')} className={cx(inputClass, 'h-10 w-60')} value={id} onChange={(e) => setCohort(e.target.value)}>
            {cohorts.data?.data.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
          </select>
          {id && <Button variant="secondary" loading={exporting} icon={<Archive className="size-4" />} onClick={() => {
            setExporting(true);
            void downloadWhenReady(`/cohorts/${id}/portfolio`, () => toast(t('sr.poeBuilding'))).catch(() => toast(t('common.error'), 'error')).finally(() => setExporting(false));
          }}>{t('sr.poeCohort')}</Button>}
        </div>
      } />
      {cohorts.data?.data.length === 0 ? <EmptyState icon={<FileText className="size-6" />} title={t('sr.noCohorts')} /> : !r ? <Skeleton className="h-64" /> : (
        <>
          <div className="mb-4 flex flex-wrap gap-2">
            <Badge>{t('sr.sum.total', { n: r.summary.total })}</Badge>
            <Badge tone="brand">{t('sr.sum.ready', { n: r.summary.sor_ready })}</Badge>
            <Badge tone="success">{t('sr.sum.issued', { n: r.summary.sor_issued })}</Badge>
            <Badge tone="success">{t('sr.sum.eisa', { n: r.summary.eisa_ready })}</Badge>
          </div>
          <Card className="overflow-x-auto p-0">
            <table className="w-full text-[13px]">
              <thead><tr className="border-b border-line text-left text-[12px] text-muted">
                <th className="px-4 py-2 font-semibold">{t('sr.col.learner')}</th>
                {COMPONENTS.map((c) => <th key={c} className="px-3 py-2 font-semibold">{t(`sr.col.${c}`)}</th>)}
                <th className="px-3 py-2 font-semibold">{t('sr.col.details')}</th><th className="px-3 py-2 font-semibold">{t('sr.col.sor')}</th><th className="px-3 py-2 font-semibold"><span className="sr-only">{t('sr.poe')}</span></th>
              </tr></thead>
              <tbody className="divide-y divide-line">{r.learners.map((l) => <Row key={l.enrolment_id} l={l} cohort={id} />)}</tbody>
            </table>
          </Card>
          <p className="mt-3 text-[12px] text-muted">{t('sr.note')}</p>
        </>
      )}
    </div>
  );
}

function Cell({ l, c }: { l: Readiness; c: AssessmentComponent }) {
  const { t } = useI18n();
  const x = l.components[c];
  const waiting = l.tasks.some((k) => k.component === c && k.status === 'moderation');
  if (x.tasks === 0) return <Minus className="size-4 text-muted" aria-label={t('sr.none')} />;
  if (x.done) return <span className="inline-flex items-center gap-1 font-semibold text-[#0E7C66]"><Check className="size-4" />{t('sr.done')}</span>;
  return <span className={cx('inline-flex items-center gap-1', waiting ? 'text-[#8A5A00]' : 'text-ink')}>{waiting && <Clock className="size-3.5" aria-label={t('sr.moderation')} />}{x.competent}/{x.tasks}</span>;
}

function Row({ l, cohort }: { l: Readiness; cohort: string }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const issue = useMutation({
    mutationFn: () => api(`/enrolments/${l.enrolment_id}/statement-of-results`, { method: 'POST' }),
    onSuccess: () => { toast(t('sr.issued')); void qc.invalidateQueries({ queryKey: ['readiness', cohort] }); },
    onError: () => toast(t('common.error'), 'error'),
  });
  return (
    <tr>
      <td className="px-4 py-2"><p className="font-semibold text-ink">{l.learner}</p>{l.open_moderation > 0 && <p className="text-[12px] text-[#8A5A00]">{t('sr.waitingModeration', { n: l.open_moderation })}</p>}</td>
      {COMPONENTS.map((c) => <td key={c} className="px-3 py-2"><Cell l={l} c={c} /></td>)}
      <td className="px-3 py-2">{l.qcto_missing.length === 0 ? <Check className="size-4 text-[#0E7C66]" aria-label={t('sr.complete')} /> : <Badge tone="warning">{t('sr.missing', { n: l.qcto_missing.length })}</Badge>}</td>
      <td className="px-3 py-2">
        {l.sor ? <a className="inline-flex items-center gap-1 font-semibold text-brand hover:underline" href={`${API_BASE}/enrolments/${l.enrolment_id}/statement-of-results`}><FileText className="size-4" />{l.sor.number}</a>
          : l.sor_ready ? <Button size="sm" loading={issue.isPending} onClick={() => { if (window.confirm(t('sr.confirm', { name: l.learner }))) issue.mutate(); }}>{t('sr.issue')}</Button>
          : <span className="text-[12px] text-muted">{t('sr.notYet')}</span>}
      </td>
      <td className="px-3 py-2"><a className="inline-flex items-center gap-1 text-[12px] font-semibold text-brand hover:underline" href={`${API_BASE}/enrolments/${l.enrolment_id}/portfolio`} aria-label={t('sr.poeFor', { name: l.learner })}><Archive className="size-4" />{t('sr.poe')}</a></td>
    </tr>
  );
}

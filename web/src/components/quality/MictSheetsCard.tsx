import { useQuery } from '@tanstack/react-query';
import { AlertTriangle, FileSpreadsheet } from 'lucide-react';
import type { MessageKey } from '@simuwork/core';
import { Button, Card, useToast } from '../ui';
import { api, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Nlrd = { learners: number; complete: number; missing: { name: string; columns: string[] }[] };
type Summary = { included: number; unit_standards: number; credits: number; problems: string[]; not_included: { name: string; reason: string }[]; nlrd?: Nlrd; report?: { learners: number; sample: number };
  exit_reports?: { learners: number; competent: number; not_yet: number; in_progress: number; moderated: number; sample_met: boolean; open: number } };

/**
 * SF-4a-2/3/4: MICT SETA's Statement of Results, transcript and NLRD sheets and the verification report (Word), in MICT's own
 * columns. The SoR sheets list only learners with an issued SoR; the NLRD sheet lists the class and names each learner's empty columns.
 */
export function MictSheetsCard({ cohortId }: { cohortId: string }) {
  const { t } = useI18n();
  const toast = useToast();
  const q = useQuery({ queryKey: ['mict', cohortId], queryFn: async () => (await api<{ data: Summary }>(`/cohorts/${cohortId}/mict`)).data });
  const s = q.data;
  if (!s) return null;
  const blocked = s.problems.some((p) => p !== 'too_many_for_transcript');
  const get = (kind: 'sor' | 'transcript' | 'nlrd' | 'verification-report', ext = 'xlsx') => void downloadFile(`/cohorts/${cohortId}/mict/${kind}.${ext}`, `mict-${kind}.${ext}`).catch(() => toast(t('common.error'), 'error'));
  const pdf = (kind: 'assessment-report' | 'moderation-report') => void downloadFile(`/cohorts/${cohortId}/${kind}.pdf`, `${kind}.pdf`).catch(() => toast(t('common.error'), 'error'));
  return (
    <Card className="p-5" role="region" aria-label={t('mict.title')}>
      <h2 className="flex items-center gap-2 text-[15px] font-bold text-ink"><FileSpreadsheet className="size-4 text-brand" aria-hidden />{t('mict.title')}</h2>
      <p className="mt-1 text-[13px] text-muted">{t('mict.lead')}</p>
      <p className="mt-3 text-[13px] font-semibold text-ink">{t('mict.summary', { n: s.included, us: s.unit_standards, credits: s.credits })}</p>
      {s.problems.length > 0 && (
        <ul className="mt-2 space-y-1">
          {s.problems.map((p) => <li key={p} className="flex items-start gap-2 text-[13px] text-[#8A5A00]"><AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden />{t(`mict.p.${p}` as MessageKey)}</li>)}
        </ul>
      )}
      {s.not_included.length > 0 && <p className="mt-2 text-[12px] text-muted">{t('mict.notIncluded', { names: s.not_included.map((x) => x.name).join(', ') })}</p>}
      <div className="mt-3 flex flex-wrap gap-2">
        <Button size="sm" variant="secondary" disabled={blocked} onClick={() => get('sor')}>{t('mict.sor')}</Button>
        <Button size="sm" variant="secondary" disabled={blocked || s.problems.includes('too_many_for_transcript')} onClick={() => get('transcript')}>{t('mict.transcript')}</Button>
      </div>
      {s.nlrd && s.nlrd.learners > 0 && (
        <div className="mt-4 border-t border-line pt-3">
          <p className="text-[13px] font-semibold text-ink">{t('mict.nlrd', { n: s.nlrd.learners, ok: s.nlrd.complete })}</p>
          {s.nlrd.missing.length > 0 && (
            <details className="mt-1 text-[12px] text-muted">
              <summary className="cursor-pointer">{t('mict.nlrdMissing')}</summary>
              <ul className="mt-1 space-y-1">{s.nlrd.missing.map((m) => <li key={m.name}><span className="font-semibold text-ink">{m.name}</span>: {m.columns.join(', ')}</li>)}</ul>
            </details>
          )}
          <p className="mt-1 text-[12px] text-muted">{t('mict.nlrdReg')}</p>
          <Button className="mt-2" size="sm" variant="secondary" onClick={() => get('nlrd')}>{t('mict.nlrdDownload')}</Button>
        </div>
      )}
      {s.report && s.report.learners > 0 && (
        <div className="mt-4 border-t border-line pt-3">
          <p className="text-[13px] text-muted">{t('mict.report', { sample: s.report.sample })}</p>
          <Button className="mt-2" size="sm" variant="secondary" onClick={() => get('verification-report', 'docx')}>{t('mict.reportDownload')}</Button>
        </div>
      )}
      {s.exit_reports && s.exit_reports.learners > 0 && (
        <div className="mt-4 border-t border-line pt-3">
          <p className="text-[13px] text-muted">{t('mict.exitReports', { c: s.exit_reports.competent, nyc: s.exit_reports.not_yet, ip: s.exit_reports.in_progress, mod: s.exit_reports.moderated })}</p>
          {!s.exit_reports.sample_met && <p className="mt-1 flex items-center gap-2 text-[12px] text-[#8A5A00]"><AlertTriangle className="size-3.5" aria-hidden />{t('mict.sampleShort')}</p>}
          <div className="mt-2 flex flex-wrap gap-2">
            <Button size="sm" variant="secondary" onClick={() => pdf('assessment-report')}>{t('mict.assessmentReport')}</Button>
            <Button size="sm" variant="secondary" onClick={() => pdf('moderation-report')}>{t('mict.moderationReport')}</Button>
          </div>
        </div>
      )}
      <p className="mt-2 text-[12px] text-muted">{t('mict.popia')}</p>
    </Card>
  );
}

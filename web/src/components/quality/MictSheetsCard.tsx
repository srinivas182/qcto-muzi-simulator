import { useQuery } from '@tanstack/react-query';
import { AlertTriangle, FileSpreadsheet } from 'lucide-react';
import type { MessageKey } from '@simuwork/core';
import { Button, Card, useToast } from '../ui';
import { api, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Nlrd = { learners: number; complete: number; missing: { name: string; columns: string[] }[] };
type Summary = { included: number; unit_standards: number; credits: number; problems: string[]; not_included: { name: string; reason: string }[]; nlrd?: Nlrd };

/**
 * SF-4a-2/3: MICT SETA's Statement of Results, transcript and NLRD bulk-upload sheets for exit verification, in MICT's own
 * columns. The SoR sheets list only learners with an issued SoR; the NLRD sheet lists the class and names each learner's empty columns.
 */
export function MictSheetsCard({ cohortId }: { cohortId: string }) {
  const { t } = useI18n();
  const toast = useToast();
  const q = useQuery({ queryKey: ['mict', cohortId], queryFn: async () => (await api<{ data: Summary }>(`/cohorts/${cohortId}/mict`)).data });
  const s = q.data;
  if (!s) return null;
  const blocked = s.problems.some((p) => p !== 'too_many_for_transcript');
  const get = (kind: 'sor' | 'transcript' | 'nlrd') => void downloadFile(`/cohorts/${cohortId}/mict/${kind}.xlsx`, `mict-${kind}.xlsx`).catch(() => toast(t('common.error'), 'error'));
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
      <p className="mt-2 text-[12px] text-muted">{t('mict.popia')}</p>
    </Card>
  );
}

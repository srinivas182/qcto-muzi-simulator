import { useQuery } from '@tanstack/react-query';
import enCode from 'virtual:locale/en/code';
import { Card } from '../ui';
import { api } from '../../lib/api';
import { registerEnglish, useI18n } from '../../lib/i18n';

registerEnglish(enCode);

type Row = { enrolment: string; name: string; met: number; outcomes: number; percent: number; ready: boolean; confident_not_able: number; able_unsure: number };

/**
 * P5-2, the facilitator's view of mastery: per learner, outcomes proven, Ready or not, and where how sure the learner
 * feels differs from what they proved. "Sure, not proven" needs a check before the summative; "proven, unsure" needs
 * encouragement. Loaded lazily with the class page (its text is in the lazy English part).
 */
export default function ClassMastery({ cohortId, bare = false }: { cohortId: string; bare?: boolean }) {
  const Box = bare ? 'div' : Card;
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['cohort-mastery', cohortId], queryFn: async () => (await api<{ data: { learners: Row[] } }>(`/cohorts/${cohortId}/mastery`)).data.learners });
  const rows = q.data ?? [];
  if (rows.length === 0 || rows.every((r) => r.outcomes === 0)) return null;
  const ready = rows.filter((r) => r.ready).length;
  return (
    <Box className={bare ? 'overflow-hidden' : 'mt-5 overflow-hidden p-0'}>
      <div className={bare ? 'px-5 pt-3' : 'border-b border-line px-5 py-4'}>
        {!bare && <h2 className="text-[15px] font-bold text-ink">{t('code.cm.title')}</h2>}
        <p className="text-[13px] text-muted">{t('code.cm.lead', { ready, n: rows.length })}</p>
      </div>
      <div className="overflow-x-auto">
        <table className="w-full text-[13px]">
          <thead><tr className="text-left text-muted">
            <th className="px-5 py-2 font-semibold">{t('code.cm.learner')}</th>
            <th className="px-3 py-2 text-right font-semibold">{t('code.cm.proven')}</th>
            <th className="px-3 py-2 text-right font-semibold">{t('code.cm.sureNot')}</th>
            <th className="px-5 py-2 text-right font-semibold">{t('code.cm.ableUnsure')}</th>
          </tr></thead>
          <tbody className="divide-y divide-line">
            {rows.map((r) => (
              <tr key={r.enrolment}>
                <td className="px-5 py-2.5">
                  <span className="font-semibold text-ink">{r.name}</span>
                  {r.ready && <span className="ml-2 rounded-full bg-[#E7F6F0] px-2 py-0.5 text-[11px] font-bold text-[#0B7A5C]">{t('code.cm.ready')}</span>}
                  <span className="mt-1 block h-1.5 w-full max-w-[220px] overflow-hidden rounded-full bg-surface-2" aria-hidden="true">
                    <span className="block h-full bg-[#1E7A46]" style={{ width: `${r.percent}%` }} />
                  </span>
                </td>
                <td className="px-3 py-2.5 text-right tabular-nums text-ink">{r.met}/{r.outcomes}</td>
                <td className={`px-3 py-2.5 text-right tabular-nums ${r.confident_not_able > 0 ? 'font-semibold text-[#B25E00]' : 'text-muted'}`}>{r.confident_not_able}</td>
                <td className="px-5 py-2.5 text-right tabular-nums text-muted">{r.able_unsure}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </Box>
  );
}

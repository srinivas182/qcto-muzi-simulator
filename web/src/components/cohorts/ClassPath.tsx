import { useQuery } from '@tanstack/react-query';
import { Card } from '../ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Row = { number: number; title: string | null; here: number; quiet: number; done: number };

/** J1 trainer view: where the class is on the learning path, per unit (counts only; names stay on the progress page). */
export function ClassPath({ cohortId, bare = false }: { cohortId: string; bare?: boolean }) {
  const Box = bare ? 'div' : Card;
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['cohort-path', cohortId], queryFn: async () => (await api<{ data: { units: Row[] } }>(`/cohorts/${cohortId}/path`)).data.units });
  const rows = q.data ?? [];
  if (rows.length === 0) return null;
  const max = Math.max(1, ...rows.map((r) => r.here + r.done));
  return (
    <Box className={bare ? 'overflow-hidden' : 'mt-5 overflow-hidden p-0'}>
      <div className={bare ? 'px-5 pt-3' : 'border-b border-line px-5 py-4'}>
        {!bare && <h2 className="text-[15px] font-bold text-ink">{t('cpth.title')}</h2>}
        <p className="text-[13px] text-muted">{t('cpth.lead')}</p>
      </div>
      <div className="overflow-x-auto">
        <table className="w-full text-[13px]">
          <thead><tr className="text-left text-muted">
            <th className="px-5 py-2 font-semibold">{t('cpth.unit')}</th>
            <th className="px-3 py-2 text-right font-semibold">{t('cpth.here')}</th>
            <th className="px-3 py-2 text-right font-semibold">{t('cpth.quiet')}</th>
            <th className="px-5 py-2 text-right font-semibold">{t('cpth.done')}</th>
          </tr></thead>
          <tbody className="divide-y divide-line">
            {rows.map((r) => (
              <tr key={r.number}>
                <td className="px-5 py-2.5">
                  <span className="font-semibold text-ink">{r.number === 0 ? t('cpth.more') : `${r.number}. ${r.title ?? ''}`}</span>
                  <span className="mt-1 flex h-1.5 w-full max-w-[220px] overflow-hidden rounded-full bg-surface-2" aria-hidden="true">
                    <span className="bg-[#1E7A46]" style={{ width: `${(r.done / max) * 100}%` }} />
                    <span className="ml-[2px] bg-brand" style={{ width: `${(r.here / max) * 100}%` }} />
                  </span>
                </td>
                <td className="px-3 py-2.5 text-right tabular-nums text-ink">{r.here}</td>
                <td className={`px-3 py-2.5 text-right tabular-nums ${r.quiet > 0 ? 'font-semibold text-[#B25E00]' : 'text-muted'}`}>{r.quiet}</td>
                <td className="px-5 py-2.5 text-right tabular-nums text-ink">{r.done}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </Box>
  );
}

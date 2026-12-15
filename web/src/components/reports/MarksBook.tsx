import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Download } from 'lucide-react';
import type { MarksRow } from '@simuwork/core';
import { Button, Card, Skeleton, useToast } from '../ui';
import { api, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { can, useSession } from '../../lib/session';

/** U3-2: the class marks book: per learner the consolidated mark, topics, tries, the mid-course and the final. Excel (CSV). */
export function MarksBook({ cohortId, name }: { cohortId: string; name: string }) {
  const { t } = useI18n();
  const toast = useToast();
  const { data: session } = useSession();
  const q = useQuery({ queryKey: ['marks-book', cohortId], queryFn: async () => (await api<{ data: MarksRow[] }>(`/cohorts/${cohortId}/marks`)).data });
  const stage = (s: MarksRow['mid']) => (s.tries === 0 ? '–' : `${s.best ?? '–'}% (${s.tries})${s.passed ? ' ✓' : ''}`);
  return (
    <section aria-label={t('mb.book')}>
      <div className="mb-2 flex flex-wrap items-end gap-3">
        <div className="flex-1"><h2 className="text-[18px] font-bold text-ink">{t('mb.book')}</h2><p className="text-[13px] text-muted">{t('mb.bookLead')}</p></div>
        {can(session, 'reports.export') && <Button size="sm" variant="secondary" icon={<Download className="size-4" />} onClick={() => downloadFile(`/cohorts/${cohortId}/marks.csv`, `marks-${name}.csv`).catch(() => toast(t('common.error'), 'error'))}>{t('mb.excel')}</Button>}
      </div>
      {!q.data ? <Skeleton className="h-40 rounded-2xl" /> : (
        <Card className="overflow-x-auto p-0">
          <table className="w-full text-left text-[13px]">
            <thead className="text-muted"><tr>
              <th className="px-4 py-2">{t('mb.learner')}</th><th className="px-2 py-2">{t('mb.consolidated')}</th><th className="px-2 py-2">{t('mb.topicsPassed')}</th>
              <th className="px-2 py-2">{t('mb.practiceTries')}</th><th className="px-2 py-2">{t('mb.jobTries')}</th><th className="px-2 py-2">{t('ca.mid')}</th><th className="px-2 py-2">{t('ca.final')}</th>
            </tr></thead>
            <tbody>{q.data.map((r) => (
              <tr key={r.enrolment_id} className="border-t border-line text-ink">
                <td className="px-4 py-2"><Link to={`/reports/learners/${r.enrolment_id}`} className="font-semibold hover:text-brand">{r.name}</Link></td>
                <td className="px-2 py-2 font-bold">{r.consolidated ?? '–'}%</td><td className="px-2 py-2">{r.topics_passed}/{r.topics}</td>
                <td className="px-2 py-2">{r.practice_tries}</td><td className="px-2 py-2">{r.job_tries} ({r.jobs_passed} ✓)</td>
                <td className="px-2 py-2">{stage(r.mid)}</td><td className="px-2 py-2">{stage(r.final)}</td>
              </tr>
            ))}</tbody>
          </table>
        </Card>
      )}
    </section>
  );
}

import { useQuery } from '@tanstack/react-query';
import { CircleCheck, Hourglass, Smartphone } from 'lucide-react';
import type { CohortPhone } from '@simuwork/core';
import { Badge } from '../ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { PhoneDecision } from './PhoneDecision';

export const usePhones = (cohortId: string, enabled: boolean) => useQuery({ queryKey: ['cohort-phones', cohortId], enabled, queryFn: async () => (await api<{ data: CohortPhone[] }>(`/cohorts/${cohortId}/phones`)).data });

/** 5c-4: the class's check-in phones. Approve each learner's phone with them in front of you (at induction). */
export function CohortPhones({ cohortId }: { cohortId: string }) {
  const { t } = useI18n();
  const q = usePhones(cohortId, true);
  const rows = q.data ?? [];
  if (rows.length === 0) return null;
  return (
    <div>
      <p className="px-5 pt-3 text-[13px] text-muted">{t('cls.phonesLead')}</p>
      <ul className="mt-2 divide-y divide-line">
        {rows.map((r) => (
          <li key={r.enrolment_id} className="flex flex-wrap items-center gap-3 px-5 py-3">
            <Smartphone className="size-4 shrink-0 text-muted" aria-hidden />
            <div className="min-w-0 flex-1">
              <p className="font-semibold text-ink">{r.name}</p>
              {/* OB-17 (Varad #3): the waiting phone is already another learner's approved phone, so it cannot be approved. */}
              {r.pending && r.pending_same_as && <p role="alert" className="mt-0.5 text-[12px] font-semibold text-[#B42318]">{t('cls.phoneSameAs', { name: r.pending_same_as })}</p>}
              <p className="text-[12px] text-muted">{r.pending ? t(r.active ? 'cls.phoneNew' : 'cls.phoneAsked', { label: r.pending.label ?? '' }) : r.active ? r.active.label ?? '' : t('cls.phoneNone')}</p>
            </div>
            {r.pending ? <><Badge tone="warning"><Hourglass className="size-3" />{t('cls.phoneWaiting')}</Badge><PhoneDecision id={r.pending.id} name={r.name} replaces={!!r.active} blocked={!!r.pending_same_as} invalidate={['cohort-phones', 'attendance']} /></>
              : r.active ? <><Badge tone="success"><CircleCheck className="size-3" />{t('cls.phoneReady')}</Badge><PhoneDecision id={r.active.id} name={r.name} active invalidate={['cohort-phones', 'attendance']} /></>
              : <Badge>{t('cls.phoneNoneBadge')}</Badge>}
          </li>
        ))}
      </ul>
    </div>
  );
}

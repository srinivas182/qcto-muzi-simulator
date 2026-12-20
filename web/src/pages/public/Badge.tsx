import { useEffect } from 'react';
import { useParams } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Award, BadgeCheck } from 'lucide-react';
import type { UnitBadgeCheck } from '@simuwork/core';
import { Card, Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';

/**
 * Public (J2): a learner's shared unit badge, checked against the academy's records. Shows the first name and
 * surname initial only, and says plainly that it is a practice milestone, not a QCTO assessment result.
 */
export default function Badge() {
  const { token = '' } = useParams();
  const { t, locale } = useI18n();
  useEffect(() => {
    const m = document.createElement('meta');
    m.name = 'robots';
    m.content = 'noindex';
    document.head.appendChild(m);
    return () => m.remove();
  }, []);
  const q = useQuery({ queryKey: ['badge', token], retry: false, queryFn: async () => (await api<{ data: UnitBadgeCheck }>(`/badges/${token}`)).data });
  const b = q.data;
  return (
    <main className="mx-auto w-full max-w-lg flex-1 px-4 py-10">
      {q.isError ? <Card className="p-8 text-center text-[15px] text-muted">{t('pth.badge.gone')}</Card> : !b ? <Skeleton className="h-96 rounded-3xl" /> : (
        <Card className="sw-pop overflow-hidden p-0 text-center">
          <div className="bg-gradient-to-b from-brand to-nav px-6 pb-8 pt-10 text-white">
            <span className="mx-auto grid size-20 place-items-center rounded-full bg-white/15 ring-4 ring-[#C9A24B]"><Award className="size-10 text-[#F2D27A]" /></span>
            <p className="mt-4 text-[13px] font-semibold text-white/75">{t('pth.badge.title')}{b.unit === 999 ? '' : ` · ${t('pth.badge.unit', { n: b.unit })}`}</p>
            <h1 className="mt-1 text-[22px] font-bold leading-snug">{b.title}</h1>
            {b.credits ? <p className="mt-1 text-[14px] text-[#F2D27A]">{t('pth.badge.credits', { n: b.credits })}</p> : null}
          </div>
          <div className="p-6">
            <p className="text-[17px] text-ink"><span className="font-bold">{t('pth.badge.earned', { name: b.learner })}</span> {t('pth.badge.on', { date: new Date(b.issued_on).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'long', year: 'numeric' }) })}</p>
            <p className="mt-1 text-[14px] text-muted">{t('pth.badge.where', { programme: b.programme, academy: b.academy ?? '' })}</p>
            <p className="mt-5 flex items-center justify-center gap-1.5 text-[13px] font-semibold text-[#1E7A46]"><BadgeCheck className="size-4" />{t('pth.badge.genuine', { academy: b.academy ?? '' })}</p>
            <p className="mt-3 text-[12px] text-muted">{t('pth.badge.note')}</p>
          </div>
        </Card>
      )}
    </main>
  );
}

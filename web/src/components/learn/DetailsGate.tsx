import { useQuery } from '@tanstack/react-query';
import { useLocation, useNavigate } from 'react-router';
import { ClipboardList, LogOut } from 'lucide-react';
import type { QctoDetails } from '@simuwork/core';
import { Button } from '../ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { useSignOut } from '../../lib/session';

/** The words for each detail QCTO needs (the same labels as the form). */
const LABELS: Record<string, string> = {
  title: 'qd.f.title', equity: 'qd.f.equity', nationality_code: 'qd.f.nationality', home_language: 'qd.f.homeLang', citizen_status: 'qd.f.citizen',
  socioeconomic_code: 'qd.f.socio', disability_status: 'qd.f.disability', immigrant_status: 'qd.f.immigrant', date_of_birth: 'qd.f.dob',
  home_address: 'qd.home', province_code: 'qd.f.province', flc_code: 'qd.f.flc', popi: 'qd.f.popi',
};
const OPEN = ['/learn/details', '/account', '/learn/account', '/learn/documents'];

/**
 * 5c-2 (Srini, 20 Dec 2026): until a learner has given the details their academy needs for QCTO, a window that cannot
 * be closed names each missing detail and takes them to the form, which opens at the first one. Signing out still
 * works, and so do My details, My documents and Sign-in and security.
 */
export function DetailsGate() {
  const { t, tx } = useI18n();
  const location = useLocation();
  const navigate = useNavigate();
  const signOut = useSignOut();
  const q = useQuery({ queryKey: ['my-qcto'], retry: false, staleTime: 60_000, queryFn: () => api<{ data: QctoDetails }>('/learn/me/qcto') });
  const missing = q.data?.data.missing ?? [];
  if (missing.length === 0 || OPEN.some((p) => location.pathname.startsWith(p))) return null;
  return (
    <div className="fixed inset-0 z-[60] grid place-items-center bg-black/55 p-4" role="dialog" aria-modal="true" aria-labelledby="gate-title">
      <div className="sw-in w-full max-w-md rounded-2xl bg-surface p-6 shadow-xl">
        <ClipboardList className="size-8 text-brand" aria-hidden />
        <h2 id="gate-title" className="mt-3 text-[20px] font-bold text-ink">{t('qd.gateTitle')}</h2>
        <p className="mt-1 text-[14px] text-muted">{t('qd.gateLead')}</p>
        <p className="mt-4 text-[13px] font-semibold text-ink">{t('qd.gateLeft', { n: missing.length })}</p>
        <ul className="mt-2 flex flex-wrap gap-1.5">
          {missing.map((m) => <li key={m} className="rounded-full bg-[#FDECEC] px-2.5 py-1 text-[12px] font-semibold text-[#B42318]">{tx(LABELS[m] ?? '', m)}</li>)}
        </ul>
        <Button className="mt-5 w-full" size="lg" onClick={() => navigate('/learn/details')}>{t('qd.gateButton')}</Button>
        <button type="button" onClick={() => signOut.mutate(undefined, { onSettled: () => navigate('/sign-in', { replace: true }) })} className="mx-auto mt-3 flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink">
          <LogOut className="size-4" aria-hidden />{t('common.signOut')}
        </button>
      </div>
    </div>
  );
}

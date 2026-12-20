import { useQuery } from '@tanstack/react-query';
import { Link, useLocation } from 'react-router';
import { ClipboardSignature } from 'lucide-react';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Pending = { enrolment_id: string; programme: string; class: string };

/**
 * 5c-3 (Srini: "first one should sign induction before starting"): a programme's lessons and simulators open only
 * once its induction checklist is signed (or staff let the learner start first). The induction, attendance and
 * documents pages stay open.
 */
export function InductionFirst() {
  const { t } = useI18n();
  const { pathname } = useLocation();
  const q = useQuery({ queryKey: ['learn-inductions'], staleTime: 60_000, retry: false, queryFn: async () => (await api<{ data: Pending[] }>('/learn/inductions')).data });
  const m = /^\/learn\/enrolments\/([0-9a-f-]{36})(\/(.*))?$/.exec(pathname);
  if (!m || /^(induction|attendance|documents)/.test(m[3] ?? '')) return null;
  const pending = (q.data ?? []).find((p) => p.enrolment_id === m[1]);
  if (!pending) return null;
  return (
    <div className="fixed inset-0 z-[60] grid place-items-center bg-black/55 p-4" role="dialog" aria-modal="true" aria-labelledby="ind-first">
      <div className="sw-in w-full max-w-md rounded-2xl bg-surface p-6 shadow-xl">
        <ClipboardSignature className="size-8 text-brand" aria-hidden />
        <h2 id="ind-first" className="mt-3 text-[20px] font-bold text-ink">{t('ind.firstTitle')}</h2>
        <p className="mt-1 text-[14px] text-muted">{t('ind.firstLead', { programme: pending.programme })}</p>
        <Link to={`/learn/enrolments/${pending.enrolment_id}/induction`} className="mt-5 flex h-12 w-full items-center justify-center rounded-xl bg-brand text-[16px] font-bold text-white">{t('ind.firstButton')}</Link>
        <Link to="/learn" className="mt-3 block text-center text-[13px] font-semibold text-muted hover:text-ink">{t('ind.firstBack')}</Link>
      </div>
    </div>
  );
}

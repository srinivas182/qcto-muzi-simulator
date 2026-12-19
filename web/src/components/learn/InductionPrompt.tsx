import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { ArrowRight, ClipboardSignature } from 'lucide-react';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Pending = { enrolment_id: string; programme: string; class: string };

/** SF-3c: asks the learner to read and sign their induction checklist for each new class. */
export function InductionPrompt() {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['learn-inductions'], queryFn: async () => (await api<{ data: Pending[] }>('/learn/inductions')).data });
  return (
    <>
      {(q.data ?? []).map((p) => (
        <Link key={p.enrolment_id} to={`/learn/enrolments/${p.enrolment_id}/induction`} className="mt-5 flex items-center gap-3 rounded-2xl border border-brand/40 bg-brand-soft px-4 py-3 text-ink hover:brightness-[0.98]">
          <ClipboardSignature className="size-5 shrink-0 text-brand" aria-hidden />
          <span className="flex-1 text-[14px]"><span className="font-semibold">{t('ind.prompt')}</span> <span className="text-muted">{p.programme} · {p.class}</span></span>
          <ArrowRight className="size-4 shrink-0 text-brand" aria-hidden />
        </Link>
      ))}
    </>
  );
}

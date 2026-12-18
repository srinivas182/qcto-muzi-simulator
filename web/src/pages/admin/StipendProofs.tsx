import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Badge, Button, Card, Field, useToast } from '../../components/ui';
import { api, ApiError, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Payer = { company_id: string | null; name: string; register: boolean; statement: boolean; learners_paid: number | null; id: string | null };
type Month = { month: string; payers: Payer[] };

/**
 * U7-4b: monthly stipend proof (signed register + bank statement). Finance (`company=false`) sees every payer and
 * opens the files; a company contact (`company`) uploads its own months.
 */
export default function StipendProofs({ projectId, company }: { projectId: string; company: boolean }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const base = company ? `/company/projects/${projectId}/stipends` : `/projects/${projectId}/stipends`;
  const key = ['stipends', base];
  const q = useQuery({ queryKey: key, queryFn: async () => (await api<{ data: Month[] }>(base)).data });
  const [month, setMonth] = useState(new Date().toISOString().slice(0, 7));
  const [register, setRegister] = useState<File | null>(null);
  const [statement, setStatement] = useState<File | null>(null);
  const [paid, setPaid] = useState('');
  const [payer, setPayer] = useState('');
  const save = useMutation({
    mutationFn: () => {
      const f = new FormData();
      f.append('month', month);
      if (register) f.append('register', register);
      if (statement) f.append('statement', statement);
      if (paid) f.append('learners_paid', paid);
      if (!company && payer) f.append('company_id', payer);
      return api(base, { method: 'POST', body: f });
    },
    onSuccess: () => { toast(t('stp.saved')); setRegister(null); setStatement(null); void qc.invalidateQueries({ queryKey: key }); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const submit = (e: FormEvent) => { e.preventDefault(); save.mutate(); };
  const payers = q.data?.[0]?.payers ?? [];
  return (
    <Card className="p-4" aria-label={t('stp.title')}>
      <h2 className="text-[15px] font-bold text-ink">{t('stp.title')}</h2>
      <p className="text-[13px] text-muted">{t('stp.hint')}</p>
      <ul className="mt-2 divide-y divide-line text-[13px]">
        {(q.data ?? []).map((m) => m.payers.map((p) => (
          <li key={`${m.month}-${p.company_id ?? 'provider'}`} className="flex flex-wrap items-center gap-2 py-1.5">
            <span className="w-20 font-semibold text-ink">{m.month}</span>{!company && <span className="w-32">{p.name}</span>}
            <Badge tone={p.register ? 'success' : 'warning'}>{t(p.register ? 'stp.registerIn' : 'stp.registerMissing')}</Badge>
            <Badge tone={p.statement ? 'success' : 'warning'}>{t(p.statement ? 'stp.statementIn' : 'stp.statementMissing')}</Badge>
            {!company && p.id && p.statement && <button type="button" className="font-semibold text-brand hover:underline" onClick={() => void downloadFile(`/stipend-proofs/${p.id}/statement`, `statement-${m.month}`)}>{t('stp.open')}</button>}
          </li>
        )))}
      </ul>
      <form className="mt-3 grid gap-2 sm:grid-cols-2" onSubmit={submit} aria-label={t('stp.upload')}>
        <Field label={t('stp.month')} type="month" value={month} onChange={(e) => setMonth(e.target.value)} required />
        {!company && payers.length > 1 && (
          <label className="text-[13px] font-semibold text-ink">{t('stp.payer')}
            <select className="mt-1 block h-10 w-full rounded-xl border border-line bg-surface px-3" value={payer} onChange={(e) => setPayer(e.target.value)}>{payers.map((p) => <option key={p.company_id ?? ''} value={p.company_id ?? ''}>{p.name}</option>)}</select>
          </label>
        )}
        <Field label={t('stp.register')} type="file" accept="application/pdf,image/jpeg,image/png" onChange={(e) => setRegister(e.target.files?.[0] ?? null)} />
        <Field label={t('stp.statement')} type="file" accept="application/pdf,image/jpeg,image/png" onChange={(e) => setStatement(e.target.files?.[0] ?? null)} />
        <Field label={t('stp.paid')} type="number" min={0} value={paid} onChange={(e) => setPaid(e.target.value)} />
        <div className="flex items-end"><Button type="submit" disabled={!register && !statement} loading={save.isPending}>{t('stp.upload')}</Button></div>
      </form>
    </Card>
  );
}

import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { UserPen } from 'lucide-react';
import { Button, Card, Field, useToast } from '../ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Req = { id: string; first_names: string; surname: string; reason: string; status: 'pending' | 'done' | 'declined'; note: string | null } | null;

/** 5c-3 (Srini: "Student Srini is not my name"): the learner asks the academy to correct their name. */
export function NameCard({ name }: { name: string }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['my-name'], retry: false, queryFn: async () => (await api<{ data: Req }>('/learn/me/name')).data });
  const [open, setOpen] = useState(false);
  const [f, setF] = useState({ first_names: '', surname: '', reason: '' });
  const ask = useMutation({
    mutationFn: () => api<{ data: Req }>('/learn/me/name', { method: 'POST', body: f }),
    onSuccess: (r) => { qc.setQueryData(['my-name'], r.data); setOpen(false); toast(t('nr.sent')); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const r = q.data;
  return (
    <Card className="mt-6 p-5" role="region" aria-label={t('nr.title')}>
      <div className="flex items-start gap-3">
        <UserPen className="mt-0.5 size-5 shrink-0 text-brand" aria-hidden />
        <div className="min-w-0 flex-1">
          <p className="font-semibold text-ink">{t('nr.title')}: {name}</p>
          <p className="mt-0.5 text-[13px] text-muted">{t('nr.lead')}</p>
          {r?.status === 'pending' && <p role="status" className="mt-2 rounded-lg bg-[#FFF4E0] px-3 py-2 text-[13px] text-[#8A5A00]">{t('nr.pending', { name: `${r.first_names} ${r.surname}` })}</p>}
          {r?.status === 'done' && <p className="mt-2 text-[13px] font-semibold text-[#0B7A5C]">{t('nr.done')}</p>}
          {r?.status === 'declined' && <p className="mt-2 text-[13px] text-[#B42318]">{t('nr.declined', { note: r.note ?? '' })}</p>}
          {r?.status !== 'pending' && !open && <Button className="mt-3" size="sm" variant="secondary" onClick={() => setOpen(true)}>{t('nr.wrong')}</Button>}
          {open && (
            <div className="mt-3 grid gap-3 sm:grid-cols-2">
              <Field label={t('nr.first')} value={f.first_names} onChange={(e) => setF({ ...f, first_names: e.target.value })} />
              <Field label={t('nr.surname')} value={f.surname} onChange={(e) => setF({ ...f, surname: e.target.value })} />
              <div className="sm:col-span-2"><Field label={t('nr.reason')} value={f.reason} maxLength={300} onChange={(e) => setF({ ...f, reason: e.target.value })} /></div>
              <div className="flex gap-2 sm:col-span-2">
                <Button size="sm" loading={ask.isPending} disabled={f.first_names.trim().length < 2 || f.surname.trim().length < 2 || f.reason.trim().length < 5} onClick={() => ask.mutate()}>{t('nr.send')}</Button>
                <Button size="sm" variant="ghost" onClick={() => setOpen(false)}>{t('common.cancel')}</Button>
              </div>
            </div>
          )}
        </div>
      </div>
    </Card>
  );
}

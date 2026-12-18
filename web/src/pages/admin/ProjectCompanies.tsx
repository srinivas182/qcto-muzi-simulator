import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Building2, Plus } from 'lucide-react';
import { Badge, Button, Card, Field, inputClass, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Access = { id: string; name: string; ends_on: string; open: boolean; joined: boolean; ended: boolean };
type Company = { id: string; name: string; registration_number: string | null; sdl_number: string | null; access: Access[] };
type Data = { companies: Company[]; learners: { enrolment_id: string; name: string; class: string; centre: string; company_id: string | null }[] };

/**
 * U7-2b: the project's contracting companies: add one, put learners with it, and invite its contact until a date
 * (extend or end the access at any time).
 */
export default function ProjectCompanies({ projectId, endsOn }: { projectId: string; endsOn: string }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const key = ['project-companies', projectId];
  const q = useQuery({ queryKey: key, queryFn: async () => (await api<{ data: Data }>(`/projects/${projectId}/companies`)).data });
  const all = useQuery({ queryKey: ['companies'], queryFn: async () => (await api<{ data: { id: string; name: string }[] }>('/companies')).data });
  const fail = (e: unknown) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error');
  const refresh = () => { void qc.invalidateQueries({ queryKey: key }); void qc.invalidateQueries({ queryKey: ['companies'] }); void qc.invalidateQueries({ queryKey: ['project', projectId] }); };
  const call = useMutation({ mutationFn: ({ path, method, body }: { path: string; method: 'POST' | 'PUT' | 'PATCH' | 'DELETE'; body?: Record<string, unknown> }) => api<{ data: { url?: string } }>(path, { method, body }),
    onSuccess: (r) => { toast(r.data.url ? t('cmp.invited') : t('pj.saved')); refresh(); }, onError: fail });
  const [name, setName] = useState('');
  const [sdl, setSdl] = useState('');
  const [reg, setReg] = useState('');
  const [inviting, setInviting] = useState<string | null>(null);
  const [contact, setContact] = useState({ name: '', email: '', phone: '', ends_on: endsOn });
  const d = q.data;
  const add = async (e: FormEvent) => {
    e.preventDefault();
    try {
      const c = await api<{ data: { id: string } }>('/companies', { method: 'POST', body: { name, sdl_number: sdl || null, registration_number: reg || null } });
      call.mutate({ path: `/projects/${projectId}/companies`, method: 'POST', body: { company_id: c.data.id } });
      setName(''); setSdl(''); setReg('');
    } catch (err) { fail(err); }
  };
  const others = (all.data ?? []).filter((c) => !d?.companies.some((x) => x.id === c.id));
  return (
    <Card className="p-4" aria-label={t('cmp.title')}>
      <h2 className="text-[15px] font-bold text-ink">{t('cmp.title')}</h2>
      <p className="text-[13px] text-muted">{t('cmp.hint')}</p>
      {d?.companies.map((c) => (
        <div key={c.id} className="mt-3 rounded-xl border border-line p-3 text-[13px]" aria-label={c.name}>
          <p className="flex items-center gap-2 font-semibold text-ink"><Building2 className="size-4" />{c.name}
            <span className="font-normal text-muted">{t('cmp.learnersN', { n: d.learners.filter((l) => l.company_id === c.id).length })}</span></p>
          <ul className="mt-1.5 space-y-1">
            {c.access.map((a) => (
              <li key={a.id} className="flex flex-wrap items-center gap-2">
                <span>{a.name}</span>
                {a.ended ? <Badge>{t('cmp.ended')}</Badge> : a.open ? <Badge tone="success">{t('cmp.until', { date: a.ends_on })}</Badge> : <Badge tone="warning">{t('cmp.expired', { date: a.ends_on })}</Badge>}
                {!a.joined && !a.ended && <Badge>{t('cmp.notJoined')}</Badge>}
                {!a.ended && <Button size="sm" variant="ghost" onClick={() => {
                  const next = window.prompt(t('cmp.extendTo'), a.ends_on);
                  if (next) call.mutate({ path: `/company-access/${a.id}`, method: 'PATCH', body: { ends_on: next } });
                }}>{t('cmp.extend')}</Button>}
                {a.open && <Button size="sm" variant="ghost" onClick={() => call.mutate({ path: `/company-access/${a.id}`, method: 'DELETE' })}>{t('cmp.end')}</Button>}
              </li>
            ))}
          </ul>
          {inviting === c.id ? (
            <form className="mt-2 grid gap-2 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); call.mutate({ path: `/projects/${projectId}/companies/${c.id}/access`, method: 'POST', body: { name: contact.name, email: contact.email || null, phone: contact.phone || null, ends_on: contact.ends_on } }, { onSuccess: () => setInviting(null) }); }}>
              <Field label={t('cmp.contactName')} value={contact.name} onChange={(e) => setContact({ ...contact, name: e.target.value })} required />
              <Field label={t('cmp.phone')} value={contact.phone} onChange={(e) => setContact({ ...contact, phone: e.target.value })} />
              <Field label={t('cmp.email')} type="email" value={contact.email} onChange={(e) => setContact({ ...contact, email: e.target.value })} />
              <Field label={t('cmp.accessUntil')} type="date" value={contact.ends_on} onChange={(e) => setContact({ ...contact, ends_on: e.target.value })} required />
              <div className="flex gap-2 sm:col-span-2"><Button type="submit">{t('cmp.sendInvite')}</Button><Button variant="ghost" onClick={() => setInviting(null)}>{t('common.cancel')}</Button></div>
            </form>
          ) : <Button className="mt-2" size="sm" variant="secondary" onClick={() => setInviting(c.id)}>{t('cmp.invite')}</Button>}
        </div>
      ))}
      <div className="mt-3 flex flex-wrap items-end gap-2">
        {others.length > 0 && (
          <label className="text-[13px] font-semibold text-ink">{t('cmp.addExisting')}
            <select className={inputClass} value="" onChange={(e) => e.target.value && call.mutate({ path: `/projects/${projectId}/companies`, method: 'POST', body: { company_id: e.target.value } })}>
              <option value="">{t('cmp.choose')}</option>{others.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select>
          </label>
        )}
      </div>
      <form className="mt-3 grid gap-2 sm:grid-cols-4" onSubmit={(e) => void add(e)} aria-label={t('cmp.new')}>
        <Field label={t('cmp.name')} value={name} onChange={(e) => setName(e.target.value)} required />
        <Field label={t('cmp.reg')} value={reg} onChange={(e) => setReg(e.target.value)} />
        <Field label={t('cmp.sdl')} value={sdl} onChange={(e) => setSdl(e.target.value)} />
        <div className="flex items-end"><Button type="submit" icon={<Plus className="size-4" />}>{t('cmp.new')}</Button></div>
      </form>
      {d && d.companies.length > 0 && d.learners.length > 0 && (
        <div className="mt-4">
          <h3 className="text-[14px] font-bold text-ink">{t('cmp.learners')}</h3>
          <ul className="mt-1 divide-y divide-line text-[13px]">
            {d.learners.map((l) => (
              <li key={l.enrolment_id} className="flex flex-wrap items-center justify-between gap-2 py-1.5">
                <span>{l.name} · {l.class} · {l.centre}</span>
                <select aria-label={t('cmp.companyOf', { name: l.name })} className={`${inputClass} w-56`} value={l.company_id ?? ''} onChange={(e) => call.mutate({ path: `/enrolments/${l.enrolment_id}/company`, method: 'PUT', body: { company_id: e.target.value || null } })}>
                  <option value="">{t('cmp.noCompany')}</option>{d.companies.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                </select>
              </li>
            ))}
          </ul>
        </div>
      )}
    </Card>
  );
}

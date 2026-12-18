import { useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router';
import { useMutation, useQuery } from '@tanstack/react-query';
import { AlertTriangle, Briefcase, Plus } from 'lucide-react';
import { Badge, Button, Card, Drawer, EmptyState, Field, inputClass, PageHeader, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import type { Board, Flag, Options, Project } from './projectTypes';

export function useFlagText() {
  const { t } = useI18n();
  return (f: Flag) => t(`pj.flag.${f.key}`, { label: f.label ?? '', date: f.date ?? '', n: f.count ?? 0 });
}

/**
 * Provider → SETA projects (U7-2a, Srini 18 Dec 2026): one card per SETA contract with its intake, next SETA date,
 * next tranche and what needs attention. A centre manager sees their centre's share.
 */
export default function Projects() {
  const { t } = useI18n();
  const flagText = useFlagText();
  const q = useQuery({ queryKey: ['projects'], queryFn: async () => (await api<{ data: Board }>('/projects')).data });
  const [adding, setAdding] = useState(false);
  const b = q.data;
  return (
    <div className="sw-in space-y-5">
      <PageHeader title={t('pj.title')} lead={t('pj.lead')} actions={b?.can_manage ? <Button icon={<Plus className="size-4" />} onClick={() => setAdding(true)}>{t('pj.new')}</Button> : undefined} />
      {!b ? <Skeleton className="h-64 rounded-2xl" /> : b.projects.length === 0 ? (
        <Card><EmptyState icon={<Briefcase className="size-6" />} title={t('pj.empty')} body={t('pj.emptyHint')} /></Card>
      ) : (
        <div className="grid gap-4 lg:grid-cols-2">
          {b.projects.map((p) => (
            <Card key={p.id} className="p-4" aria-label={p.name}>
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                  <Link to={`/admin/projects/${p.id}`} className="text-[16px] font-bold text-ink hover:text-brand">{p.name}</Link>
                  <p className="text-[13px] text-muted">{p.funding_seta}{p.contract_number ? ` · ${p.contract_number}` : ''} · {t(`pj.type.${p.type}`)}</p>
                </div>
                {p.status === 'closed' ? <Badge>{t('pj.closed')}</Badge> : p.flags.length === 0 ? <Badge tone="success">{t('pj.onTrack')}</Badge> : <Badge tone="warning">{t('pj.needsN', { n: p.flags.length })}</Badge>}
              </div>
              <dl className="mt-3 grid grid-cols-3 gap-2 text-[13px]">
                <div><dt className="text-muted">{t('pj.intake')}</dt><dd className="font-semibold text-ink">{t('pj.ofTarget', { n: p.enrolled, target: p.intake_target })}</dd></div>
                <div><dt className="text-muted">{t('pj.nextDate')}</dt><dd className="font-semibold text-ink">{p.next_sla ? `${p.next_sla.label} · ${p.next_sla.due_on}` : t('pj.none')}</dd></div>
                <div><dt className="text-muted">{t('pj.nextTranche')}</dt><dd className="font-semibold text-ink">{p.next_tranche ? t('pj.evidenceOf', { done: p.next_tranche.evidence.filter((e) => e.done).length, n: p.next_tranche.evidence.length }) : t('pj.allPaid')}</dd></div>
              </dl>
              {p.centres.length > 1 && <p className="mt-2 text-[12px] text-muted">{p.centres.map((c) => `${c.name}: ${c.enrolled}`).join(' · ')}</p>}
              {p.flags.length > 0 && (
                <ul className="mt-3 space-y-1 text-[13px]">
                  {p.flags.slice(0, 4).map((f, i) => <li key={i} className="flex items-start gap-1.5 text-[#8A5A00]"><AlertTriangle className="mt-0.5 size-3.5 shrink-0" />{flagText(f)}</li>)}
                </ul>
              )}
            </Card>
          ))}
        </div>
      )}
      {b && adding && <NewProject options={b.options} onClose={() => setAdding(false)} />}
    </div>
  );
}

function NewProject({ options, onClose }: { options: Options; onClose: () => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const navigate = useNavigate();
  const [f, setF] = useState({ name: '', funding_seta: 'MICT SETA', contract_number: '', type: 'learnership' as Project['type'], intake_target: '25', starts_on: '', ends_on: '', allowance: '' });
  const [programmes, setProgrammes] = useState<string[]>([]);
  const [centres, setCentres] = useState<string[]>(options.centres.length === 1 ? [options.centres[0]!.id] : []);
  const save = useMutation({
    mutationFn: () => api<{ data: Project }>('/projects', { method: 'POST', body: { ...f, intake_target: Number(f.intake_target), allowance: f.allowance ? Number(f.allowance) : null, contract_number: f.contract_number || null, programme_ids: programmes, centre_ids: centres } }),
    onSuccess: (r) => { toast(t('pj.created')); void navigate(`/admin/projects/${r.data.id}`); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const toggle = (list: string[], set: (v: string[]) => void, id: string) => set(list.includes(id) ? list.filter((x) => x !== id) : [...list, id]);
  const submit = (e: FormEvent) => { e.preventDefault(); save.mutate(); };
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF({ ...f, [k]: e.target.value });
  return (
    <Drawer open onClose={onClose} title={t('pj.new')} subtitle={t('pj.newHint')}>
      <form className="space-y-4" onSubmit={submit}>
        <Field label={t('pj.name')} value={f.name} onChange={set('name')} required maxLength={160} />
        <Field label={t('pj.seta')} value={f.funding_seta} onChange={set('funding_seta')} required list="pj-setas" />
        <datalist id="pj-setas">{['MICT SETA', 'Services SETA', 'ETDP SETA', 'INSETA', 'BANKSETA', 'CETA', 'merSETA', 'W&RSETA'].map((s) => <option key={s} value={s} />)}</datalist>
        <Field label={t('pj.contract')} value={f.contract_number} onChange={set('contract_number')} maxLength={80} />
        <label className="block text-[13px] font-semibold text-ink">{t('pj.kind')}
          <select className={inputClass} value={f.type} onChange={set('type')}>{options.types.map((x) => <option key={x} value={x}>{t(`pj.type.${x}`)}</option>)}</select>
        </label>
        <fieldset><legend className="text-[13px] font-semibold text-ink">{t('pj.programmes')}</legend>
          {options.programmes.map((p) => <label key={p.id} className="mt-1 flex items-center gap-2 text-[13px]"><input type="checkbox" checked={programmes.includes(p.id)} onChange={() => toggle(programmes, setProgrammes, p.id)} />{p.title}</label>)}
        </fieldset>
        <fieldset><legend className="text-[13px] font-semibold text-ink">{t('pj.centres')}</legend>
          {options.centres.map((c) => <label key={c.id} className="mt-1 flex items-center gap-2 text-[13px]"><input type="checkbox" checked={centres.includes(c.id)} onChange={() => toggle(centres, setCentres, c.id)} />{c.name}</label>)}
        </fieldset>
        <Field label={t('pj.target')} type="number" min={1} value={f.intake_target} onChange={set('intake_target')} required />
        <div className="grid grid-cols-2 gap-3">
          <Field label={t('pj.starts')} type="date" value={f.starts_on} onChange={set('starts_on')} required />
          <Field label={t('pj.ends')} type="date" value={f.ends_on} onChange={set('ends_on')} required />
        </div>
        <Field label={t('pj.allowance')} type="number" min={0} step="0.01" value={f.allowance} onChange={set('allowance')} hint={t('pj.allowanceHint')} />
        <p className="text-[12px] text-muted">{t('pj.defaultsNote')}</p>
        <Button type="submit" disabled={save.isPending || programmes.length === 0 || centres.length === 0}>{t('pj.create')}</Button>
      </form>
    </Drawer>
  );
}

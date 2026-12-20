import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Copy, ExternalLink, Megaphone, Plus } from 'lucide-react';
import type { Opening, OpeningProject } from '@simuwork/core';
import { Badge, Button, Card, Drawer, inputClass, Skeleton, useToast, cx } from '../ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Page = { data: Opening[]; projects: OpeningProject[]; programmes: { id: string; code: string; title: string }[]; centres: { id: string; name: string }[] };
type Form = { title: string; programme: string; project_id: string; company_id: string; centre_id: string; summary: string; requirements: string; seats: string; closes_on: string };
const EMPTY: Form = { title: '', programme: '', project_id: '', company_id: '', centre_id: '', summary: '', requirements: '', seats: '', closes_on: '' };

/**
 * OB-7 (Srini, 20 Dec 2026): learnership openings, each with its own page and apply link on the academy's website.
 * Applicants who come through a link are tagged with the opening and its SETA project; the host company sees a CV
 * only when the applicant ticked the box to share it.
 */
export function OpeningsDrawer({ onClose, onShow }: { onClose: () => void; onShow: (id: string) => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['openings'], queryFn: () => api<Page>('/openings') });
  const [edit, setEdit] = useState<{ id: string | null; f: Form } | null>(null);
  const save = useMutation({
    mutationFn: ({ id, f, status }: { id: string | null; f: Form; status?: Opening['status'] }) => {
      const body = { title: f.title.trim(), programme: f.programme, project_id: f.project_id || null, company_id: f.company_id || null, centre_id: f.centre_id || null,
        summary: f.summary.trim() || null, requirements: f.requirements.trim() || null, seats: f.seats ? Number(f.seats) : null, closes_on: f.closes_on || null, ...(status ? { status } : {}) };
      return id ? api(`/openings/${id}`, { method: 'PATCH', body }) : api('/openings', { method: 'POST', body });
    },
    onSuccess: (_r, v) => {
      toast(t(v.status === 'open' ? 'opn.published' : v.status === 'closed' ? 'opn.closedMsg' : 'opn.saved'));
      setEdit(null);
      void qc.invalidateQueries({ queryKey: ['openings'] });
      void qc.invalidateQueries({ queryKey: ['applications'] });
    },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const d = q.data;
  const link = (o: Opening) => `${window.location.origin}${o.apply_path}`;
  const copy = (o: Opening) => { void navigator.clipboard?.writeText(link(o)).then(() => toast(t('opn.copied'))); };
  const formOf = (o: Opening): Form => ({ title: o.title, programme: o.programme.code, project_id: o.project?.id ?? '', company_id: o.company?.id ?? '', centre_id: o.centre?.id ?? '',
    summary: o.summary ?? '', requirements: o.requirements ?? '', seats: o.seats ? String(o.seats) : '', closes_on: o.closes_on ?? '' });

  return (
    <Drawer open onClose={onClose} title={t('opn.title')} subtitle={t('opn.lead')}
      footer={!edit ? <Button icon={<Plus className="size-4" />} onClick={() => setEdit({ id: null, f: EMPTY })}>{t('opn.new')}</Button> : undefined}>
      {!d ? <Skeleton className="h-40 rounded-xl" /> : edit ? (
        <OpeningForm page={d} form={edit.f} busy={save.isPending} isNew={edit.id === null} onCancel={() => setEdit(null)} onSave={(f, status) => save.mutate({ id: edit.id, f, status })} />
      ) : d.data.length === 0 ? (
        <Card className="p-6 text-center"><Megaphone className="mx-auto size-8 text-brand" /><p className="mt-2 font-semibold text-ink">{t('opn.none')}</p><p className="mt-1 text-[13px] text-muted">{t('opn.noneHint')}</p></Card>
      ) : (
        <ul className="space-y-3">
          {d.data.map((o) => (
            <li key={o.id}>
              <Card className="space-y-2 p-4">
                <div className="flex items-start gap-2">
                  <div className="min-w-0 flex-1">
                    <p className="font-semibold text-ink">{o.title}</p>
                    <p className="text-[12px] text-muted">{[o.project ? `${o.project.seta} · ${o.project.name}` : null, o.company?.name, o.closes_on ? t('opn.closes', { date: o.closes_on }) : null].filter(Boolean).join(' · ')}</p>
                  </div>
                  <Badge tone={o.taking ? 'success' : o.status === 'draft' ? 'neutral' : 'danger'}>{t(o.taking ? 'opn.s.open' : o.status === 'draft' ? 'opn.s.draft' : 'opn.s.closed')}</Badge>
                </div>
                <button type="button" onClick={() => onShow(o.id)} className="text-[13px] font-semibold text-brand hover:underline">{t('opn.applicants', { n: o.applications, fresh: o.new, cv: o.cv_shared })}</button>
                {o.taking && (
                  <div className="flex items-center gap-2 rounded-lg bg-surface-2 px-2 py-1.5">
                    <code className="min-w-0 flex-1 truncate text-[12px] text-ink">{link(o)}</code>
                    <Button size="sm" variant="ghost" icon={<Copy className="size-4" />} onClick={() => copy(o)}>{t('opn.copy')}</Button>
                    <a href={o.path} target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-[13px] font-semibold text-brand"><ExternalLink className="size-4" />{t('opn.view')}</a>
                  </div>
                )}
                <div className="flex flex-wrap gap-2">
                  <Button size="sm" variant="secondary" onClick={() => setEdit({ id: o.id, f: formOf(o) })}>{t('opn.edit')}</Button>
                  {o.status !== 'open' && <Button size="sm" loading={save.isPending} onClick={() => save.mutate({ id: o.id, f: formOf(o), status: 'open' })}>{t('opn.publish')}</Button>}
                  {o.status === 'open' && <Button size="sm" variant="ghost" onClick={() => window.confirm(t('opn.closeConfirm')) && save.mutate({ id: o.id, f: formOf(o), status: 'closed' })}>{t('opn.close')}</Button>}
                </div>
              </Card>
            </li>
          ))}
        </ul>
      )}
    </Drawer>
  );
}

function OpeningForm({ page, form, isNew, busy, onSave, onCancel }: { page: Page; form: Form; isNew: boolean; busy: boolean; onSave: (f: Form, status?: Opening['status']) => void; onCancel: () => void }) {
  const { t } = useI18n();
  const [f, setF] = useState(form);
  const set = (k: keyof Form) => (e: { target: { value: string } }) => setF((x) => ({ ...x, [k]: e.target.value, ...(k === 'project_id' ? { company_id: '' } : {}) }));
  const project = page.projects.find((p) => p.id === f.project_id);
  const programmes = project ? page.programmes.filter((p) => project.programme_ids.includes(p.id)) : page.programmes;
  const ok = f.title.trim().length >= 5 && f.programme !== '';
  const field = 'block text-[13px] font-semibold text-ink';
  return (
    <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); if (ok) onSave(f); }}>
      <label className={field}>{t('opn.f.title')}<input className={cx(inputClass, 'mt-1')} value={f.title} maxLength={160} onChange={set('title')} placeholder={t('opn.f.titleHint')} required /></label>
      <label className={field}>{t('opn.f.project')}
        <select className={cx(inputClass, 'mt-1')} value={f.project_id} onChange={set('project_id')}><option value="">{t('opn.f.noProject')}</option>{page.projects.map((p) => <option key={p.id} value={p.id}>{p.seta} · {p.name}</option>)}</select>
      </label>
      <label className={field}>{t('opn.f.programme')}
        <select className={cx(inputClass, 'mt-1')} value={f.programme} onChange={set('programme')} required><option value="">{t('opn.f.choose')}</option>{programmes.map((p) => <option key={p.code} value={p.code}>{p.title}</option>)}</select>
      </label>
      {project && project.companies.length > 0 && (
        <label className={field}>{t('opn.f.company')}
          <select className={cx(inputClass, 'mt-1')} value={f.company_id} onChange={set('company_id')}><option value="">{t('opn.f.anyCompany')}</option>{project.companies.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select>
        </label>
      )}
      <div className="grid gap-3 sm:grid-cols-3">
        <label className={field}>{t('opn.f.centre')}<select className={cx(inputClass, 'mt-1')} value={f.centre_id} onChange={set('centre_id')}><option value="">{t('opn.f.anyCentre')}</option>{page.centres.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></label>
        <label className={field}>{t('opn.f.seats')}<input inputMode="numeric" className={cx(inputClass, 'mt-1')} value={f.seats} onChange={(e) => setF((x) => ({ ...x, seats: e.target.value.replace(/\D/g, '').slice(0, 4) }))} /></label>
        <label className={field}>{t('opn.f.closes')}<input type="date" className={cx(inputClass, 'mt-1')} value={f.closes_on} onChange={set('closes_on')} /></label>
      </div>
      <label className={field}>{t('opn.f.summary')}<textarea rows={3} className={cx(inputClass, 'mt-1 h-auto py-2')} value={f.summary} maxLength={1500} onChange={set('summary')} placeholder={t('opn.f.summaryHint')} /></label>
      <label className={field}>{t('opn.f.requirements')}<textarea rows={3} className={cx(inputClass, 'mt-1 h-auto py-2')} value={f.requirements} maxLength={1500} onChange={set('requirements')} placeholder={t('opn.f.requirementsHint')} /></label>
      <p className="text-[12px] text-muted">{t('opn.f.cvNote')}</p>
      <div className="flex flex-wrap gap-2">
        <Button type="submit" variant="secondary" disabled={!ok} loading={busy}>{t(isNew ? 'opn.saveDraft' : 'opn.save')}</Button>
        {isNew && <Button disabled={!ok} loading={busy} onClick={() => onSave(f, 'open')}>{t('opn.saveOpen')}</Button>}
        <Button variant="ghost" onClick={onCancel}>{t('common.cancel')}</Button>
      </div>
    </form>
  );
}

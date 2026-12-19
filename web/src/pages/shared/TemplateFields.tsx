import { lazy, Suspense, useCallback, useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Eye, Lock, Sparkles } from 'lucide-react';
import { Badge, Button, Drawer, Skeleton, inputClass, useToast } from '../../components/ui';
import { api, ApiError, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import type { Place } from './TemplatePages';

const TemplatePages = lazy(() => import('./TemplatePages').then((m) => ({ default: m.TemplatePages })));

type Field = { id: string; position: number; label: string; kind: 'text' | 'date' | 'signature' | 'tick' | 'grid'; source: string | null; source_label: string | null; suggested: string | null; required: boolean; locked: boolean; place?: Place | null; moved?: boolean; isNew?: boolean; match?: string | null; cols?: { label: string; source: string | null }[] | null; rows?: number | null };
type Data = { fields: Field[]; confirmed: boolean; published: boolean; editable: boolean; dictionary: { key: string; label: string }[]; row_dictionary?: { key: string; label: string }[]; pages?: { w: number; h: number }[] };

/**
 * U7-1b: the fields found in a template version and what fills each one. HQ or the provider accepts the
 * suggestions in one click (or changes a few), previews the form filled for a made-up learner, then publishes.
 */
export default function TemplateFields({ base, templateId, versionId, title, onClose }: { base: string; templateId: string; versionId: string; title: string; onClose: () => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const url = `${base}/${templateId}/versions/${versionId}/fields`;
  const q = useQuery({ queryKey: ['template-fields', versionId], queryFn: async () => (await api<{ data: Data }>(url)).data });
  const [rows, setRows] = useState<Field[]>([]);
  const [removed, setRemoved] = useState<string[]>([]);
  useEffect(() => { if (q.data) { setRows(q.data.fields); setRemoved([]); } }, [q.data]);
  const save = useMutation({
    mutationFn: (fields: Field[]) => api<{ data: Data }>(url, { method: 'PUT', body: {
      fields: [...fields.filter((f) => !f.isNew).map((f) => ({ id: f.id, source: f.source, required: f.required, ...(f.moved && f.place ? { anchor: f.place } : {}), ...(f.kind === 'tick' ? { match: f.match ?? null } : {}), ...(f.kind === 'grid' && f.cols ? { cols: f.cols.map((c) => c.source) } : {}) })), ...removed.map((id) => ({ id, remove: true }))],
      // SF-2: fields HQ placed by hand on a flat PDF
      add: fields.filter((f) => f.isNew).map((f) => ({ label: f.label, source: f.source, required: f.required, anchor: f.place, ...(f.kind === 'tick' ? { kind: 'tick', match: f.match ?? null } : {}) })),
    } }),
    onSuccess: () => { toast(t('dt.fieldsSaved')); void qc.invalidateQueries({ queryKey: ['template-fields', versionId] }); void qc.invalidateQueries({ queryKey: ['templates'] }); onClose(); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const set = (id: string, patch: Partial<Field>) => setRows((r) => r.map((f) => (f.id === id ? { ...f, ...patch } : f)));
  const pageUrl = useCallback((n: number) => `${base}/${templateId}/versions/${versionId}/pages/${n}`, [base, templateId, versionId]);
  const d = q.data;
  const typed = rows.filter((f) => f.source === null && f.kind !== 'signature' && f.kind !== 'grid' && f.kind !== 'tick').length;

  return (
    <Drawer open onClose={onClose} title={t('dt.fieldsTitle', { title })} subtitle={t('dt.fieldsHint')} width="max-w-3xl">
      {!d ? <Skeleton className="h-64 rounded-xl" /> : (
        <div className="space-y-4">
          <p className="text-[13px] text-muted">{d.fields.length === 0 ? t('dt.noFields') : t('dt.fieldsFound', { n: d.fields.length, typed })}</p>
          {d.editable && d.fields.length > 0 && (
            <Button variant="secondary" icon={<Sparkles className="size-4" />} onClick={() => save.mutate(rows.map((f) => (f.locked ? f : { ...f, source: f.suggested })))} disabled={save.isPending}>{t('dt.acceptAll')}</Button>
          )}
          {(d.pages?.length ?? 0) > 0 && (
            <Suspense fallback={<Skeleton className="h-96 rounded-xl" />}>
              <TemplatePages pageUrl={pageUrl} pages={d.pages!} editable={d.editable} dictionary={d.dictionary}
                fields={rows.filter((f) => f.place).map((f) => ({ id: f.id, label: f.label, source: f.source, place: f.place ?? null, isNew: f.isNew }))}
                onMove={(id, place) => set(id, { place, moved: true })}
                onRemove={(id) => { setRows((r) => r.filter((f) => f.id !== id)); if (!id.startsWith('new-')) setRemoved((x) => [...x, id]); }}
                onAdd={(source, place, tick) => setRows((r) => [...r, { id: `new-${Date.now()}`, position: r.length, label: (tick ? `${t('dt.kindTick')}: ` : '') + (d.dictionary.find((o) => o.key === source)?.label ?? source), kind: tick ? 'tick' : 'text', source, source_label: null, suggested: null, required: !tick, locked: false, place, isNew: true, match: tick ? '' : null }])} />
            </Suspense>
          )}
          <ul className="divide-y divide-line rounded-xl border border-line">
            {rows.map((f) => (
              <li key={f.id} className="space-y-1.5 px-3 py-2.5 text-[13px]" aria-label={f.label}>
                <p className="flex flex-wrap items-center gap-2 font-semibold text-ink">{f.label}
                  {f.kind !== 'text' && <Badge>{t(f.kind === 'date' ? 'dt.kindDate' : f.kind === 'tick' ? 'dt.kindTick' : f.kind === 'grid' ? 'dt.kindGrid' : 'dt.kindSign')}</Badge>}
                  {f.locked && <span className="inline-flex items-center gap-1 text-[12px] font-normal text-muted"><Lock className="size-3" />{t('dt.lockedByHq')}</span>}
                </p>
                {f.kind === 'grid' && f.cols ? ( // SF-3d: a register: one learner of the class per row
                  <div className="space-y-1.5">
                    <p className="text-[12px] text-muted">{t('dt.gridHint', { n: f.rows ?? '—' })}</p>
                    <div className="grid gap-2 sm:grid-cols-2">
                      {f.cols.map((c, k) => (
                        <label key={k} className="flex flex-col gap-1 text-[12px] text-muted">{c.label}
                          <select className={`${inputClass} h-9 text-[13px]`} disabled={!d.editable} value={c.source ?? ''} aria-label={t('dt.gridCol', { label: c.label })}
                            onChange={(e) => set(f.id, { cols: f.cols!.map((x, j) => (j === k ? { ...x, source: e.target.value || null } : x)) })}>
                            <option value="">{t('dt.gridByHand')}</option>
                            {(d.row_dictionary ?? []).map((o) => <option key={o.key} value={o.key}>{o.label}</option>)}
                          </select>
                        </label>
                      ))}
                    </div>
                  </div>
                ) : (
                <div className="flex flex-wrap items-center gap-3">
                  <select aria-label={t('dt.filledFrom', { label: f.label })} className={`${inputClass} max-w-[18rem]`} disabled={!d.editable} value={f.source ?? ''} onChange={(e) => set(f.id, { source: e.target.value || null })}>
                    <option value="">{t('dt.typedIn')}</option>
                    {d.dictionary.map((o) => <option key={o.key} value={o.key}>{o.label}</option>)}
                  </select>
                  <label className="inline-flex items-center gap-1.5"><input type="checkbox" disabled={!d.editable || f.locked} checked={f.required} onChange={(e) => set(f.id, { required: e.target.checked })} />{t('dt.requiredField')}</label>
                </div>
                )}
                {f.kind === 'tick' && ( // SF-3d: the option this box stands for
                  <label className="flex flex-wrap items-center gap-2 text-[12px] text-muted">{t('dt.standsFor')}
                    <input className={`${inputClass} h-8 max-w-[14rem] text-[13px]`} disabled={!d.editable} value={f.match ?? ''} aria-label={`${t('dt.standsFor')}: ${f.label}`} title={t('dt.standsForHint')}
                      onChange={(e) => set(f.id, { match: e.target.value })} />
                  </label>
                )}
                {f.suggested && f.suggested !== f.source && <p className="text-[12px] text-muted">{t('dt.suggestedWas', { label: d.dictionary.find((o) => o.key === f.suggested)?.label ?? f.suggested })}</p>}
              </li>
            ))}
          </ul>
          <div className="flex flex-wrap gap-2">
            {d.editable && <Button onClick={() => save.mutate(rows)} disabled={save.isPending}>{t('dt.saveFields')}</Button>}
            <Button variant="ghost" icon={<Eye className="size-4" />} onClick={() => void downloadFile(`${base}/${templateId}/versions/${versionId}/preview`, `sample-${title}.pdf`).catch(() => toast(t('dt.previewFailed'), 'error'))}>{t('dt.preview')}</Button>
          </div>
        </div>
      )}
    </Drawer>
  );
}

import { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Eye, Lock, Sparkles } from 'lucide-react';
import { Badge, Button, Drawer, Skeleton, inputClass, useToast } from '../../components/ui';
import { api, ApiError, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Field = { id: string; position: number; label: string; kind: 'text' | 'date' | 'signature'; source: string | null; source_label: string | null; suggested: string | null; required: boolean; locked: boolean };
type Data = { fields: Field[]; confirmed: boolean; published: boolean; editable: boolean; dictionary: { key: string; label: string }[] };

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
  useEffect(() => { if (q.data) setRows(q.data.fields); }, [q.data]);
  const save = useMutation({
    mutationFn: (fields: Field[]) => api<{ data: Data }>(url, { method: 'PUT', body: { fields: fields.map((f) => ({ id: f.id, source: f.source, required: f.required })) } }),
    onSuccess: () => { toast(t('dt.fieldsSaved')); void qc.invalidateQueries({ queryKey: ['template-fields', versionId] }); void qc.invalidateQueries({ queryKey: ['templates'] }); onClose(); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const set = (id: string, patch: Partial<Field>) => setRows((r) => r.map((f) => (f.id === id ? { ...f, ...patch } : f)));
  const d = q.data;
  const typed = rows.filter((f) => f.source === null && f.kind !== 'signature').length;

  return (
    <Drawer open onClose={onClose} title={t('dt.fieldsTitle', { title })} subtitle={t('dt.fieldsHint')}>
      {!d ? <Skeleton className="h-64 rounded-xl" /> : (
        <div className="space-y-4">
          <p className="text-[13px] text-muted">{d.fields.length === 0 ? t('dt.noFields') : t('dt.fieldsFound', { n: d.fields.length, typed })}</p>
          {d.editable && d.fields.length > 0 && (
            <Button variant="secondary" icon={<Sparkles className="size-4" />} onClick={() => save.mutate(rows.map((f) => (f.locked ? f : { ...f, source: f.suggested })))} disabled={save.isPending}>{t('dt.acceptAll')}</Button>
          )}
          <ul className="divide-y divide-line rounded-xl border border-line">
            {rows.map((f) => (
              <li key={f.id} className="space-y-1.5 px-3 py-2.5 text-[13px]" aria-label={f.label}>
                <p className="flex flex-wrap items-center gap-2 font-semibold text-ink">{f.label}
                  {f.kind !== 'text' && <Badge>{t(f.kind === 'date' ? 'dt.kindDate' : 'dt.kindSign')}</Badge>}
                  {f.locked && <span className="inline-flex items-center gap-1 text-[12px] font-normal text-muted"><Lock className="size-3" />{t('dt.lockedByHq')}</span>}
                </p>
                <div className="flex flex-wrap items-center gap-3">
                  <select aria-label={t('dt.filledFrom', { label: f.label })} className={`${inputClass} max-w-[18rem]`} disabled={!d.editable} value={f.source ?? ''} onChange={(e) => set(f.id, { source: e.target.value || null })}>
                    <option value="">{t('dt.typedIn')}</option>
                    {d.dictionary.map((o) => <option key={o.key} value={o.key}>{o.label}</option>)}
                  </select>
                  <label className="inline-flex items-center gap-1.5"><input type="checkbox" disabled={!d.editable || f.locked} checked={f.required} onChange={(e) => set(f.id, { required: e.target.checked })} />{t('dt.requiredField')}</label>
                </div>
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

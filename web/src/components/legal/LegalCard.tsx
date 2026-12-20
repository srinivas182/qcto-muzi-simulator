import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ExternalLink, Scale } from 'lucide-react';
import { Badge, Button, Card, cx, Field, inputClass, useToast } from '../ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Doc = { body: string; custom: boolean; version: number; updated_at: string | null; url: string };
type Legal = { officer: string | null; terms: Doc; privacy: Doc };

/**
 * OB-5b (20 Dec 2026): the academy's Terms of Use and POPIA notice. The default text is filled with the academy's
 * details; the academy may edit it (Markdown) or go back to the default. Each change asks people to agree again.
 */
export default function LegalCard() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['academy-legal'], queryFn: async () => (await api<{ data: Legal }>('/academy/legal')).data });
  const [doc, setDoc] = useState<'terms' | 'privacy'>('privacy');
  const [draft, setDraft] = useState<Record<string, string>>({});
  const [officer, setOfficer] = useState<string | null>(null);
  const save = useMutation({
    mutationFn: (body: { body?: string | null; reset?: boolean; officer?: string }) => api<{ data: Legal }>(`/academy/legal/${doc}`, { method: 'PUT', body }),
    onSuccess: (r) => { qc.setQueryData(['academy-legal'], r.data); setDraft({}); setOfficer(null); toast(t('lgl.saved')); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const l = q.data;
  if (!l) return null;
  const d = l[doc];
  const text = draft[doc] ?? d.body;
  return (
    <Card className="mt-6 p-5" aria-label={t('lgl.title')}>
      <div className="flex items-start gap-3">
        <Scale className="mt-0.5 size-5 shrink-0 text-brand" aria-hidden />
        <div className="min-w-0 flex-1 space-y-3">
          <div><p className="font-semibold text-ink">{t('lgl.title')}</p><p className="mt-1 text-[13px] text-muted">{t('lgl.lead')}</p></div>
          <div role="tablist" className="inline-flex rounded-lg border border-line p-0.5 text-[13px]">
            {(['privacy', 'terms'] as const).map((k) => (
              <button key={k} type="button" role="tab" aria-selected={doc === k} onClick={() => setDoc(k)} className={cx('rounded-md px-3 py-1.5 font-semibold', doc === k ? 'bg-brand text-white' : 'text-muted')}>{t(`lgl.${k}`)}</button>
            ))}
          </div>
          <p className="flex flex-wrap items-center gap-2 text-[13px]">
            <Badge tone={d.custom ? 'brand' : 'neutral'}>{t(d.custom ? 'lgl.custom' : 'lgl.default')}</Badge>
            {d.version > 0 && <span className="text-muted">{t('lgl.version', { n: d.version })}</span>}
            <a href={d.url} target="_blank" rel="noopener" className="inline-flex items-center gap-1 font-semibold text-brand underline">{t('lgl.view')}<ExternalLink className="size-3.5" /></a>
          </p>
          {doc === 'privacy' && (
            <Field label={t('lgl.officer')} hint={t('lgl.officerHint')} value={officer ?? l.officer ?? ''} maxLength={160} onChange={(e) => setOfficer(e.target.value)} />
          )}
          <label className="block text-[13px] font-semibold text-ink">{t('lgl.text')}
            <textarea rows={14} value={text} maxLength={40000} onChange={(e) => setDraft({ ...draft, [doc]: e.target.value })} className={cx(inputClass, 'mt-1 h-auto py-2 font-mono text-[13px] leading-relaxed')} />
          </label>
          <p className="text-[12px] text-muted">{t('lgl.hint')}</p>
          <div className="flex flex-wrap gap-2">
            <Button loading={save.isPending} disabled={draft[doc] === undefined && officer === null} onClick={() => save.mutate({ body: text, ...(officer !== null ? { officer } : {}) })}>{t('lgl.save')}</Button>
            {d.custom && <Button variant="ghost" disabled={save.isPending} onClick={() => save.mutate({ reset: true })}>{t('lgl.reset')}</Button>}
          </div>
        </div>
      </div>
    </Card>
  );
}

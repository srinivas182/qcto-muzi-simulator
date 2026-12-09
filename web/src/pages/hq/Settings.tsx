import { useEffect, useState, type FormEvent } from 'react';
import { useLocation } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { KeyRound, PlugZap } from 'lucide-react';
import { Badge, Button, Card, PageHeader, Skeleton, useToast, RevealInput } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { VoicesCard } from './VoicesCard';
import { AvatarCard } from './AvatarCard';
import { EmailCard } from './EmailCard';

type Ai = { configured: boolean; source: 'settings' | 'env' | null; last4: string | null; model: string; saved: { by: string | null; at: string | null } | null };

/**
 * HQ → Settings (Sprint 6.5a). The AI provider key powers the coach, AI roleplay, Course Studio and batch
 * drafting. It is write-only: stored encrypted, and only its last four characters are ever shown.
 */
export default function Settings() {
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['settings-ai'], queryFn: () => api<{ data: Ai }>('/platform/settings/ai') });
  const [key, setKey] = useState('');
  const [model, setModel] = useState<string | null>(null);
  const save = useMutation({
    mutationFn: (body: { key?: string | null; model?: string }) => api<{ data: Ai }>('/platform/settings/ai', { method: 'PUT', body }),
    onSuccess: (r) => { qc.setQueryData(['settings-ai'], r); setKey(''); toast(t('set.ai.saved')); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const test = useMutation({
    mutationFn: () => api<{ data: { ok: boolean; message: string | null } }>('/platform/settings/ai/test', { method: 'POST' }),
    onSuccess: (r) => toast(r.data.ok ? t('set.ai.works') : t('set.ai.fails', { message: r.data.message ?? '' }), r.data.ok ? 'success' : 'error'),
  });
  const ai = q.data?.data;
  // W11: the set-up checklist links straight to a card (#email, #ai, #voices, #avatar).
  const { hash } = useLocation();
  useEffect(() => {
    if (!hash || !ai) return;
    const id = window.setTimeout(() => document.getElementById(hash.slice(1))?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 150);
    return () => window.clearTimeout(id);
  }, [hash, ai]);
  const submit = (e: FormEvent) => {
    e.preventDefault();
    const body: { key?: string; model?: string } = {};
    if (key.trim()) body.key = key.trim();
    if (model !== null && model.trim() && model.trim() !== ai?.model) body.model = model.trim();
    if (Object.keys(body).length) save.mutate(body);
  };
  return (
    <div className="sw-in">
      <PageHeader title={t('set.title')} lead={t('set.lead')} />
      {!ai ? <Skeleton className="h-48 rounded-2xl" /> : (
        <Card id="ai" className="scroll-mt-24 p-5">
          <div className="flex flex-wrap items-start gap-3">
            <KeyRound className="mt-0.5 size-5 text-brand" />
            <div className="min-w-0 flex-1">
              <p className="flex flex-wrap items-center gap-2 font-semibold text-ink">{t('set.ai.title')}
                <Badge tone={ai.configured ? 'success' : 'warning'}>{t(ai.configured ? (ai.source === 'env' ? 'set.ai.fromEnv' : 'set.ai.on') : 'set.ai.off')}</Badge>
              </p>
              <p className="mt-1 text-[13px] text-muted">{t('set.ai.lead')}</p>
              {ai.last4 && <p className="mt-2 text-[13px] text-ink">{t('set.ai.current', { last4: ai.last4 })}{ai.saved?.by ? ` · ${t('set.ai.savedBy', { name: ai.saved.by, date: new Date(ai.saved.at ?? '').toLocaleDateString(locale) })}` : ''}</p>}
            </div>
          </div>
          <form onSubmit={submit} className="mt-4 grid gap-3 sm:grid-cols-[1fr_16rem]">
            <label className="grid gap-1 text-[13px] font-semibold text-ink">{t('set.ai.key')}
              <RevealInput type="password" autoComplete="off" spellCheck={false} value={key} onChange={(e) => setKey(e.target.value)} placeholder={ai.last4 ? `••••${ai.last4}` : 'sk-ant-…'}
                className="h-10 rounded-lg border-[1.5px] border-line bg-surface px-3 font-mono text-[14px] font-normal text-ink focus:border-brand focus:outline-none" />
            </label>
            <label className="grid gap-1 text-[13px] font-semibold text-ink">{t('set.ai.model')}
              <input value={model ?? ai.model} onChange={(e) => setModel(e.target.value)} spellCheck={false}
                className="h-10 rounded-lg border-[1.5px] border-line bg-surface px-3 font-mono text-[14px] font-normal text-ink focus:border-brand focus:outline-none" />
            </label>
            <p className="text-[12px] text-muted sm:col-span-2">{t('set.ai.note')}</p>
            <div className="flex flex-wrap gap-2 sm:col-span-2">
              <Button type="submit" loading={save.isPending}>{t('set.ai.save')}</Button>
              <Button type="button" variant="secondary" icon={<PlugZap className="size-4" />} loading={test.isPending} disabled={!ai.configured} onClick={() => test.mutate()}>{t('set.ai.test')}</Button>
              {ai.source === 'settings' && <Button type="button" variant="ghost" onClick={() => save.mutate({ key: null })}>{t('set.ai.remove')}</Button>}
            </div>
          </form>
        </Card>
      )}
      <EmailCard />
      <VoicesCard />
      <AvatarCard />
    </div>
  );
}

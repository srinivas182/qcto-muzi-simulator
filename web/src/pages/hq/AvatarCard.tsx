import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Clapperboard } from 'lucide-react';
import { Badge, Button, Card, Skeleton, useToast, RevealInput } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Avatar = { configured: boolean; last4: string | null; presenters: Record<'thandi' | 'sipho', boolean> };
const input = 'h-10 rounded-lg border-[1.5px] border-line bg-surface px-3 font-mono text-[14px] font-normal text-ink focus:border-brand focus:outline-none';

/**
 * HQ → Settings → Presenter videos (W4): the HeyGen key (write-only) and each presenter's look as "avatar id|voice
 * id". Without them, every lesson intro uses the animated narrator.
 */
export function AvatarCard() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['settings-avatar'], queryFn: () => api<{ data: Avatar }>('/platform/settings/avatar') });
  const [key, setKey] = useState('');
  const [looks, setLooks] = useState<Partial<Record<'thandi' | 'sipho', string>>>({});
  const save = useMutation({
    mutationFn: (body: Record<string, string>) => api<{ data: Avatar }>('/platform/settings/avatar', { method: 'PUT', body }),
    onSuccess: (r) => { qc.setQueryData(['settings-avatar'], r); setKey(''); setLooks({}); toast(t('set.v.saved')); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const v = q.data?.data;
  if (!v) return <Skeleton className="mt-4 h-40 rounded-2xl" />;
  const submit = (e: FormEvent) => {
    e.preventDefault();
    const body: Record<string, string> = {};
    if (key.trim()) body.key = key.trim();
    for (const [k, x] of Object.entries(looks)) if (x?.trim()) body[k] = x.trim();
    if (Object.keys(body).length) save.mutate(body);
  };
  return (
    <Card id="avatar" className="mt-4 scroll-mt-24 p-5">
      <div className="flex items-start gap-3">
        <Clapperboard className="mt-0.5 size-5 text-brand" />
        <div className="flex-1"><p className="font-semibold text-ink">{t('set.av.title')}</p><p className="mt-1 text-[13px] text-muted">{t('set.av.lead')}</p></div>
        <Badge tone={v.configured ? 'success' : 'warning'}>{t(v.configured ? 'set.ai.on' : 'set.ai.off')}</Badge>
      </div>
      <form onSubmit={submit} className="mt-4 grid gap-3 sm:grid-cols-3">
        <label className="grid gap-1 text-[13px] font-semibold text-ink">{t('set.av.key')}
          <RevealInput type="password" autoComplete="off" spellCheck={false} value={key} onChange={(e) => setKey(e.target.value)} placeholder={v.last4 ? `••••${v.last4}` : ''} className={input} />
        </label>
        {(['thandi', 'sipho'] as const).map((p) => (
          <label key={p} className="grid gap-1 text-[13px] font-semibold text-ink">
            <span className="flex items-center gap-2">{t('set.av.look', { name: t(`av.name.${p}`) })}{v.presenters[p] && <Badge tone="success">✓</Badge>}</span>
            <input spellCheck={false} value={looks[p] ?? ''} onChange={(e) => setLooks({ ...looks, [p]: e.target.value })} placeholder="avatar_id|voice_id" className={input} />
          </label>
        ))}
        <div className="sm:col-span-3"><Button type="submit" loading={save.isPending}>{t('common.save')}</Button></div>
      </form>
    </Card>
  );
}

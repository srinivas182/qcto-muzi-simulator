import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Clapperboard } from 'lucide-react';
import { Badge, Button, Card, Skeleton, useToast, RevealInput, cx } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Who = 'thandi' | 'sipho';
type Provider = 'heygen' | 'synthesia';
type Avatar = {
  configured: boolean; last4: string | null; presenters: Record<Who, boolean>; provider: Provider; ready: boolean;
  synthesia: { configured: boolean; last4: string | null; presenters: Record<Who, boolean> };
};
const input = 'h-10 rounded-lg border-[1.5px] border-line bg-surface px-3 font-mono text-[14px] font-normal text-ink focus:border-brand focus:outline-none';

/**
 * HQ → Settings → Presenter videos (W4; Synthesia added in A2): choose HeyGen or Synthesia, its key (write-only) and
 * each presenter's look there. Without a key, every lesson intro uses the animated narrator.
 */
export function AvatarCard() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['settings-avatar'], queryFn: () => api<{ data: Avatar }>('/platform/settings/avatar') });
  const [picked, setPicked] = useState<Provider | null>(null);
  const [key, setKey] = useState('');
  const [looks, setLooks] = useState<Partial<Record<Who, string>>>({});
  const save = useMutation({
    mutationFn: (body: Record<string, string>) => api<{ data: Avatar }>('/platform/settings/avatar', { method: 'PUT', body }),
    onSuccess: (r) => { qc.setQueryData(['settings-avatar'], r); qc.invalidateQueries({ queryKey: ['hq-setup'] }); setKey(''); setLooks({}); setPicked(null); toast(t('set.v.saved')); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const v = q.data?.data;
  if (!v) return <Skeleton className="mt-4 h-40 rounded-2xl" />;
  const provider = picked ?? v.provider;
  const syn = provider === 'synthesia';
  const cfg = syn ? v.synthesia : v;
  const submit = (e: FormEvent) => {
    e.preventDefault();
    const body: Record<string, string> = { provider };
    if (key.trim()) body[syn ? 'synthesia_key' : 'key'] = key.trim();
    for (const [k, x] of Object.entries(looks)) if (x?.trim()) body[syn ? `synthesia_${k}` : k] = x.trim();
    save.mutate(body);
  };
  return (
    <Card id="avatar" className="mt-4 scroll-mt-24 p-5">
      <div className="flex items-start gap-3">
        <Clapperboard className="mt-0.5 size-5 text-brand" />
        <div className="flex-1"><p className="font-semibold text-ink">{t('set.av.title')}</p><p className="mt-1 text-[13px] text-muted">{t('set.av.lead')}</p></div>
        <Badge tone={v.ready ? 'success' : 'warning'}>{t(v.ready ? 'set.ai.on' : 'set.ai.off')}</Badge>
      </div>
      <form onSubmit={submit} className="mt-4 grid gap-3 sm:grid-cols-3">
        <fieldset className="sm:col-span-3">
          <legend className="mb-1.5 text-[13px] font-semibold text-ink">{t('set.av.provider')}</legend>
          <div className="flex flex-wrap gap-2" role="radiogroup">
            {(['heygen', 'synthesia'] as const).map((p) => (
              <button key={p} type="button" role="radio" aria-checked={provider === p} onClick={() => { setPicked(p); setKey(''); setLooks({}); }}
                className={cx('inline-flex items-center gap-2 rounded-lg border-[1.5px] px-3.5 py-2 text-[13px] font-semibold transition', provider === p ? 'border-brand bg-brand-soft text-brand' : 'border-line text-ink hover:border-brand/40')}>
                {p === 'heygen' ? 'HeyGen' : 'Synthesia'}
                {(p === 'heygen' ? v.configured : v.synthesia.configured) && <Badge tone="success">✓</Badge>}
              </button>
            ))}
          </div>
          <p className="mt-1.5 text-[12px] text-muted">{t(syn ? 'set.av.synHint' : 'set.av.hgHint')}</p>
        </fieldset>
        <label className="grid gap-1 text-[13px] font-semibold text-ink">{t(syn ? 'set.av.synKey' : 'set.av.key')}
          <RevealInput type="password" autoComplete="off" spellCheck={false} value={key} onChange={(e) => setKey(e.target.value)} placeholder={cfg.last4 ? `••••${cfg.last4}` : ''} className={input} />
        </label>
        {(['thandi', 'sipho'] as const).map((p) => (
          <label key={p} className="grid gap-1 text-[13px] font-semibold text-ink">
            <span className="flex items-center gap-2">{t(syn ? 'set.av.synLook' : 'set.av.look', { name: t(`av.name.${p}`) })}{cfg.presenters[p] && <Badge tone="success">✓</Badge>}</span>
            <input spellCheck={false} value={looks[p] ?? ''} onChange={(e) => setLooks({ ...looks, [p]: e.target.value })} placeholder={syn ? 'avatar_id|background' : 'avatar_id|voice_id'} className={input} />
          </label>
        ))}
        <div className="sm:col-span-3"><Button type="submit" loading={save.isPending}>{t('common.save')}</Button></div>
      </form>
    </Card>
  );
}

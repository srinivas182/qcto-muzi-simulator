import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Clapperboard } from 'lucide-react';
import { Badge, Button, Card, Skeleton, useToast, RevealInput, cx } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { ChosenLook, PresenterPicker, useCatalogue } from './PresenterPicker';
import { useI18n } from '../../lib/i18n';
import { ConnectSteps } from './ConnectSteps';

type Who = 'thandi' | 'sipho';
type Provider = 'heygen' | 'synthesia';
type Avatar = {
  configured: boolean; last4: string | null; presenters: Record<Who, boolean>; looks?: Record<Who, string | null>; engine?: 'avatar_iii' | 'avatar_iv'; provider: Provider; ready: boolean;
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
  const [picking, setPicking] = useState<Who | null>(null);
  const [typed, setTyped] = useState(false);
  const save = useMutation({
    mutationFn: (body: Record<string, string>) => api<{ data: Avatar }>('/platform/settings/avatar', { method: 'PUT', body }),
    onSuccess: (r) => { qc.setQueryData(['settings-avatar'], r); qc.invalidateQueries({ queryKey: ['hq-setup'] }); setKey(''); setLooks({}); setPicked(null); setPicking(null); toast(t('set.v.saved')); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const v = q.data?.data;
  // A5: with a HeyGen key saved, each presenter is chosen from HeyGen's own list (photos and voice samples).
  const catalogue = useCatalogue(!!v?.last4 && (picked ?? v?.provider) === 'heygen');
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
      <form onSubmit={submit} className="mt-4 grid gap-3 sm:grid-cols-2">
        <fieldset className="sm:col-span-2">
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
        {!syn && (
          <fieldset className="sm:col-span-2">
            <legend className="mb-1.5 text-[13px] font-semibold text-ink">{t('set.av.engine')}</legend>
            <div className="flex flex-wrap gap-2" role="radiogroup">
              {(['avatar_iii', 'avatar_iv'] as const).map((e) => (
                <button key={e} type="button" role="radio" aria-checked={(v.engine ?? 'avatar_iii') === e} onClick={() => save.mutate({ heygen_engine: e })}
                  className={cx('rounded-lg border-[1.5px] px-3.5 py-2 text-[13px] font-semibold transition', (v.engine ?? 'avatar_iii') === e ? 'border-brand bg-brand-soft text-brand' : 'border-line text-ink hover:border-brand/40')}>
                  {t(e === 'avatar_iii' ? 'set.av.std' : 'set.av.life')}
                </button>
              ))}
            </div>
            <p className="mt-1.5 text-[12px] text-muted">{t('set.av.engineHint')}</p>
          </fieldset>
        )}
        <label className="grid gap-1 text-[13px] font-semibold text-ink sm:col-span-2 sm:max-w-sm">{t(syn ? 'set.av.synKey' : 'set.av.key')}
          <RevealInput type="password" autoComplete="off" spellCheck={false} value={key} onChange={(e) => setKey(e.target.value)} placeholder={cfg.last4 ? `••••${cfg.last4}` : ''} className={input} />
        </label>
        {!syn && !typed && (['thandi', 'sipho'] as const).map((p) => (
          <div key={p} className="grid gap-1 text-[13px] font-semibold text-ink">
            <span className="flex items-center gap-2">{t(`av.name.${p}`)}{cfg.presenters[p] && <Badge tone="success">✓</Badge>}</span>
            <div className="flex items-center gap-2 rounded-lg border-[1.5px] border-line p-1.5">
              <span className="min-w-0 flex-1"><ChosenLook look={v.looks?.[p] ?? null} catalogue={catalogue.data} /></span>
              <Button size="sm" variant="secondary" disabled={!v.last4} onClick={() => setPicking(p)}>{t('set.av.choose')}</Button>
            </div>
          </div>
        ))}
        {!syn && !v.last4 && <p className="text-[12px] text-muted sm:col-span-2">{t('set.av.needKey')}</p>}
        {!syn && !typed && <button type="button" onClick={() => setTyped(true)} className="justify-self-start text-[12px] font-semibold text-brand hover:underline sm:col-span-2">{t('set.av.ids')}</button>}
        {(syn || typed) && (['thandi', 'sipho'] as const).map((p) => (
          <label key={p} className="grid gap-1 text-[13px] font-semibold text-ink">
            <span className="flex items-center gap-2">{t(syn ? 'set.av.synLook' : 'set.av.look', { name: t(`av.name.${p}`) })}{cfg.presenters[p] && <Badge tone="success">✓</Badge>}</span>
            <input spellCheck={false} value={looks[p] ?? ''} onChange={(e) => setLooks({ ...looks, [p]: e.target.value })} placeholder={syn ? 'avatar_id|background' : 'avatar_id|voice_id'} className={input} />
          </label>
        ))}
        <div className="sm:col-span-2"><Button type="submit" loading={save.isPending}>{t('common.save')}</Button></div>
      </form>
      <ConnectSteps open={!v.configured} steps={['cv.how.av1', 'cv.how.av2', 'cv.how.av3', 'cv.how.av4']} link={{ href: 'https://platform.heygen.com/api-keys', label: 'cv.how.avLink' }} />
      {picking && (
        <PresenterPicker key={picking} name={t(`av.name.${picking}`)} gender={picking === 'thandi' ? 'female' : 'male'} open onClose={() => setPicking(null)}
          current={v.looks?.[picking] ?? null} saving={save.isPending} onUse={(look) => save.mutate({ provider: 'heygen', [picking]: look })} />
      )}
    </Card>
  );
}

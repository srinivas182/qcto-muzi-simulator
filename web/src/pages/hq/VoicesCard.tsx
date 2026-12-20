import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AudioLines, Play, Sparkles } from 'lucide-react';
import { Badge, Button, Card, Skeleton, useToast, RevealInput } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { ConnectSteps } from './ConnectSteps';
import { intlLocale } from '@simuwork/core';

type Saved = { by: string | null; at: string | null } | null;
type Voices = {
  azure: { configured: boolean; last4: string | null; region: string; saved: Saved };
  readspeaker: { configured: boolean; last4: string | null; saved: Saved };
  voices: Record<'en' | 'af' | 'zu' | 'xh', { provider: string; female: string; male: string; ready: boolean; lexicon: string }>;
  usage: Record<'azure' | 'readspeaker', { chars: number; clips: number }>;
};
const LANGS = ['en', 'af', 'zu', 'xh'] as const;
const input = 'h-10 rounded-lg border-[1.5px] border-line bg-surface px-3 font-mono text-[14px] font-normal text-ink focus:border-brand focus:outline-none';

/**
 * HQ → Settings → Voices (Sprint W2.2): Azure Speech (English, Afrikaans, isiZulu) and ReadSpeaker (isiXhosa).
 * Keys are write-only, like the AI key. Each language can be tested, and has a pronunciation list.
 */
export function VoicesCard() {
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['settings-voices'], queryFn: () => api<{ data: Voices }>('/platform/settings/voices') });
  const [azureKey, setAzureKey] = useState('');
  const [region, setRegion] = useState<string | null>(null);
  const [rsKey, setRsKey] = useState('');
  const [lexicon, setLexicon] = useState<Partial<Record<string, string>>>({});
  const [sample, setSample] = useState<{ lang: string; url: string } | null>(null);
  const save = useMutation({
    mutationFn: (body: Record<string, unknown>) => api<{ data: Voices }>('/platform/settings/voices', { method: 'PUT', body }),
    onSuccess: (r) => { qc.setQueryData(['settings-voices'], r); setAzureKey(''); setRsKey(''); setLexicon({}); toast(t('set.v.saved')); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const test = useMutation({
    mutationFn: (lang: string) => api<{ data: { ok: boolean; url: string | null; message: string | null } }>('/platform/settings/voices/test', { method: 'POST', body: { lang } }),
    onSuccess: (r, lang) => {
      if (r.data.ok && r.data.url) setSample({ lang, url: r.data.url });
      else toast(t('set.v.fails', { message: r.data.message ?? '' }), 'error');
    },
  });
  const make = useMutation({
    mutationFn: () => api<{ data: { message: string } }>('/platform/settings/voices/make', { method: 'POST' }),
    onSuccess: (r) => toast(r.data.message),
  });
  const v = q.data?.data;
  if (!v) return <Skeleton className="mt-4 h-48 rounded-2xl" />;

  const submit = (e: FormEvent) => {
    e.preventDefault();
    const body: Record<string, unknown> = {};
    if (azureKey.trim()) body.azure_key = azureKey.trim();
    if (region !== null && region.trim() && region.trim() !== v.azure.region) body.azure_region = region.trim();
    if (rsKey.trim()) body.readspeaker_key = rsKey.trim();
    if (Object.keys(lexicon).length) body.lexicon = lexicon;
    if (Object.keys(body).length) save.mutate(body);
  };
  const since = (s: Saved) => (s?.by ? ` · ${t('set.ai.savedBy', { name: s.by, date: new Date(s.at ?? '').toLocaleDateString(intlLocale(locale)) })}` : '');

  return (
    <Card id="voices" className="mt-4 scroll-mt-24 p-5">
      <div className="flex flex-wrap items-start gap-3">
        <AudioLines className="mt-0.5 size-5 text-brand" />
        <div className="min-w-0 flex-1">
          <p className="font-semibold text-ink">{t('set.v.title')}</p>
          <p className="mt-1 text-[13px] text-muted">{t('set.v.lead')}</p>
          <p className="mt-2 text-[13px] text-ink">{t('set.v.usage', { azure: v.usage.azure.chars.toLocaleString(intlLocale(locale)), rs: v.usage.readspeaker.chars.toLocaleString(intlLocale(locale)) })}</p>
        </div>
      </div>

      <form onSubmit={submit} className="mt-4 grid gap-3 sm:grid-cols-[1fr_12rem]">
        <label className="grid gap-1 text-[13px] font-semibold text-ink">
          <span className="flex items-center gap-2">{t('set.v.azureKey')}<Badge tone={v.azure.configured ? 'success' : 'warning'}>{t(v.azure.configured ? 'set.ai.on' : 'set.ai.off')}</Badge></span>
          <RevealInput type="password" autoComplete="off" spellCheck={false} value={azureKey} onChange={(e) => setAzureKey(e.target.value)} placeholder={v.azure.last4 ? `••••${v.azure.last4}` : ''} className={input} />
          {v.azure.last4 && <span className="text-[12px] font-normal text-muted">{t('set.ai.current', { last4: v.azure.last4 })}{since(v.azure.saved)}</span>}
        </label>
        <label className="grid gap-1 text-[13px] font-semibold text-ink">{t('set.v.region')}
          <input value={region ?? v.azure.region} onChange={(e) => setRegion(e.target.value)} spellCheck={false} className={input} />
        </label>
        <label className="grid gap-1 text-[13px] font-semibold text-ink sm:col-span-2">
          <span className="flex items-center gap-2">{t('set.v.rsKey')}<Badge tone={v.readspeaker.configured ? 'success' : 'warning'}>{t(v.readspeaker.configured ? 'set.ai.on' : 'set.ai.off')}</Badge></span>
          <RevealInput type="password" autoComplete="off" spellCheck={false} value={rsKey} onChange={(e) => setRsKey(e.target.value)} placeholder={v.readspeaker.last4 ? `••••${v.readspeaker.last4}` : ''} className={input} />
          {v.readspeaker.last4 && <span className="text-[12px] font-normal text-muted">{t('set.ai.current', { last4: v.readspeaker.last4 })}{since(v.readspeaker.saved)}</span>}
        </label>

        <div className="grid gap-3 sm:col-span-2 sm:grid-cols-2">
          {LANGS.map((l) => (
            <div key={l} className="rounded-xl border border-line p-3">
              <p className="flex items-center justify-between gap-2 text-[14px] font-semibold text-ink">
                {t(`ls.lang.${l}`)}
                <Button type="button" size="sm" variant="secondary" icon={<Play className="size-4" />} disabled={!v.voices[l].ready} loading={test.isPending && test.variables === l} onClick={() => test.mutate(l)}>{t('set.v.test')}</Button>
              </p>
              <p className="mt-1 text-[12px] text-muted">{v.voices[l].provider === 'readspeaker' ? 'ReadSpeaker' : 'Azure'} · {v.voices[l].female} / {v.voices[l].male}</p>
              {sample?.lang === l && <audio className="mt-2 w-full" controls autoPlay src={sample.url} />}
              <label className="mt-2 grid gap-1 text-[12px] font-semibold text-ink">{t('set.v.lexicon')}
                <textarea rows={2} value={lexicon[l] ?? v.voices[l].lexicon} onChange={(e) => setLexicon({ ...lexicon, [l]: e.target.value })} placeholder="IMEI = I M E I"
                  className="rounded-lg border-[1.5px] border-line bg-surface px-2 py-1 font-mono text-[13px] font-normal text-ink focus:border-brand focus:outline-none" />
              </label>
            </div>
          ))}
        </div>
        <p className="text-[12px] text-muted sm:col-span-2">{t('set.v.note')}</p>
        <div className="flex flex-wrap gap-2 sm:col-span-2">
          <Button type="submit" loading={save.isPending}>{t('set.v.save')}</Button>
          <Button type="button" variant="secondary" icon={<Sparkles className="size-4" />} loading={make.isPending} disabled={!v.azure.configured && !v.readspeaker.configured} onClick={() => make.mutate()}>{t('set.v.make')}</Button>
        </div>
      </form>
      <ConnectSteps open={!v.azure.configured && !v.readspeaker.configured} steps={['cv.how.v1', 'cv.how.v2', 'cv.how.v3', 'cv.how.v4']} link={{ href: 'https://portal.azure.com', label: 'cv.how.vLink' }} />
    </Card>
  );
}

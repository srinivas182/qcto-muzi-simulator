import { useEffect, useState, type FormEvent } from 'react';
import { useLocation, useNavigate } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AudioLines, Clapperboard, CreditCard, Fingerprint, Image as ImageIcon, KeyRound, Landmark, Mail, MapPin, PlugZap, Search, ShieldCheck } from 'lucide-react';
import { Link } from 'react-router';
import { Gateways } from '../../components/billing/Gateways';
import { Badge, Button, Card, PageHeader, Skeleton, useToast, RevealInput, cx } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import type { MessageKey } from '@simuwork/core/locales/en';
import { VoicesCard } from './VoicesCard';
import { AvatarCard } from './AvatarCard';
import { EmailCard } from './EmailCard';
import { PicturesCard } from './PicturesCard';
import { AddressCard } from './AddressCard';
import { TestCodesCard } from './TestCodesCard';
import { TwoStepCard } from './TwoStepCard';
import { ConnectSteps } from './ConnectSteps';
import { intlLocale } from '@simuwork/core';

type Ai = { configured: boolean; source: 'settings' | 'env' | null; last4: string | null; model: string; saved: { by: string | null; at: string | null } | null };

/**
 * HQ → Settings (Sprint 6.5a). The AI provider key powers the coach, AI roleplay, Course Studio and batch
 * drafting. It is write-only: stored encrypted, and only its last four characters are ever shown.
 */
function AiCard() {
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
  const submit = (e: FormEvent) => {
    e.preventDefault();
    const body: { key?: string; model?: string } = {};
    if (key.trim()) body.key = key.trim();
    if (model !== null && model.trim() && model.trim() !== ai?.model) body.model = model.trim();
    if (Object.keys(body).length) save.mutate(body);
  };
  return (
    <>
      {!ai ? <Skeleton className="h-48 rounded-2xl" /> : (
        <Card id="ai" className="scroll-mt-24 p-5">
          <div className="flex flex-wrap items-start gap-3">
            <KeyRound className="mt-0.5 size-5 text-brand" />
            <div className="min-w-0 flex-1">
              <p className="flex flex-wrap items-center gap-2 font-semibold text-ink">{t('set.ai.title')}
                <Badge tone={ai.configured ? 'success' : 'warning'}>{t(ai.configured ? (ai.source === 'env' ? 'set.ai.fromEnv' : 'set.ai.on') : 'set.ai.off')}</Badge>
              </p>
              <p className="mt-1 text-[13px] text-muted">{t('set.ai.lead')}</p>
              {ai.last4 && <p className="mt-2 text-[13px] text-ink">{t('set.ai.current', { last4: ai.last4 })}{ai.saved?.by ? ` · ${t('set.ai.savedBy', { name: ai.saved.by, date: new Date(ai.saved.at ?? '').toLocaleDateString(intlLocale(locale)) })}` : ''}</p>}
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
          <ConnectSteps open={!ai.configured} steps={['cv.how.ai1', 'cv.how.ai2', 'cv.how.ai3', 'cv.how.ai4']} link={{ href: 'https://platform.claude.com/settings/keys', label: 'cv.how.aiLink' }} />
        </Card>
      )}
    </>
  );
}

type SectionId = 'ai' | 'email' | 'voices' | 'avatar' | 'pictures' | 'payments' | 'address' | 'codes' | 'two-step';
const SECTIONS: { id: SectionId; group: 'set.g.content' | 'set.g.messages' | 'set.g.payments'; title: MessageKey; icon: typeof KeyRound; words: string }[] = [
  { id: 'ai', group: 'set.g.content', title: 'set.ai.title', icon: KeyRound, words: 'ai claude anthropic key model coach studio' },
  { id: 'voices', group: 'set.g.content', title: 'set.v.title', icon: AudioLines, words: 'voice azure readspeaker speech audio isizulu isixhosa' },
  { id: 'avatar', group: 'set.g.content', title: 'set.av.title', icon: Clapperboard, words: 'presenter video heygen synthesia avatar thandi sipho' },
  { id: 'pictures', group: 'set.g.content', title: 'cv.pic.title', icon: ImageIcon, words: 'pictures photos images pixabay pexels openai classroom video slides' },
  { id: 'email', group: 'set.g.messages', title: 'set.mail.title', icon: Mail, words: 'email smtp brevo mail sender' },
  { id: 'address', group: 'set.g.messages', title: 'adr.title', icon: MapPin, words: 'address lookup openstreetmap photon geoapify locationiq maps autocomplete' },
  // OPS-1: test sign-in codes off before real learners.
  { id: 'codes', group: 'set.g.messages', title: 'set.codes.title', icon: ShieldCheck, words: 'otp one-time code sign in test codes sms whatsapp' },
  { id: 'two-step', group: 'set.g.messages', title: 'set.two.title', icon: Fingerprint, words: 'two-step two factor 2fa mfa passkey authenticator security go-live' }, // SEC-1d
  // 19 Dec 2026: South African payment gateways and the EFT bank account, with the other connections.
  { id: 'payments', group: 'set.g.payments', title: 'gw.title', icon: CreditCard, words: 'payment gateway paystack payfast peach ozow yoco eft card bank instant' },
];

/**
 * HQ → Settings (Sprint 6.5a; grouped in A6). One section at a time, chosen from a menu grouped by category with a
 * search box, so a long card never buries the others. The set-up checklist's links (#ai, #email, #voices, #avatar)
 * open their section.
 */
export default function Settings() {
  const { t } = useI18n();
  const { hash } = useLocation();
  const navigate = useNavigate();
  const [filter, setFilter] = useState('');
  const fromHash = SECTIONS.find((x) => `#${x.id}` === hash)?.id;
  const [active, setActive] = useState<SectionId>(fromHash ?? 'ai');
  useEffect(() => { if (fromHash) setActive(fromHash); }, [fromHash]);
  const f = filter.trim().toLowerCase();
  const shown = SECTIONS.filter((x) => !f || t(x.title).toLowerCase().includes(f) || x.words.includes(f));
  const open = (id: SectionId) => { setActive(id); navigate({ hash: id }, { replace: true }); };
  const groups = (['set.g.content', 'set.g.messages', 'set.g.payments'] as const).map((g) => ({ g, items: shown.filter((x) => x.group === g) })).filter((x) => x.items.length > 0);
  return (
    <div className="sw-in">
      <PageHeader title={t('set.title')} lead={t('set.lead')} />
      <div className="grid gap-5 lg:grid-cols-[15rem_1fr]">
        <nav aria-label={t('set.title')} className="lg:sticky lg:top-20 lg:self-start">
          <label className="relative mb-3 block">
            <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
            <input value={filter} onChange={(e) => setFilter(e.target.value)} placeholder={t('set.filter')} aria-label={t('set.filter')}
              className="h-10 w-full rounded-lg border-[1.5px] border-line bg-surface pl-9 pr-3 text-[14px] text-ink focus:border-brand focus:outline-none" />
          </label>
          {groups.length === 0 && <p className="px-1 text-[13px] text-muted">{t('set.noMatch')}</p>}
          {groups.map(({ g, items }) => (
            <div key={g} className="mb-3">
              <p className="mb-1 px-2 text-[12px] font-semibold text-muted">{t(g)}</p>
              <ul className="flex gap-1 overflow-x-auto lg:block">
                {items.map((x) => (
                  <li key={x.id} className="shrink-0">
                    <button type="button" onClick={() => open(x.id)} aria-current={active === x.id ? 'page' : undefined}
                      className={cx('flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-left text-[14px] font-semibold transition',
                        active === x.id ? 'bg-brand-soft text-brand' : 'text-ink hover:bg-surface-2')}>
                      <x.icon className="size-4 shrink-0" /><span className="lg:whitespace-normal whitespace-nowrap">{t(x.title)}</span>
                    </button>
                  </li>
                ))}
              </ul>
            </div>
          ))}
        </nav>
        <div className="min-w-0 [&>*:first-child]:mt-0">
          {active === 'ai' && <AiCard />}
          {active === 'email' && <EmailCard />}
          {active === 'payments' && (
            <div className="space-y-6">
              <Gateways />
              <Card className="flex max-w-4xl flex-wrap items-center justify-between gap-3 p-5">
                <span className="flex items-start gap-3"><Landmark className="mt-0.5 size-5 text-muted" aria-hidden />
                  <span><span className="block text-[15px] font-semibold text-ink">{t('bill.eft')}</span><span className="block text-[13px] text-muted">{t('set.pay.eftHint')}</span></span>
                </span>
                <Link to="/hq/billing#settings" className="text-[14px] font-semibold text-brand underline">{t('set.pay.eftOpen')}</Link>
              </Card>
            </div>
          )}
          {active === 'voices' && <VoicesCard />}
          {active === 'avatar' && <AvatarCard />}
          {active === 'pictures' && <PicturesCard />}
          {active === 'address' && <AddressCard />}
          {active === 'codes' && <TestCodesCard />}
          {active === 'two-step' && <TwoStepCard />}
        </div>
      </div>
    </div>
  );
}

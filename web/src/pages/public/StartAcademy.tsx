import { useEffect, useMemo, useState } from 'react';
import { useParams } from 'react-router';
import { useMutation, useQuery } from '@tanstack/react-query';
import { Building2, Check, CheckCircle2, Clock, Mail, Plus, Trash2 } from 'lucide-react';
import { formatZar } from '@simuwork/core';
import type { MessageKey } from '@simuwork/core/locales/en';
import { Button, Card, cx, Field, inputClass, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Band = { from_seats: number; unit_price_cents: number };
type Offer = {
  open: boolean; centre_year_cents: number | null; vat_rate: number; includes: string[]; renews_on: string; platform_domain: string; trial_days: number; trial_programmes: number;
  bundles: { kind: string; size: number; cents: number }[];
  programmes: { code: string; title: string; min_seats: number | null; prices: Band[] }[];
  link: { email: string; name: string | null; academy: string | null } | null;
  checks?: boolean; test_codes?: boolean; brand_name?: string; home_url?: string;
};
type Line = { type: string; description: string; amount_cents: number; centre: string | null };
type Quote = { lines: Line[]; subtotal_cents: number; vat_cents: number; total_cents: number; vat_rate: number; months: number; renews_on: string };
type Centre = { ref: string; name: string; town: string };
type Done = { status: 'approved' | 'pending'; academy_url: string | null; email: string; trial: boolean; trial_ends_on: string | null };

const STEPS = ['academy', 'centres', 'seats', 'review'] as const;
type Step = (typeof STEPS)[number];
const PROVINCES = ['Eastern Cape', 'Free State', 'Gauteng', 'KwaZulu-Natal', 'Limpopo', 'Mpumalanga', 'North West', 'Northern Cape', 'Western Cape'];
const CIPC = /^\d{4}\/\d{6}\/\d{2}$/;
const ACC = /^[A-Za-z0-9][A-Za-z0-9 /.-]{3,39}$/;
const VAT = /^4\d{9}$/;
const MOBILE = /^(?:\+?27|0)[6-8]\d{8}$/;
const slugify = (s: string) => s.toLowerCase().normalize('NFKD').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40);
let refs = 0;
const newCentre = (): Centre => ({ ref: `c${++refs}`, name: '', town: '' });

/**
 * CP-3: "Set up your academy". Opened from HQ's link (/start/<token>, created at once) or the public sign-up
 * (/start, HQ approves). Academy → centres → programmes and seats per centre → what you get and the full price.
 * The admin then signs in from the invitation email and pays the one invoice; payment opens everything.
 */
export default function StartAcademy() {
  const { token } = useParams();
  const { t, needStaff } = useI18n();
  const toast = useToast();
  useEffect(() => { needStaff(); }, [needStaff]);
  const offer = useQuery({ queryKey: ['signup-offer', token ?? ''], retry: false, queryFn: async () => (await api<{ data: Offer }>(token ? `/signup/link/${token}` : '/signup/offer')).data });

  const [step, setStep] = useState<Step>('academy');
  const [academy, setAcademy] = useState({ name: '', slug: '', registration_number: '', accreditation_number: '', vat_number: '' });
  const [address, setAddress] = useState({ line1: '', line2: '', city: '', province: '', postal_code: '' });
  const [codes, setCodes] = useState({ email_code: '', phone_code: '', password: '', password_confirmation: '' });
  const [slugTouched, setSlugTouched] = useState(false);
  const [person, setPerson] = useState({ name: '', email: '', phone: '' });
  const [centres, setCentres] = useState<Centre[]>(() => [newCentre()]);
  const [seats, setSeats] = useState<Record<string, Record<string, string>>>({});
  const [bundles, setBundles] = useState<Record<string, boolean>>({});
  const [consents, setConsents] = useState({ terms: false, popia_processing: false });
  const [payment, setPayment] = useState<'trial' | 'pay' | null>(null); // CP-5: free trial by default when HQ offers one
  const [done, setDone] = useState<Done | null>(null);

  useEffect(() => {
    const l = offer.data?.link;
    if (l) {
      setPerson((p) => ({ ...p, email: l.email, name: p.name || (l.name ?? '') }));
      if (l.academy) setAcademy((a) => (a.name ? a : { ...a, name: l.academy!, slug: slugify(l.academy!) }));
    }
  }, [offer.data?.link]);

  const pay: 'trial' | 'pay' = payment ?? ((offer.data?.trial_days ?? 0) > 0 ? 'trial' : 'pay');
  const cart = useMemo(() => [
    ...centres.flatMap((c) => Object.entries(seats[c.ref] ?? {}).filter(([, n]) => Number(n) > 0).map(([programme, n]) => ({ type: 'seats', centre: c.ref, programme, seats: Number(n) }))),
    ...(pay === 'trial' ? [] : Object.entries(bundles).filter(([, on]) => on).map(([kind]) => ({ type: 'bundle', kind }))),
  ], [centres, seats, bundles, pay]);
  const body = { centres: centres.map((c) => ({ ref: c.ref, name: c.name.trim(), town: c.town.trim() || null })), cart };
  const quote = useQuery({
    queryKey: ['signup-quote', JSON.stringify(body)], enabled: step === 'review', retry: false,
    queryFn: async () => (await api<{ data: Quote }>('/signup/quote', { method: 'POST', body })).data,
  });
  const sendCodes = useMutation({
    mutationFn: async () => (await api<{ data: { sent: string[]; test: boolean } }>('/signup/codes', { method: 'POST', body: { email: token ? null : person.email, phone: person.phone } })).data,
    onSuccess: () => toast(t('onb.codesSent')),
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const submit = useMutation({
    mutationFn: async () => (await api<{ data: Done }>(token ? `/signup/link/${token}` : '/signup', { method: 'POST', body: {
      ...body, academy: { ...academy, slug: academy.slug || slugify(academy.name), vat_number: academy.vat_number || null, address: { ...address, line2: address.line2 || null } },
      name: person.name, email: token ? null : person.email, phone: person.phone, ...codes, email_code: token ? null : codes.email_code, consents, payment: pay,
    } })).data,
    onSuccess: (d) => setDone(d),
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });

  if (offer.isError || offer.data?.open === false) return <Shell><Card className="p-8 text-center text-[15px] text-muted">{t(offer.isError ? 'onb.gone' : 'onb.closed')}</Card></Shell>;
  if (!offer.data) return <Shell><Skeleton className="h-96 rounded-2xl" /></Shell>;
  const o = offer.data;
  if (done) return <Shell offer={o}><Finished done={done} /></Shell>;

  const checks = o.checks ?? true;
  const regBad = checks && academy.registration_number !== '' && !CIPC.test(academy.registration_number.trim());
  const accBad = checks && academy.accreditation_number !== '' && !ACC.test(academy.accreditation_number.trim());
  const vatBad = academy.vat_number !== '' && !VAT.test(academy.vat_number.trim());
  const postalBad = address.postal_code !== '' && !/^\d{4}$/.test(address.postal_code);
  const mobileOk = MOBILE.test(person.phone.replace(/[\s-]/g, ''));
  const emailOk = token ? true : /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(person.email.trim());
  const pwMismatch = codes.password_confirmation !== '' && codes.password !== codes.password_confirmation;
  const okAcademy = academy.name.trim().length >= 2 && person.name.trim().length >= 2 && emailOk && mobileOk && !regBad && !accBad && !vatBad
    && address.line1.trim().length >= 3 && address.city.trim().length >= 2 && address.province !== '' && /^\d{4}$/.test(address.postal_code)
    && (!!token || codes.email_code.trim().length >= 4) && codes.phone_code.trim().length >= 4 && codes.password.length >= 10 && codes.password === codes.password_confirmation;
  const minFor = (code: string) => o.programmes.find((p) => p.code === code)?.min_seats ?? 1;
  const belowMin = cart.some((i) => i.type === 'seats' && (i as { seats: number }).seats < minFor((i as { programme: string }).programme));
  const okCentres = centres.length > 0 && centres.every((c) => c.name.trim().length >= 2);
  const okSeats = cart.some((i) => i.type === 'seats');
  const trialProgrammes = new Set(cart.filter((i) => i.type === 'seats').map((i) => (i as { programme: string }).programme)).size;
  const tooMany = pay === 'trial' && trialProgrammes > o.trial_programmes;
  const can: Record<Step, boolean> = { academy: true, centres: okAcademy, seats: okAcademy && okCentres, review: okAcademy && okCentres && okSeats && !belowMin && !tooMany };
  const chosen = new Set(cart.filter((i) => i.type === 'seats').map((i) => (i as { programme: string }).programme));
  const at = STEPS.indexOf(step);
  const next = STEPS[at + 1];

  return (
    <Shell offer={o}>
      <h1 className="text-[28px] font-bold tracking-tight text-ink">{t('onb.title')}</h1>
      <p className="mt-1 max-w-prose text-[15px] text-muted">{t('onb.lead')}</p>
      <ul className="mt-3 flex flex-wrap gap-x-6 gap-y-1.5 text-[13px] text-ink">
        {o.trial_days > 0 && <li className="flex items-center gap-1.5"><Check className="size-4 text-[#0B7A5C] dark:text-[#5FD3B1]" aria-hidden />{t('onb.why1', { n: o.trial_days })}</li>}
        <li className="flex items-center gap-1.5"><Check className="size-4 text-[#0B7A5C] dark:text-[#5FD3B1]" aria-hidden />{t('onb.why2')}</li>
        <li className="flex items-center gap-1.5"><Check className="size-4 text-[#0B7A5C] dark:text-[#5FD3B1]" aria-hidden />{t('onb.why3')}</li>
      </ul>
      <ol className="mt-6 flex flex-wrap gap-2" aria-label={t('onb.steps')}>
        {STEPS.map((s, i) => (
          <li key={s}>
            <button type="button" disabled={!can[s]} aria-current={s === step ? 'step' : undefined} onClick={() => setStep(s)}
              className={cx('flex h-9 items-center gap-2 rounded-full px-3 text-[13px] font-semibold transition disabled:opacity-40', s === step ? 'bg-ink text-surface' : i < at ? 'bg-surface-2 text-ink' : 'text-muted')}>
              <span className="tabular-nums">{i + 1}</span>{t(`onb.step.${s}` as MessageKey)}
            </button>
          </li>
        ))}
      </ol>

      <Card className="mt-4 p-5 sm:p-6">
        {step === 'academy' && (
          <div className="space-y-6">
            <div className="grid gap-4 sm:grid-cols-2">
              <Field label={t('onb.academyName')} value={academy.name} onChange={(e) => setAcademy({ ...academy, name: e.target.value, slug: slugTouched ? academy.slug : slugify(e.target.value) })} />
              <Field label={t('onb.address')} hint={`${academy.slug || slugify(academy.name) || 'your-academy'}.${o.platform_domain}`} value={academy.slug} onChange={(e) => { setSlugTouched(true); setAcademy({ ...academy, slug: slugify(e.target.value) }); }} />
              <Field label={t('onb.registration')} placeholder={t('onb.regHint')} error={regBad ? t('onb.badReg') : undefined} value={academy.registration_number} onChange={(e) => setAcademy({ ...academy, registration_number: e.target.value })} />
              <Field label={t('onb.accreditation')} placeholder={t('onb.accHint')} error={accBad ? t('onb.badAcc') : undefined} value={academy.accreditation_number} onChange={(e) => setAcademy({ ...academy, accreditation_number: e.target.value })} />
              <Field label={t('onb.vatNumber')} placeholder={t('onb.vatHint')} inputMode="numeric" error={vatBad ? t('onb.badVat') : undefined} value={academy.vat_number} onChange={(e) => setAcademy({ ...academy, vat_number: e.target.value.replace(/\D/g, '').slice(0, 10) })} />
            </div>
            <fieldset>
              <legend className="mb-2 text-[14px] font-bold text-ink">{t('onb.billing')}</legend>
              <div className="grid gap-4 sm:grid-cols-2">
                <Field label={t('onb.line1')} autoComplete="street-address" value={address.line1} onChange={(e) => setAddress({ ...address, line1: e.target.value })} />
                <Field label={t('onb.line2')} value={address.line2} onChange={(e) => setAddress({ ...address, line2: e.target.value })} />
                <Field label={t('onb.city')} autoComplete="address-level2" value={address.city} onChange={(e) => setAddress({ ...address, city: e.target.value })} />
                <label className="block text-[13px] font-semibold text-ink">{t('onb.province')}
                  <select className={cx(inputClass, 'mt-1.5')} value={address.province} onChange={(e) => setAddress({ ...address, province: e.target.value })}>
                    <option value="" />{PROVINCES.map((pr) => <option key={pr}>{pr}</option>)}
                  </select>
                </label>
                <Field label={t('onb.postal')} inputMode="numeric" autoComplete="postal-code" error={postalBad ? t('onb.badPostal') : undefined} value={address.postal_code} onChange={(e) => setAddress({ ...address, postal_code: e.target.value.replace(/\D/g, '').slice(0, 4) })} />
              </div>
            </fieldset>
            <fieldset>
              <legend className="mb-2 text-[14px] font-bold text-ink">{t('onb.you')}</legend>
              <div className="grid gap-4 sm:grid-cols-2">
                <Field label={t('onb.adminName')} autoComplete="name" value={person.name} onChange={(e) => setPerson({ ...person, name: e.target.value })} />
                <Field label={t('onb.email')} type="email" autoComplete="email" readOnly={!!token} value={person.email} onChange={(e) => setPerson({ ...person, email: e.target.value })} />
                <Field label={t('onb.mobile')} type="tel" autoComplete="tel" placeholder={t('onb.mobileHint')} value={person.phone} onChange={(e) => setPerson({ ...person, phone: e.target.value })} />
                <div className="flex items-end">
                  <Button variant="secondary" icon={<Mail className="size-4" />} loading={sendCodes.isPending} disabled={!emailOk || !mobileOk} onClick={() => sendCodes.mutate()}>{t(sendCodes.isSuccess ? 'onb.resend' : 'onb.sendCodes')}</Button>
                </div>
                {!token && <Field label={t('onb.emailCode')} inputMode="numeric" autoComplete="one-time-code" placeholder={o.test_codes ? '123456' : undefined} value={codes.email_code} onChange={(e) => setCodes({ ...codes, email_code: e.target.value.replace(/\D/g, '').slice(0, 8) })} />}
                <Field label={t('onb.phoneCode')} inputMode="numeric" autoComplete="one-time-code" placeholder={o.test_codes ? '123456' : undefined} value={codes.phone_code} onChange={(e) => setCodes({ ...codes, phone_code: e.target.value.replace(/\D/g, '').slice(0, 8) })} />
                {o.test_codes && <p className="text-[12px] text-muted sm:col-span-2">{t('onb.testCodes')}</p>}
                <Field label={t('onb.password')} type="password" autoComplete="new-password" value={codes.password} onChange={(e) => setCodes({ ...codes, password: e.target.value })} />
                <Field label={t('onb.password2')} type="password" autoComplete="new-password" error={pwMismatch ? t('onb.passwordMismatch') : undefined} value={codes.password_confirmation} onChange={(e) => setCodes({ ...codes, password_confirmation: e.target.value })} />
              </div>
            </fieldset>
          </div>
        )}

        {step === 'centres' && (
          <div>
            <p className="text-[14px] text-muted">{t('onb.centresLead')}</p>
            <ul className="mt-3 space-y-3">
              {centres.map((c, i) => (
                <li key={c.ref} className="grid grid-cols-[1fr_1fr_auto] items-end gap-2">
                  <Field label={t('onb.centreName', { n: i + 1 })} value={c.name} onChange={(e) => setCentres(centres.map((x) => (x.ref === c.ref ? { ...x, name: e.target.value } : x)))} />
                  <Field label={t('onb.town')} value={c.town} onChange={(e) => setCentres(centres.map((x) => (x.ref === c.ref ? { ...x, town: e.target.value } : x)))} />
                  <Button variant="ghost" aria-label={t('onb.removeCentre')} disabled={centres.length === 1} icon={<Trash2 className="size-4" />} onClick={() => setCentres(centres.filter((x) => x.ref !== c.ref))} />
                </li>
              ))}
            </ul>
            <div className="mt-3 flex flex-wrap items-center justify-between gap-2">
              <Button variant="ghost" icon={<Plus className="size-4" />} disabled={centres.length >= 50} onClick={() => setCentres([...centres, newCentre()])}>{t('onb.addCentre')}</Button>
              {o.centre_year_cents != null && <span className="text-[13px] font-semibold text-ink tabular-nums">{t('onb.centresCost', { n: centres.length, price: formatZar(o.centre_year_cents) })}</span>}
            </div>
          </div>
        )}

        {step === 'seats' && (
          <div className="space-y-6">
            {o.trial_days > 0 && (
              <fieldset className="grid gap-2 sm:grid-cols-2">
                <legend className="mb-1 text-[15px] font-bold text-ink">{t('onb.howStart')}</legend>
                <label className={cx('flex items-start gap-2 rounded-xl border p-3 text-[13px]', pay === 'trial' ? 'border-ink' : 'border-line')}>
                  <input type="radio" name="pay-seats" className="mt-0.5 size-4" checked={pay === 'trial'} onChange={() => setPayment('trial')} />
                  <span><span className="block font-semibold text-ink">{t('onb.trial', { n: o.trial_days })}</span><span className="text-muted">{t('onb.trialHint', { n: o.trial_programmes })}</span></span>
                </label>
                <label className={cx('flex items-start gap-2 rounded-xl border p-3 text-[13px]', pay === 'pay' ? 'border-ink' : 'border-line')}>
                  <input type="radio" name="pay-seats" className="mt-0.5 size-4" checked={pay === 'pay'} onChange={() => setPayment('pay')} />
                  <span><span className="block font-semibold text-ink">{t('onb.payNow')}</span><span className="text-muted">{t('onb.payNowHint')}</span></span>
                </label>
              </fieldset>
            )}
            <p className="text-[14px] text-muted">{t('onb.seatsLead')}</p>
            {pay === 'trial' && <p role="status" className={cx('text-[13px] font-semibold', tooMany ? 'text-[#B42328] dark:text-[#FF9A9E]' : 'text-ink')}>{t('onb.trialCount', { n: chosen.size, max: o.trial_programmes })}</p>}
            {centres.map((c) => (
              <section key={c.ref} aria-label={c.name}>
                <h3 className="flex items-center gap-2 text-[15px] font-bold text-ink"><Building2 className="size-4 text-muted" aria-hidden />{c.name}</h3>
                <ul className="mt-2 divide-y divide-line">
                  {o.programmes.filter((p) => p.prices.length > 0).map((p) => {
                    const v = seats[c.ref]?.[p.code] ?? '';
                    const n = Number(v);
                    const low = v !== '' && n > 0 && n < (p.min_seats ?? 1);
                    const locked = pay === 'trial' && !chosen.has(p.code) && chosen.size >= o.trial_programmes;
                    return (
                      <li key={p.code} className="flex flex-wrap items-center justify-between gap-3 py-2">
                        <span className="text-[14px] text-ink">{p.title}<span className="block text-[12px] text-muted">{locked ? t('onb.trialFull') : t('onb.from', { price: formatZar(Math.min(...p.prices.map((b) => b.unit_price_cents))), n: p.min_seats ?? 1 })}</span></span>
                        <Field label={t('onb.seats')} inputMode="numeric" className="w-28" disabled={locked} error={low ? t('onb.belowMin', { n: p.min_seats ?? 1 }) : undefined} value={v}
                          onChange={(e) => setSeats({ ...seats, [c.ref]: { ...seats[c.ref], [p.code]: e.target.value.replace(/\D/g, '').slice(0, 5) } })} />
                      </li>
                    );
                  })}
                </ul>
              </section>
            ))}
          </div>
        )}

        {step === 'review' && (
          <div className="grid gap-6 lg:grid-cols-[1fr_1.3fr]">
            <div>
              <h3 className="text-[15px] font-bold text-ink">{t('onb.youGet')}</h3>
              <ul className="mt-2 space-y-1.5 text-[13px] text-muted">{o.includes.map((i) => <li key={i} className="flex gap-2"><Check className="mt-0.5 size-3.5 shrink-0 text-[#0B7A5C] dark:text-[#5FD3B1]" aria-hidden />{i}</li>)}</ul>
              {pay === 'pay' && o.bundles.some((b) => b.cents > 0) && <>
                <h3 className="mt-5 text-[15px] font-bold text-ink">{t('onb.bundles')}</h3>
                {o.bundles.filter((b) => b.cents > 0).map((b) => (
                  <label key={b.kind} className="mt-2 flex items-center gap-2 text-[13px] text-ink">
                    <input type="checkbox" className="size-4" checked={!!bundles[b.kind]} onChange={(e) => setBundles({ ...bundles, [b.kind]: e.target.checked })} />
                    {t(`onb.bundle.${b.kind}` as MessageKey)}: {b.size.toLocaleString('en-ZA')} · {formatZar(b.cents)}
                  </label>
                ))}
              </>}
            </div>
            <div>
              {o.trial_days > 0 && (
                <fieldset className="mb-4 space-y-2">
                  <legend className="mb-1 text-[15px] font-bold text-ink">{t('onb.howStart')}</legend>
                  <label className={cx('flex items-start gap-2 rounded-xl border p-3 text-[13px]', pay === 'trial' ? 'border-ink' : 'border-line')}>
                    <input type="radio" name="pay" className="mt-0.5 size-4" checked={pay === 'trial'} onChange={() => setPayment('trial')} />
                    <span><span className="block font-semibold text-ink">{t('onb.trial', { n: o.trial_days })}</span><span className="text-muted">{t('onb.trialHint', { n: o.trial_programmes })}</span></span>
                  </label>
                  <label className={cx('flex items-start gap-2 rounded-xl border p-3 text-[13px]', pay === 'pay' ? 'border-ink' : 'border-line')}>
                    <input type="radio" name="pay" className="mt-0.5 size-4" checked={pay === 'pay'} onChange={() => setPayment('pay')} />
                    <span><span className="block font-semibold text-ink">{t('onb.payNow')}</span><span className="text-muted">{t('onb.payNowHint')}</span></span>
                  </label>
                  {tooMany && <p role="alert" className="text-[13px] text-[#B42328] dark:text-[#FF9A9E]">{t('onb.tooMany', { n: o.trial_programmes })}</p>}
                </fieldset>
              )}
              {pay === 'trial' && <p className="mb-2 text-[13px] font-semibold text-ink">{t('onb.trialPrice')}</p>}
              {quote.isError ? (pay === 'trial' ? null : <p className="text-[14px] text-[#B42328] dark:text-[#FF9A9E]" role="alert">{quote.error instanceof ApiError ? Object.values(quote.error.errors)[0]?.[0] ?? quote.error.message : t('common.error')}</p>)
                : !quote.data ? <Skeleton className="h-48 rounded-xl" /> : <QuoteTable q={quote.data} />}
              <label className="mt-4 flex items-start gap-2 text-[13px] text-ink"><input type="checkbox" className="mt-0.5 size-4" checked={consents.terms} onChange={(e) => setConsents({ ...consents, terms: e.target.checked })} />{t('onb.terms')}</label>
              <label className="mt-2 flex items-start gap-2 text-[13px] text-ink"><input type="checkbox" className="mt-0.5 size-4" checked={consents.popia_processing} onChange={(e) => setConsents({ ...consents, popia_processing: e.target.checked })} />{t('onb.popia')}</label>
            </div>
          </div>
        )}

        <div className="mt-6 flex justify-between gap-2">
          {at > 0 ? <Button variant="ghost" onClick={() => setStep(STEPS[at - 1]!)}>{t('onb.back')}</Button> : <span />}
          {next ? <Button disabled={!can[next]} onClick={() => setStep(next)}>{t('onb.next')}</Button>
            : <Button loading={submit.isPending} disabled={(pay === 'pay' && !quote.data) || tooMany || !consents.terms || !consents.popia_processing} onClick={() => submit.mutate()}>{t(pay === 'trial' ? 'onb.startTrial' : 'onb.create')}</Button>}
        </div>
      </Card>
    </Shell>
  );
}

function QuoteTable({ q }: { q: Quote }) {
  const { t } = useI18n();
  return (
    <div aria-label={t('onb.price')}>
      <table className="w-full text-[13px]">
        <tbody>
          {q.lines.map((l, i) => <tr key={i} className="border-b border-line"><td className="py-1.5 pr-3 text-ink">{l.description}</td><td className="py-1.5 text-right tabular-nums text-ink">{formatZar(l.amount_cents)}</td></tr>)}
          <tr><td className="pt-2 text-muted">{t('onb.subtotal')}</td><td className="pt-2 text-right tabular-nums">{formatZar(q.subtotal_cents)}</td></tr>
          <tr><td className="text-muted">{t('onb.vat', { rate: q.vat_rate })}</td><td className="text-right tabular-nums">{formatZar(q.vat_cents)}</td></tr>
          <tr><td className="pt-1 text-[15px] font-bold text-ink">{t('onb.total')}</td><td className="pt-1 text-right text-[15px] font-bold tabular-nums text-ink">{formatZar(q.total_cents)}</td></tr>
        </tbody>
      </table>
      <p className="mt-2 text-[12px] text-muted">{t('onb.renews', { date: new Date(q.renews_on).toLocaleDateString('en-ZA', { day: 'numeric', month: 'long', year: 'numeric' }) })}</p>
    </div>
  );
}

function Finished({ done }: { done: Done }) {
  const { t } = useI18n();
  const ready = done.status === 'approved';
  const Icon = ready ? CheckCircle2 : Clock;
  return (
    <Card className="p-8 text-center">
      <Icon className={cx('mx-auto size-10', ready ? 'text-[#0B7A5C] dark:text-[#5FD3B1]' : 'text-muted')} aria-hidden />
      <h1 className="mt-3 text-[22px] font-bold text-ink">{t(ready ? 'onb.readyTitle' : 'onb.pendingTitle')}</h1>
      <p className="mx-auto mt-2 max-w-prose text-[15px] text-muted">{t(!ready ? 'onb.pendingBody' : done.trial ? 'onb.trialBody' : 'onb.readyBody', { email: done.email, date: done.trial_ends_on ? new Date(done.trial_ends_on).toLocaleDateString('en-ZA', { day: 'numeric', month: 'long', year: 'numeric' }) : '' })}</p>
      {ready && done.academy_url && <p className="mt-3 text-[14px] font-semibold text-ink">{done.academy_url.replace('https://', '')}</p>}
    </Card>
  );
}

function Shell({ children, offer }: { children: React.ReactNode; offer?: Offer }) {
  const { t } = useI18n();
  const name = offer?.brand_name ?? '';
  const initials = name.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0]?.toUpperCase()).join('') || 'S';
  return (
    <div className="flex min-h-screen flex-col">
      <header className="border-b border-line bg-surface">
        <div className="mx-auto flex w-full max-w-5xl items-center justify-between gap-3 px-4 py-3">
          <a href={offer?.home_url ?? '/'} className="flex items-center gap-2.5 text-[16px] font-bold text-ink">
            <span aria-hidden className="flex size-9 items-center justify-center rounded-xl bg-brand text-[14px] font-bold text-white">{initials}</span>{name}
          </a>
          <a href="/login" className="text-[14px] font-semibold text-brand hover:underline">{t('onb.signIn')}</a>
        </div>
      </header>
      <main className="mx-auto w-full max-w-5xl flex-1 px-4 py-8">{children}</main>
    </div>
  );
}

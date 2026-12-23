import { useEffect, useMemo, useState } from 'react';
import { useParams } from 'react-router';
import { useMutation, useQuery } from '@tanstack/react-query';
import { Building2, Check, CheckCircle2, Clock, Mail, Plus, Trash2 } from 'lucide-react';
import { formatZar } from '@simuwork/core';
import type { MessageKey } from '@simuwork/core/locales/en';
import { Button, Card, cx, Field, inputClass, Skeleton, useToast } from '../../components/ui';
import { AddressInput } from '../../components/AddressInput';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { PhoneInput, phoneOk } from '../../components/PhoneInput';
import { defaultChoice, WebsiteDesignStep, type WebsiteChoice } from './WebsiteDesignStep';

type Band = { from_seats: number; unit_price_cents: number };
type Offer = {
  open: boolean; centre_year_cents: number | null; vat_rate: number; includes: string[]; renews_on: string; platform_domain: string; trial_days: number; trial_programmes: number;
  bundles: { kind: string; size: number; cents: number }[];
  programmes: { code: string; title: string; min_seats: number | null; prices: Band[] }[];
  link: { email: string; name: string | null; academy: string | null } | null;
  checks?: boolean; test_codes?: boolean; brand_name?: string; home_url?: string; address_lookup?: boolean;
};
type Line = { type: string; description: string; amount_cents: number; centre: string | null };
type Quote = { lines: Line[]; subtotal_cents: number; vat_cents: number; total_cents: number; vat_rate: number; months: number; renews_on: string };
type Centre = { ref: string; name: string; town: string };
type Done = { status: 'approved' | 'pending'; academy_url: string | null; email: string; trial: boolean; trial_ends_on: string | null };

const STEPS = ['academy', 'centres', 'seats', 'website', 'review'] as const; // WT-2: choose the website design before the price
type Step = (typeof STEPS)[number];
const PROVINCES = ['Eastern Cape', 'Free State', 'Gauteng', 'KwaZulu-Natal', 'Limpopo', 'Mpumalanga', 'North West', 'Northern Cape', 'Western Cape'];
const CIPC = /^\d{4}\/\d{6}\/\d{2}$/;
const ACC = /^[A-Za-z0-9][A-Za-z0-9 /.-]{3,39}$/;
const VAT = /^4\d{9}$/;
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
  const [fieldErrors, setFieldErrors] = useState<ApiError | null>(null);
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
  const [website, setWebsite] = useState<WebsiteChoice | null>(null); // WT-2: null until the academy picks; the recommended design otherwise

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
      name: person.name, email: token ? null : person.email, phone: person.phone, ...codes, email_code: token ? null : codes.email_code, consents, payment: pay, website: site,
    } })).data,
    onSuccess: (d) => setDone(d),
    onError: (e) => {
      toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error');
      // OB-8: a wrong or expired code (or a detail from the first step) takes the person back to that step, with the
      // message under the exact field, so it is clear which code it was.
      if (e instanceof ApiError && Object.keys(e.errors).some((k) => ['email_code', 'phone_code', 'email', 'phone', 'name', 'password'].includes(k) || k.startsWith('academy.'))) {
        setFieldErrors(e);
        setStep('academy');
      }
    },
  });

  if (offer.isError || offer.data?.open === false) return <Shell><Card className="p-8 text-center text-[15px] text-muted">{t(offer.isError ? 'onb.gone' : 'onb.closed')}</Card></Shell>;
  if (!offer.data) return <Shell><Skeleton className="h-96 rounded-2xl" /></Shell>;
  const o = offer.data;
  if (done) return <Shell offer={o} aside={<DoneSteps />}><Finished done={done} /></Shell>;

  const checks = o.checks ?? true;
  const regBad = checks && academy.registration_number !== '' && !CIPC.test(academy.registration_number.trim());
  const accBad = checks && academy.accreditation_number !== '' && !ACC.test(academy.accreditation_number.trim());
  const vatBad = academy.vat_number !== '' && !VAT.test(academy.vat_number.trim());
  const postalBad = address.postal_code !== '' && !/^\d{4}$/.test(address.postal_code);
  const mobileOk = phoneOk(person.phone);
  const emailOk = token ? true : /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(person.email.trim());
  const pwMismatch = codes.password_confirmation !== '' && codes.password !== codes.password_confirmation;
  const mobileBad = person.phone.trim() !== '' && !mobileOk;
  const emailBad = !token && person.email.trim() !== '' && !emailOk;
  // What still stops Next on step 1, by the field's own label, so nobody is left with a grey button and no reason.
  const missing = [
    academy.name.trim().length < 2 && t('onb.academyName'), address.line1.trim().length < 3 && t('onb.line1'), address.city.trim().length < 2 && t('onb.city'),
    address.province === '' && t('onb.province'), !/^\d{4}$/.test(address.postal_code) && t('onb.postal'), person.name.trim().length < 2 && t('onb.adminName'),
    !emailOk && t('onb.email'), !mobileOk && t('onb.mobile'), !token && codes.email_code.trim().length < 4 && t('onb.emailCode'), codes.phone_code.trim().length < 4 && t('onb.phoneCode'),
    (codes.password.length < 10 || codes.password !== codes.password_confirmation) && t('onb.password'), (regBad || accBad || vatBad) && t('onb.fixFormats'),
  ].filter(Boolean) as string[];
  const okAcademy = academy.name.trim().length >= 2 && person.name.trim().length >= 2 && emailOk && mobileOk && !regBad && !accBad && !vatBad
    && address.line1.trim().length >= 3 && address.city.trim().length >= 2 && address.province !== '' && /^\d{4}$/.test(address.postal_code)
    && (!!token || codes.email_code.trim().length >= 4) && codes.phone_code.trim().length >= 4 && codes.password.length >= 10 && codes.password === codes.password_confirmation;
  const minFor = (code: string) => o.programmes.find((p) => p.code === code)?.min_seats ?? 1;
  const belowMin = cart.some((i) => i.type === 'seats' && (i as { seats: number }).seats < minFor((i as { programme: string }).programme));
  const okCentres = centres.length > 0 && centres.every((c) => c.name.trim().length >= 2);
  const okSeats = cart.some((i) => i.type === 'seats');
  const trialProgrammes = new Set(cart.filter((i) => i.type === 'seats').map((i) => (i as { programme: string }).programme)).size;
  const tooMany = pay === 'trial' && trialProgrammes > o.trial_programmes;
  const ready = okAcademy && okCentres && okSeats && !belowMin && !tooMany;
  const can: Record<Step, boolean> = { academy: true, centres: okAcademy, seats: okAcademy && okCentres, website: ready, review: ready };
  const chosen = new Set(cart.filter((i) => i.type === 'seats').map((i) => (i as { programme: string }).programme));
  const site = website ?? defaultChoice([...chosen]);
  const at = STEPS.indexOf(step);
  const next = STEPS[at + 1];

  const aside = (
    <>
      <ol className="mt-10 space-y-1" aria-label={t('onb.steps')}>
        {STEPS.map((s, i) => {
          const current = s === step;
          const doneStep = i < at;
          return (
            <li key={s}>
              <button type="button" disabled={!can[s]} aria-current={current ? 'step' : undefined} onClick={() => setStep(s)}
                className={cx('group flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left transition disabled:cursor-not-allowed', current ? 'bg-white/10' : 'hover:bg-white/5')}>
                <span className={cx('flex size-8 shrink-0 items-center justify-center rounded-full text-[13px] font-bold tabular-nums',
                  current ? 'bg-[#C9A24B] text-[#0D1230]' : doneStep ? 'bg-white/15 text-white' : 'border border-white/25 text-white/60')}>
                  {doneStep ? <Check className="size-4" aria-hidden /> : i + 1}
                </span>
                <span className={cx('text-[14px] font-semibold', current ? 'text-white' : doneStep ? 'text-white/85' : 'text-white/55')}>{t(`onb.step.${s}` as MessageKey)}</span>
              </button>
            </li>
          );
        })}
      </ol>
      <ul className="mt-10 space-y-3 border-t border-white/10 pt-8 text-[14px] text-white/80">
        {o.trial_days > 0 && <li className="flex gap-3"><Check className="mt-0.5 size-4 shrink-0 text-[#C9A24B]" aria-hidden />{t('onb.why1', { n: o.trial_days })}</li>}
        <li className="flex gap-3"><Check className="mt-0.5 size-4 shrink-0 text-[#C9A24B]" aria-hidden />{t('onb.why2')}</li>
        <li className="flex gap-3"><Check className="mt-0.5 size-4 shrink-0 text-[#C9A24B]" aria-hidden />{t('onb.why3')}</li>
      </ul>
    </>
  );

  return (
    <Shell offer={o} aside={aside} progress={{ at: at + 1, total: STEPS.length, label: t(`onb.step.${step}` as MessageKey) }}>
      <p className="text-[13px] font-semibold text-[#4B45D6] dark:text-[#A9A5FF]">{t('onb.stepOf', { n: at + 1, total: STEPS.length })}</p>
      <h2 className="mt-1 text-[26px] font-bold leading-tight text-ink sm:text-[30px]" style={{ fontFamily: HEADING }}>{t(`onb.step.${step}` as MessageKey)}</h2>
      <p className="mt-2 max-w-prose text-[15px] text-muted">{t(`onb.stepLead.${step}` as MessageKey)}</p>
      <div className="mt-6">
        {step === 'academy' && (
          <div className="space-y-5">
            <section className="rounded-2xl border border-line bg-surface p-5 sm:p-6" aria-label={t('onb.details')}>
            <h3 className="mb-4 text-[16px] font-bold text-ink">{t('onb.details')}</h3>
            <div className="grid gap-4 sm:grid-cols-2">
              <Field label={t('onb.academyName')} value={academy.name} onChange={(e) => setAcademy({ ...academy, name: e.target.value, slug: slugTouched ? academy.slug : slugify(e.target.value) })} />
              <Field label={t('onb.address')} hint={`${academy.slug || slugify(academy.name) || 'your-academy'}.${o.platform_domain}`} value={academy.slug} onChange={(e) => { setSlugTouched(true); setAcademy({ ...academy, slug: slugify(e.target.value) }); }} />
              <Field label={t('onb.registration')} placeholder={t('onb.regHint')} error={regBad ? t('onb.badReg') : undefined} value={academy.registration_number} onChange={(e) => setAcademy({ ...academy, registration_number: e.target.value })} />
              <Field label={t('onb.accreditation')} placeholder={t('onb.accHint')} error={accBad ? t('onb.badAcc') : undefined} value={academy.accreditation_number} onChange={(e) => setAcademy({ ...academy, accreditation_number: e.target.value })} />
              <Field label={t('onb.vatNumber')} placeholder={t('onb.vatHint')} inputMode="numeric" error={vatBad ? t('onb.badVat') : undefined} value={academy.vat_number} onChange={(e) => setAcademy({ ...academy, vat_number: e.target.value.replace(/\D/g, '').slice(0, 10) })} />
            </div>
            </section>
            <fieldset className="rounded-2xl border border-line bg-surface p-5 sm:p-6">
              <legend className="sr-only">{t('onb.billing')}</legend>
              <h3 className="text-[16px] font-bold text-ink">{t('onb.billingTitle')}</h3>
              <p className="mb-4 mt-1 text-[13px] text-muted">{t('onb.billingHelp')}</p>
              <div className="grid gap-4 sm:grid-cols-2">
                <AddressInput label={t('onb.line1')} lookup={!!o.address_lookup} hint={o.address_lookup ? t('onb.addressHint') : undefined} value={address.line1}
                  onChange={(v) => setAddress({ ...address, line1: v })}
                  onPick={(a) => setAddress({ line1: a.line1, line2: a.line2 ?? address.line2, city: a.city ?? address.city, province: a.province ?? address.province, postal_code: a.postal_code ?? address.postal_code })} />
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
            <fieldset className="rounded-2xl border border-line bg-surface p-5 sm:p-6">
              <legend className="sr-only">{t('onb.you')}</legend>
              <h3 className="text-[16px] font-bold text-ink">{t('onb.you')}</h3>
              <p className="mb-4 mt-1 text-[13px] text-muted">{t('onb.youHelp')}</p>
              <div className="grid gap-4 sm:grid-cols-2">
                <Field label={t('onb.adminName')} autoComplete="name" value={person.name} onChange={(e) => setPerson({ ...person, name: e.target.value })} />
                <Field label={t('onb.email')} type="email" autoComplete="email" readOnly={!!token} error={emailBad ? t('onb.badEmail') : undefined} value={person.email} onChange={(e) => setPerson({ ...person, email: e.target.value })} />
                {/* Srini, 21 Dec 2026: the same country-code field as sign-in, so this number is the one that signs in. */}
                <PhoneInput id="onb-mobile" label={t('onb.mobile')} countryLabel={t('auth.country')} error={mobileBad ? t('onb.badMobile') : undefined} value={person.phone} onChange={(full) => setPerson({ ...person, phone: full })} />
                <div className="flex items-end">
                  <Button variant="secondary" icon={<Mail className="size-4" />} loading={sendCodes.isPending} disabled={!emailOk || !mobileOk} onClick={() => sendCodes.mutate()}>{t(sendCodes.isSuccess ? 'onb.resend' : 'onb.sendCodes')}</Button>
                </div>
                {!token && <Field label={t('onb.emailCode')} inputMode="numeric" autoComplete="one-time-code" placeholder={o.test_codes ? '123456' : undefined} value={codes.email_code} error={fieldErrors?.field('email_code')} onChange={(e) => { setFieldErrors(null); setCodes({ ...codes, email_code: e.target.value.replace(/\D/g, '').slice(0, 8) }); }} />}
                <Field label={t('onb.phoneCode')} inputMode="numeric" autoComplete="one-time-code" placeholder={o.test_codes ? '123456' : undefined} value={codes.phone_code} error={fieldErrors?.field('phone_code')} onChange={(e) => { setFieldErrors(null); setCodes({ ...codes, phone_code: e.target.value.replace(/\D/g, '').slice(0, 8) }); }} />
                {o.test_codes && <p className="text-[12px] text-muted sm:col-span-2">{t('onb.testCodes')}</p>}
                <Field label={t('onb.password')} type="password" autoComplete="new-password" value={codes.password} onChange={(e) => setCodes({ ...codes, password: e.target.value })} />
                <Field label={t('onb.password2')} type="password" autoComplete="new-password" error={pwMismatch ? t('onb.passwordMismatch') : undefined} value={codes.password_confirmation} onChange={(e) => setCodes({ ...codes, password_confirmation: e.target.value })} />
              </div>
            </fieldset>
          </div>
        )}

        {step === 'centres' && (
          <div className="rounded-2xl border border-line bg-surface p-5 sm:p-6">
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
          <div className="space-y-6 rounded-2xl border border-line bg-surface p-5 sm:p-6">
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

        {step === 'website' && <WebsiteDesignStep name={academy.name} programmes={[...chosen]} value={site} onChange={setWebsite} />}

        {step === 'review' && (
          <div className="grid gap-6 rounded-2xl border border-line bg-surface p-5 sm:p-6 xl:grid-cols-[1fr_1.3fr]">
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

        <div className="sticky bottom-0 z-10 -mx-4 mt-8 flex items-center justify-between gap-2 border-t border-line bg-[#F5F6FA]/95 px-4 py-4 backdrop-blur dark:bg-bg/95 sm:mx-0 sm:rounded-2xl sm:border sm:bg-surface sm:px-5">
          {at > 0 ? <Button variant="ghost" onClick={() => setStep(STEPS[at - 1]!)}>{t('onb.back')}</Button> : <span className="text-[13px] text-muted">{t('onb.stepOf', { n: at + 1, total: STEPS.length })}</span>}
          {step === 'academy' && missing.length > 0 && <p className="ml-auto mr-3 hidden max-w-md text-right text-[12px] text-muted sm:block">{t('onb.missing', { items: missing.slice(0, 4).join(', ') + (missing.length > 4 ? ' …' : '') })}</p>}
          {next ? <Button disabled={!can[next]} onClick={() => setStep(next)}>{t('onb.next')}</Button>
            : <Button loading={submit.isPending} disabled={(pay === 'pay' && !quote.data) || tooMany || !consents.terms || !consents.popia_processing} onClick={() => submit.mutate()}>{t(pay === 'trial' ? 'onb.startTrial' : 'onb.create')}</Button>}
        </div>
      </div>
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

/** All four steps ticked, for the brand panel once the academy exists. */
function DoneSteps() {
  const { t } = useI18n();
  return (
    <ol className="mt-10 space-y-1" aria-label={t('onb.steps')}>
      {STEPS.map((s) => (
        <li key={s} className="flex items-center gap-3 px-3 py-2.5">
          <span className="flex size-8 items-center justify-center rounded-full bg-[#C9A24B] text-[#0D1230]"><Check className="size-4" aria-hidden /></span>
          <span className="text-[14px] font-semibold text-white/85">{t(`onb.step.${s}` as MessageKey)}</span>
        </li>
      ))}
    </ol>
  );
}

/** The end of sign-up: what is ready, how to get in now, and the first things to do (Srini, 20 Dec 2026). */
function Finished({ done }: { done: Done }) {
  const { t } = useI18n();
  const toast = useToast();
  const ready = done.status === 'approved';
  const host = done.academy_url?.replace('https://', '') ?? '';
  const date = done.trial_ends_on ? new Date(done.trial_ends_on).toLocaleDateString('en-ZA', { day: 'numeric', month: 'long', year: 'numeric' }) : '';
  if (!ready) {
    return (
      <div className="rounded-3xl border border-line bg-surface p-8 sm:p-10">
        <span className="flex size-14 items-center justify-center rounded-2xl bg-[#FFF4DB] text-[#8A5A00]"><Clock className="size-7" aria-hidden /></span>
        <h2 className="mt-6 text-[30px] font-bold leading-tight text-ink" style={{ fontFamily: HEADING }}>{t('onb.pendingTitle')}</h2>
        <p className="mt-3 max-w-prose text-[16px] text-muted">{t('onb.pendingBody', { email: done.email })}</p>
      </div>
    );
  }
  const steps = ['onb.f.n1', 'onb.f.n2', 'onb.f.n3', 'onb.f.n4'] as const;
  return (
    <div className="space-y-5">
      <section className="relative overflow-hidden rounded-3xl bg-surface p-8 shadow-[0_1px_0_rgba(13,18,48,.06),0_24px_48px_-24px_rgba(13,18,48,.25)] sm:p-10">
        <div aria-hidden className="absolute inset-x-0 top-0 h-1.5 bg-gradient-to-r from-[#4B45D6] via-[#4B45D6] to-[#C9A24B]" />
        <span className="flex size-16 items-center justify-center rounded-2xl bg-[#0D1230] text-[#C9A24B]"><CheckCircle2 className="size-9" aria-hidden /></span>
        <h2 className="mt-6 text-[34px] font-bold leading-[1.1] text-ink sm:text-[40px]" style={{ fontFamily: HEADING }}>{t('onb.readyTitle')}</h2>
        <p className="mt-3 max-w-prose text-[16px] text-muted">{t(done.trial ? 'onb.f.leadTrial' : 'onb.f.leadPaid', { date })}</p>

        <div className="mt-8 rounded-2xl border border-line bg-[#F5F6FA] p-5 dark:bg-surface-2">
          <p className="text-[13px] font-semibold text-muted">{t('onb.f.address')}</p>
          <div className="mt-1 flex flex-wrap items-center justify-between gap-3">
            <p className="break-all text-[20px] font-bold text-ink">{host}</p>
            <button type="button" className="text-[13px] font-semibold text-[#4B45D6] hover:underline dark:text-[#A9A5FF]"
              onClick={() => { void navigator.clipboard?.writeText(host).then(() => toast(t('onb.f.copied'))); }}>{t('onb.f.copy')}</button>
          </div>
          <div className="mt-5 flex flex-wrap items-center gap-4">
            {done.academy_url && <a href={`${done.academy_url}/sign-in`} className="inline-flex h-12 items-center rounded-xl bg-[#4B45D6] px-6 text-[15px] font-semibold text-white hover:brightness-110">{t('onb.f.signIn')}</a>}
            <p className="text-[13px] text-muted">{t('onb.f.signInHint', { email: done.email })}</p>
          </div>
        </div>

        {done.trial && date && (
          <div className="mt-4 flex items-start gap-3 rounded-2xl border border-[#C9A24B]/40 bg-[#FBF5E6] p-4 dark:bg-transparent">
            <Clock className="mt-0.5 size-5 shrink-0 text-[#8A6A1F]" aria-hidden />
            <p className="text-[14px] text-ink"><span className="font-semibold">{t('onb.f.trialUntil', { date })}</span> <span className="text-muted">{t('onb.f.trialNote')}</span></p>
          </div>
        )}
        {!done.trial && <p className="mt-4 text-[14px] text-muted">{t('onb.f.paidNote')}</p>}
      </section>

      <section className="rounded-3xl border border-line bg-surface p-8 sm:p-10" aria-label={t('onb.f.next')}>
        <h3 className="text-[20px] font-bold text-ink" style={{ fontFamily: HEADING }}>{t('onb.f.next')}</h3>
        <ol className="mt-5 grid gap-4 sm:grid-cols-2">
          {steps.map((k, i) => (
            <li key={k} className="flex gap-4 rounded-2xl bg-[#F5F6FA] p-4 dark:bg-surface-2">
              <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-[#0D1230] text-[14px] font-bold text-white tabular-nums">{i + 1}</span>
              <p className="text-[14px] text-ink">{t(k)}</p>
            </li>
          ))}
        </ol>
        <p className="mt-6 text-[13px] text-muted">{t('onb.f.help', { email: done.email })}</p>
      </section>
    </div>
  );
}

const HEADING = 'Bahnschrift, "DIN Alternate", "DIN Next", "Roboto Condensed", "Arial Narrow", system-ui, sans-serif';

/** The brand frame: a navy panel with the brand, the title, the steps and why to start; the form on the right. */
function Shell({ children, offer, aside, progress }: { children: React.ReactNode; offer?: Offer; aside?: React.ReactNode; progress?: { at: number; total: number; label: string } }) {
  const { t } = useI18n();
  const name = offer?.brand_name ?? '';
  // The same mark as the platform's website: first letter and the last word's capital (Julo Code Simulators → JS).
  const initials = name ? (name[0]! + (name.match(/[A-Z][a-z]*$/)?.[0]?.[0] ?? '')).toUpperCase() : 'S';
  const brand = (
    <a href={offer?.home_url ?? '/'} className="flex items-center gap-3 text-[18px] font-bold text-white" style={{ fontFamily: HEADING }}>
      <span aria-hidden className="flex size-10 items-center justify-center rounded-lg bg-[#4B45D6] text-[16px] font-bold text-white">{initials}</span>{name}
    </a>
  );
  // One uniform page: the navy column runs the full height (behind the locked footer too) and the rest is the light
  // page colour, so no white bands show above or below the panel.
  useEffect(() => {
    const prev = document.body.style.background;
    document.body.style.background = '#F5F6FA';
    return () => { document.body.style.background = prev; };
  }, []);
  return (
    <div className="relative flex min-h-screen flex-col bg-[#F5F6FA] dark:bg-bg lg:grid lg:grid-cols-[400px_1fr]">
      <div aria-hidden className="pointer-events-none fixed inset-y-0 left-0 z-0 hidden w-[400px] bg-[#0D1230] lg:block" />
      <aside className="relative z-10 overflow-hidden bg-[#0D1230] px-6 py-6 text-white lg:sticky lg:top-0 lg:h-screen lg:self-start lg:overflow-y-auto lg:px-10 lg:py-10">
        <div aria-hidden className="pointer-events-none absolute -right-24 -top-24 size-72 rounded-full bg-[#4B45D6] opacity-40 blur-3xl" />
        <div className="relative flex items-center justify-between gap-3">
          {brand}
          <a href="/login" className="text-[14px] font-semibold text-white/80 hover:text-white">{t('onb.signIn')}</a>
        </div>
        <div className="relative">
          <h1 className="mt-8 text-[30px] font-bold leading-[1.1] lg:mt-14 lg:text-[38px]" style={{ fontFamily: HEADING }}>{t('onb.title')}</h1>
          <p className="mt-3 max-w-sm text-[15px] text-white/75">{t('onb.lead')}</p>
          {progress && (
            <div className="mt-6 lg:hidden" aria-hidden>
              <div className="h-1.5 rounded-full bg-white/15"><div className="h-1.5 rounded-full bg-[#C9A24B]" style={{ width: `${(progress.at / progress.total) * 100}%` }} /></div>
            </div>
          )}
          {aside && <div className="hidden lg:block">{aside}</div>}
        </div>
      </aside>
      <main className="relative z-10 w-full flex-1 px-4 py-8 sm:px-8 lg:py-14">
        <div className="mx-auto w-full max-w-3xl">{children}</div>
      </main>
    </div>
  );
}

import { useEffect, useRef, useState, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Lock } from 'lucide-react';
import { QCTO_CODES, type LearnerItem, type QctoAddress, type QctoDetails, type QctoList } from '@simuwork/core';
import { Button, cx, Drawer, Field, inputClass, Skeleton, useToast } from '../ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { useQctoLabel } from '../../lib/qctoLabels';
import { AddressInput, type AddressPick } from '../AddressInput';

type Form = Record<'title' | 'middle_name' | 'alt_id_type' | 'nationality_code' | 'citizen_status' | 'immigrant_status' | 'socioeconomic_code' | 'province_code'
  | 'stats_area_code' | 'flc_code' | 'flc_sor_number' | 'equity' | 'disability_status' | 'disability_rating' | 'home_language' | 'date_of_birth', string> & { home: QctoAddress; postal: QctoAddress; samePostal: boolean };
/** 5c-2: languages by their own names (the same in every language of the app). */
const LANGS: [string, string][] = [['en', 'English'], ['af', 'Afrikaans'], ['zu', 'isiZulu'], ['xh', 'isiXhosa'], ['st', 'Sesotho'], ['tn', 'Setswana'], ['nso', 'Sepedi'],
  ['ts', 'Xitsonga'], ['ss', 'siSwati'], ['ve', 'Tshivenda'], ['nr', 'isiNdebele'], ['sasl', 'SASL']];
const PROVINCE_BY_NAME: Record<string, string> = { 'western cape': '1', 'eastern cape': '2', 'northern cape': '3', 'free state': '4', 'kwazulu-natal': '5', 'kwazulu natal': '5', 'north west': '6', gauteng: '7', mpumalanga: '8', limpopo: '9' };
const blankAddress: QctoAddress = { line1: '', line2: '', line3: '', postal_code: '' };

const toForm = (d: QctoDetails): Form => ({
  title: d.title ?? '', middle_name: d.middle_name ?? '', alt_id_type: d.alt_id_type ?? '', nationality_code: d.nationality_code ?? '', citizen_status: d.citizen_status ?? '',
  immigrant_status: d.immigrant_status ?? '', socioeconomic_code: d.socioeconomic_code ?? '', province_code: d.province_code ?? '', stats_area_code: d.stats_area_code ?? '',
  home_language: d.home_language ?? '', date_of_birth: d.date_of_birth ?? '',
  flc_code: d.flc_code ?? '', flc_sor_number: d.flc_sor_number ?? '', equity: d.equity ?? '', disability_status: d.disability_status ?? '', disability_rating: d.disability_rating ?? '',
  home: { ...blankAddress, ...d.home_address, line3: d.home_address?.line3 ?? '' }, postal: { ...blankAddress, ...d.postal_address, line3: d.postal_address?.line3 ?? '' }, samePostal: d.postal_address === null,
});

/** Staff: a learner's details for QCTO's enrolment file. */
export function QctoDetailsDrawer({ learner, onClose }: { learner: LearnerItem; onClose: () => void }) {
  const { t } = useI18n();
  const details = useQuery({ queryKey: ['learner-qcto', learner.id], queryFn: () => api<{ data: QctoDetails }>(`/learners/${learner.id}/qcto`) });
  return (
    <Drawer open onClose={onClose} width="max-w-2xl" title={t('qd.title', { name: learner.name })} subtitle={t('qd.lead')}>
      {details.data ? <QctoForm endpoint={`/learners/${learner.id}/qcto`} queryKey={['learner-qcto', learner.id]} details={details.data.data} hasSaId={learner.id_type === 'sa_id'} onDone={onClose} /> : <Skeleton className="h-96 rounded-xl" />}
    </Drawer>
  );
}

/** The QCTO details form, used by staff (drawer) and by learners themselves (Learn → My details). */
export function QctoForm({ endpoint, queryKey, details, hasSaId, onDone, self = false }: {
  endpoint: string; queryKey: unknown[]; details: QctoDetails; hasSaId: boolean; onDone: () => void; self?: boolean;
}) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [form, setForm] = useState<Form>(() => toForm(details));
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [postalLeft, setPostalLeft] = useState<Record<string, boolean>>({});
  // 5c-2 (Srini: "it doesn't tell what is needed"): what is still needed is outlined, and the page opens at the first one.
  const missing = new Set<string>(details.missing);
  const formRef = useRef<HTMLFormElement>(null);
  useEffect(() => {
    if (!self || details.missing.length === 0) return;
    const el = formRef.current?.querySelector<HTMLElement>('[data-missing="true"]');
    el?.scrollIntoView?.({ block: 'center', behavior: 'smooth' });
    el?.querySelector<HTMLElement>('select, input')?.focus({ preventScroll: true });
  }, []); // eslint-disable-line react-hooks/exhaustive-deps
  const need = (field: string) => missing.has(field) && !(self && field === 'stats_area_code');
  const codeLabel = useQctoLabel();
  const set = (k: keyof Form) => (v: string) => setForm((f) => ({ ...f, [k]: v }));
  const setAddr = (which: 'home' | 'postal', k: keyof QctoAddress) => (v: string) => setForm((f) => ({ ...f, [which]: { ...f[which], [k]: v } }));

  const save = useMutation({
    mutationFn: () => {
      const { home, postal, samePostal, ...rest } = form;
      const body: Record<string, unknown> = Object.fromEntries(Object.entries(rest).map(([k, v]) => [k, v === '' ? null : v]));
      body.home_address = home.line1 || home.line2 || home.postal_code ? home : null;
      body.postal_address = samePostal ? null : postal;
      if (hasSaId) delete body.alt_id_type;
      if (!details.needs_dob) delete body.date_of_birth;
      return api<{ data: QctoDetails }>(endpoint, { method: 'PATCH', body });
    },
    onSuccess: (r) => {
      qc.setQueryData(queryKey, r);
      void qc.invalidateQueries({ queryKey: ['qcto-check'] });
      void qc.invalidateQueries({ queryKey: ['learn-home'] });
      toast(r.data.missing.length ? t('qd.savedMissing', { n: r.data.missing.length }) : t('qd.savedComplete'));
      onDone();
    },
    onError: (e) => {
      if (e instanceof ApiError && Object.keys(e.errors).length) setErrors(Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k.endsWith('.postal_code') ? `${k.split('.')[0]}_postal` : (k.split('.')[0] ?? k), v[0] ?? ''])));
      else toast(e instanceof ApiError ? e.message : t('common.error'), 'error');
    },
  });

  const flag = (field: string) => need(field) && form[field as keyof Form] === '' ? <span className="ml-2 rounded-full bg-[#FDECEC] px-2 py-0.5 text-[11px] font-bold text-[#B42318]">{t('qd.needed')}</span> : null;
  const select = (field: keyof Form, list: QctoList, label: string, plain = false) => (
    <div data-missing={need(field) && form[field] === '' ? 'true' : undefined}>
      <div className="mb-1.5 flex items-center"><label htmlFor={`qd-${field}`} className="block text-[13px] font-semibold text-ink">{label}</label>{flag(field)}</div>
      <select id={`qd-${field}`} value={form[field] as string} onChange={(e) => set(field)(e.target.value)} className={cx(inputClass, (errors[field] || (need(field) && form[field] === '')) && 'border-[#C92A2F] ring-2 ring-[#C92A2F]/15')}>
        <option value="">{t('qd.choose')}</option>
        {QCTO_CODES[list].map((c) => <option key={c} value={c}>{plain ? c : codeLabel(list, c)}</option>)}
      </select>
      {errors[field] && <p role="alert" className="mt-1.5 text-[13px] font-medium text-[#C92A2F]">{errors[field]}</p>}
    </div>
  );
  const pickAddress = (which: 'home' | 'postal') => (a: AddressPick) => setForm((f) => ({ ...f, [which]: { line1: a.line1, line2: a.line2 ?? f[which].line2, line3: a.city ?? f[which].line3, postal_code: a.postal_code ?? f[which].postal_code },
    ...(which === 'home' && a.province && PROVINCE_BY_NAME[a.province.toLowerCase()] ? { province_code: PROVINCE_BY_NAME[a.province.toLowerCase()]! } : {}) }));
  const address = (which: 'home' | 'postal') => (
    <div className="grid gap-3 sm:grid-cols-2" data-missing={which === 'home' && need('home_address') && !form.home.line1 ? 'true' : undefined}>
      <div className={cx(which === 'home' && need('home_address') && !form.home.line1 && 'rounded-xl ring-2 ring-[#C92A2F]/25')}>
        <AddressInput label={t('qd.line1')} value={form[which].line1} onChange={setAddr(which, 'line1')} onPick={pickAddress(which)} lookup hint={t('qd.addressFind')} />
        {errors[`${which}_address`] && <p role="alert" className="mt-1.5 text-[13px] font-medium text-[#C92A2F]">{errors[`${which}_address`]}</p>}
      </div>
      <Field label={t('qd.line2')} value={form[which].line2} onChange={(e) => setAddr(which, 'line2')(e.target.value)} placeholder="Orlando West" />
      <Field label={t('qd.line3')} value={form[which].line3 ?? ''} onChange={(e) => setAddr(which, 'line3')(e.target.value)} placeholder="Soweto" />
      {/* OB-16 (Varad #1): the postal code's message sits under the postal code, also as soon as you leave it. */}
      <Field label={t('qd.postalCode')} value={form[which].postal_code} inputMode="numeric" maxLength={4} onChange={(e) => setAddr(which, 'postal_code')(e.target.value.replace(/\D/g, ''))} placeholder="0181"
        onBlur={() => setPostalLeft((l) => ({ ...l, [which]: true }))}
        error={errors[`${which}_address_postal`] ?? (postalLeft[which] && form[which].line1 !== '' && !/^\d{4}$/.test(form[which].postal_code) ? t('qd.postalBad') : undefined)} />
    </div>
  );

  return (
    <form ref={formRef} onSubmit={(e) => { e.preventDefault(); setErrors({}); save.mutate(); }} className="space-y-6" noValidate>
      <Group title={t('qd.personal')}>
        <div className="grid gap-3 sm:grid-cols-2">
          {select('title', 'titles', t('qd.f.title'), true)}
          <Field label={t('qd.f.middle')} value={form.middle_name} onChange={(e) => set('middle_name')(e.target.value)} />
          <div data-missing={need('home_language') && form.home_language === '' ? 'true' : undefined}>
            <div className="mb-1.5 flex items-center"><label htmlFor="qd-home_language" className="block text-[13px] font-semibold text-ink">{t('qd.f.homeLang')}</label>{flag('home_language')}</div>
            <select id="qd-home_language" value={form.home_language} onChange={(e) => set('home_language')(e.target.value)} className={cx(inputClass, (errors.home_language || (need('home_language') && form.home_language === '')) && 'border-[#C92A2F] ring-2 ring-[#C92A2F]/15')}>
              <option value="">{t('qd.choose')}</option>
              {LANGS.map(([c, n]) => <option key={c} value={c}>{n}</option>)}
              <option value="other">{t('qd.langOther')}</option>
            </select>
          </div>
          {details.needs_dob && (
            <div data-missing={need('date_of_birth') && form.date_of_birth === '' ? 'true' : undefined}>
              <Field label={t('qd.f.dob')} type="date" value={form.date_of_birth} onChange={(e) => set('date_of_birth')(e.target.value)} error={errors.date_of_birth} />
            </div>
          )}
        </div>
      </Group>
      <Group title={t('qd.citizenship')}>
        <div className="grid gap-3 sm:grid-cols-2">
          {!hasSaId && select('alt_id_type', 'alt_id_types', t('qd.f.altId'))}
          {select('nationality_code', 'nationality', t('qd.f.nationality'))}
          {select('citizen_status', 'citizen', t('qd.f.citizen'))}
          {select('immigrant_status', 'immigrant', t('qd.f.immigrant'))}
        </div>
      </Group>
      <Group title={t('qd.home')}>
        {address('home')}
        <div className="mt-3 grid gap-3 sm:grid-cols-2">
          {select('province_code', 'province', t('qd.f.province'))}
          <div data-missing={need('stats_area_code') && form.stats_area_code === '' ? 'true' : undefined}><Field label={t('qd.f.statsArea')} value={form.stats_area_code} onChange={(e) => set('stats_area_code')(e.target.value.toUpperCase())} hint={t(self ? 'qd.statsSelf' : 'qd.statsHint')} error={errors.stats_area_code} /></div>
        </div>
        <label className="mt-4 flex items-center gap-2.5 text-[14px] text-ink">
          <input type="checkbox" className="size-4 accent-[var(--brand-primary)]" checked={form.samePostal} onChange={(e) => setForm((f) => ({ ...f, samePostal: e.target.checked }))} />{t('qd.samePostal')}
        </label>
        {!form.samePostal && <div className="mt-3">{address('postal')}</div>}
      </Group>
      <Group title={t('qd.education')}>
        <div className="grid gap-3 sm:grid-cols-2">
          {select('socioeconomic_code', 'socioeconomic', t('qd.f.socio'))}
          {select('flc_code', 'flc', t('qd.f.flc'))}
          <Field label={t('qd.f.flcNumber')} value={form.flc_sor_number} onChange={(e) => set('flc_sor_number')(e.target.value)} hint={t('qd.flcHint')} />
        </div>
      </Group>
      <Group title={t('qd.special')} icon={<Lock className="size-4" />} note={t(self ? 'qd.specialNoteSelf' : 'qd.specialNote')}>
        <div className="grid gap-3 sm:grid-cols-2">
          {select('equity', 'equity', t('qd.f.equity'))}
          {select('disability_status', 'disability', t('qd.f.disability'))}
          {form.disability_status !== '' && form.disability_status !== 'N' && select('disability_rating', 'disability_rating', t('qd.f.rating'))}
        </div>
      </Group>
      {!self && <p className="text-[12px] text-muted">{details.popi_agreed_at ? t('qd.popiYes') : t('qd.popiNo')}</p>}
      <div className="flex justify-end gap-2 border-t border-line pt-4">
        <Button variant="secondary" onClick={onDone}>{t('common.cancel')}</Button>
        <Button type="submit" loading={save.isPending}>{t('qd.save')}</Button>
      </div>
    </form>
  );
}

function Group({ title, icon, note, children }: { title: string; icon?: ReactNode; note?: string; children: ReactNode }) {
  return (
    <fieldset>
      <legend className="mb-3 flex items-center gap-2 text-[14px] font-bold text-ink">{icon}{title}</legend>
      {note && <p className="-mt-1 mb-3 rounded-xl bg-surface-2 px-3 py-2 text-[12px] text-muted">{note}</p>}
      {children}
    </fieldset>
  );
}

import { useState } from 'react';
import { Link } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, Plus, X } from 'lucide-react';
import { formatZar } from '@simuwork/core';
import type { MessageKey } from '@simuwork/core/locales/en';
import { Button, Card, Field, PageHeader, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Band = { from_seats: number; unit_price_cents: number };
type Bundle = { kind: string; label: string; size: number; cents: number };
type ProgrammeRow = { code: string; title: string; prefix: string | null; min_seats: number | null; prices: Band[] };
export type PriceListData = {
  centre_year_cents: number | null; centre_month_cents: number | null; bundles: Bundle[]; public_signup: boolean;
  vat_rate: number; includes: string[]; programmes: ProgrammeRow[]; trial_days: number; trial_programmes: number; signup_approval: boolean; signup_validate_numbers?: boolean;
};

const KEY = ['hq-price-list'] as const;
const toRand = (c: number | null | undefined) => (c == null || c === 0 ? '' : (c / 100).toFixed(2));
const toCents = (r: string) => (r.trim() === '' ? null : Math.round(Number(r) * 100));
const bad = (r: string) => r.trim() !== '' && !(Number.isFinite(Number(r)) && Number(r) >= 0);

/** CP-2: HQ's price list on one page: the centre plan, each programme's seat price, bundles and public sign-up. */
export default function PriceList() {
  const { t } = useI18n();
  const q = useQuery({ queryKey: KEY, queryFn: async () => (await api<{ data: PriceListData }>('/platform/price-list')).data });
  return (
    <div className="sw-in">
      <PageHeader title={t('pl.title')} lead={t('pl.lead')} />
      {q.isPending || !q.data ? <Skeleton className="h-64 rounded-2xl" /> : (
        <div className="grid gap-6 xl:grid-cols-[1fr_1.2fr]">
          <PlanCard data={q.data} />
          <SeatPrices data={q.data} />
        </div>
      )}
    </div>
  );
}

function useSave() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  return (ok: MessageKey) => ({
    onSuccess: (r: { data: PriceListData }) => { qc.setQueryData(KEY, r.data); toast(t(ok)); },
    onError: (e: unknown) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
}

function PlanCard({ data }: { data: PriceListData }) {
  const { t } = useI18n();
  const saved = useSave();
  const [year, setYear] = useState(toRand(data.centre_year_cents));
  const [month, setMonth] = useState(toRand(data.centre_month_cents));
  const [bundles, setBundles] = useState(data.bundles.map((b) => ({ kind: b.kind, size: b.size ? String(b.size) : '', price: toRand(b.cents) })));
  const [signup, setSignup] = useState(data.public_signup);
  const [approval, setApproval] = useState(data.signup_approval);
  const [checkNumbers, setCheckNumbers] = useState(data.signup_validate_numbers ?? true);
  const [trialDays, setTrialDays] = useState(String(data.trial_days));
  const [trialProgrammes, setTrialProgrammes] = useState(String(data.trial_programmes));
  const save = useMutation({
    mutationFn: () => api<{ data: PriceListData }>('/platform/price-list', { method: 'PUT', body: {
      centre_year_cents: toCents(year), centre_month_cents: toCents(month), public_signup: signup, signup_approval: approval, signup_validate_numbers: checkNumbers,
      trial_days: Number(trialDays) || 0, trial_programmes: Math.max(1, Number(trialProgrammes) || 1),
      bundles: bundles.map((b) => ({ kind: b.kind, size: Number(b.size) || 0, cents: toCents(b.price) ?? 0 })),
    } }),
    ...saved('pl.saved'),
  });
  const invalid = !/^\d{1,2}$/.test(trialDays) || !/^\d{1,2}$/.test(trialProgrammes) || bad(year) || bad(month) || bundles.some((b) => bad(b.price) || (b.size.trim() !== '' && !/^\d+$/.test(b.size)));

  return (
    <Card className="p-5" aria-label={t('pl.centre')}>
      <h2 className="text-[16px] font-bold text-ink">{t('pl.centre')}</h2>
      <p className="text-[13px] text-muted">{t('pl.centreHint')}</p>
      <div className="mt-3 grid gap-3 sm:grid-cols-2">
        <Field label={t('pl.year')} inputMode="decimal" placeholder={t('pl.notSold')} value={year} onChange={(e) => setYear(e.target.value)} />
        <Field label={t('pl.month')} inputMode="decimal" placeholder={t('pl.notSold')} value={month} onChange={(e) => setMonth(e.target.value)} />
      </div>
      <details className="mt-3 text-[13px]">
        <summary className="cursor-pointer font-semibold text-ink">{t('pl.includes')}</summary>
        <ul className="mt-2 space-y-1 text-muted">{data.includes.map((i) => <li key={i} className="flex gap-2"><Check className="mt-0.5 size-3.5 shrink-0 text-[#0B7A5C] dark:text-[#5FD3B1]" aria-hidden />{i}</li>)}</ul>
      </details>

      <h3 className="mt-6 text-[14px] font-bold text-ink">{t('pl.bundles')}</h3>
      <p className="text-[13px] text-muted">{t('pl.bundlesHint')}</p>
      <div className="mt-2 space-y-2">
        {bundles.map((b, i) => (
          <div key={b.kind} className="grid grid-cols-[1fr_7rem_8rem] items-end gap-2">
            <span className="pb-2 text-[13px] font-medium text-ink">{t(`pl.bundle.${b.kind}` as MessageKey)}</span>
            <Field label={t('pl.size')} inputMode="numeric" value={b.size} onChange={(e) => setBundles(bundles.map((x, j) => (j === i ? { ...x, size: e.target.value } : x)))} />
            <Field label={t('pl.price')} inputMode="decimal" placeholder={t('pl.notSold')} value={b.price} onChange={(e) => setBundles(bundles.map((x, j) => (j === i ? { ...x, price: e.target.value } : x)))} />
          </div>
        ))}
      </div>

      <label className="mt-5 flex items-start gap-2 text-[13px] text-ink">
        <input type="checkbox" className="mt-0.5 size-4" checked={signup} onChange={(e) => setSignup(e.target.checked)} />
        {t('pl.signup2')}
      </label>
      {signup && (
        <label className="mt-2 ml-6 flex items-start gap-2 text-[13px] text-ink">
          <input type="checkbox" className="mt-0.5 size-4" checked={approval} onChange={(e) => setApproval(e.target.checked)} />
          {t('pl.approval')}
        </label>
      )}
      {signup && (
        <label className="mt-2 ml-6 flex items-start gap-2 text-[13px] text-ink">
          <input type="checkbox" className="mt-0.5 size-4" checked={checkNumbers} onChange={(e) => setCheckNumbers(e.target.checked)} />
          {t('pl.checkNumbers')}
        </label>
      )}
      <h3 className="mt-6 text-[14px] font-bold text-ink">{t('pl.trial')}</h3>
      <p className="text-[13px] text-muted">{t('pl.trialHint')}</p>
      <div className="mt-2 grid gap-3 sm:grid-cols-2">
        <Field label={t('pl.trialDays')} inputMode="numeric" value={trialDays} onChange={(e) => setTrialDays(e.target.value.replace(/\D/g, '').slice(0, 2))} />
        <Field label={t('pl.trialProgrammes')} inputMode="numeric" value={trialProgrammes} onChange={(e) => setTrialProgrammes(e.target.value.replace(/\D/g, '').slice(0, 2))} />
      </div>
      <div className="mt-4 flex justify-end"><Button loading={save.isPending} disabled={invalid} onClick={() => save.mutate()}>{t('pl.save')}</Button></div>
    </Card>
  );
}

function SeatPrices({ data }: { data: PriceListData }) {
  const { t } = useI18n();
  return (
    <Card className="p-5" aria-label={t('pl.seats')}>
      <h2 className="text-[16px] font-bold text-ink">{t('pl.seats')}</h2>
      <p className="text-[13px] text-muted">{t('pl.seatsHint')} <Link to="/hq/packages" className="underline">{t('pl.history')}</Link></p>
      <ul className="mt-3 divide-y divide-line">{data.programmes.map((p) => <SeatRow key={p.code} row={p} />)}</ul>
    </Card>
  );
}

function SeatRow({ row }: { row: ProgrammeRow }) {
  const { t } = useI18n();
  const saved = useSave();
  const [edit, setEdit] = useState<{ min: string; bands: { from: string; price: string }[] } | null>(null);
  const save = useMutation({
    mutationFn: () => api<{ data: PriceListData }>(`/platform/price-list/programmes/${row.code}`, { method: 'PUT', body: {
      min_seats: Number(edit!.min), prices: edit!.bands.map((b) => ({ from_seats: Number(b.from), unit_price_cents: toCents(b.price) ?? 0 })),
    } }),
    ...saved('pl.seatsSaved'),
    onSettled: (_r, e) => { if (!e) setEdit(null); },
  });
  const start = () => setEdit({
    min: String(row.min_seats ?? 10),
    bands: row.prices.length ? row.prices.map((b) => ({ from: String(b.from_seats), price: toRand(b.unit_price_cents) })) : [{ from: '10', price: '' }],
  });
  const invalid = edit !== null && (!/^\d+$/.test(edit.min) || edit.bands.some((b) => !/^\d+$/.test(b.from) || b.price.trim() === '' || bad(b.price)));

  return (
    <li className="py-3">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <span className="text-[14px] font-semibold text-ink">{row.title}</span>
        {edit === null && <Button variant="ghost" size="sm" onClick={start}>{t('pl.edit')}</Button>}
      </div>
      {edit === null ? (
        row.prices.length === 0 ? <p className="text-[13px] text-[#8A5A00] dark:text-[#F5C46B]">{t('pl.noPrice')}</p> : (
          <p className="text-[13px] text-muted tabular-nums">
            {row.prices.map((b) => `${t('pl.from', { n: b.from_seats })}: ${t('pl.perSeat', { price: formatZar(b.unit_price_cents) })}`).join(' · ')}
          </p>
        )
      ) : (
        <div className="mt-2 space-y-2">
          <Field label={t('pl.min')} inputMode="numeric" className="max-w-40" value={edit.min} onChange={(e) => setEdit({ ...edit, min: e.target.value })} />
          {edit.bands.map((b, i) => (
            <div key={i} className="grid grid-cols-[7rem_9rem_auto] items-end gap-2">
              <Field label={t('pl.bandFrom')} inputMode="numeric" value={b.from} onChange={(e) => setEdit({ ...edit, bands: edit.bands.map((x, j) => (j === i ? { ...x, from: e.target.value } : x)) })} />
              <Field label={t('pl.price')} inputMode="decimal" value={b.price} onChange={(e) => setEdit({ ...edit, bands: edit.bands.map((x, j) => (j === i ? { ...x, price: e.target.value } : x)) })} />
              {edit.bands.length > 1 && <Button variant="ghost" size="sm" aria-label={t('pl.removeBand')} icon={<X className="size-4" />} onClick={() => setEdit({ ...edit, bands: edit.bands.filter((_, j) => j !== i) })} />}
            </div>
          ))}
          <div className="flex flex-wrap gap-2">
            <Button variant="ghost" size="sm" icon={<Plus className="size-4" />} disabled={edit.bands.length >= 10} onClick={() => setEdit({ ...edit, bands: [...edit.bands, { from: '', price: '' }] })}>{t('pl.addBand')}</Button>
            <span className="flex-1" />
            <Button variant="ghost" size="sm" onClick={() => setEdit(null)}>{t('pl.cancel')}</Button>
            <Button size="sm" loading={save.isPending} disabled={invalid} onClick={() => save.mutate()}>{t('pl.saveSeats')}</Button>
          </div>
        </div>
      )}
    </li>
  );
}

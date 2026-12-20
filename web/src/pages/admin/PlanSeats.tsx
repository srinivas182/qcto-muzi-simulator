import { useMemo, useState } from 'react';
import { Link } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowRightLeft, Building2, CalendarClock, Pencil, Plus, RefreshCw } from 'lucide-react';
import { formatZar } from '@simuwork/core';
import { Button, Card, Drawer, Field, inputClass, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { payNow } from '../../lib/payNow';
import { useI18n } from '../../lib/i18n';

type ProgrammeSeats = { code: string; title: string; seats: number; used: number; free: number; ends_on: string | null };
type CentrePlan = { id: string; name: string; address: string | null; plan_until: string | null; programmes: ProgrammeSeats[] };
export type Plan = {
  renews_on: string | null; months_left: number; trial: boolean; centre_year_cents: number | null; bundle_credits: Record<string, number>;
  pending: { id: string; number: string; total_cents: number; balance_cents: number; due_date: string; lines: string[] }[];
  centres: CentrePlan[];
};
type Offer = { programmes: { code: string; title: string; min_seats: number | null; prices: { from_seats: number; unit_price_cents: number }[] }[]; bundles: { kind: string; size: number; cents: number }[] };
type CartItem = { type: 'centre'; ref: string; name: string; town?: string } | { type: 'seats'; centre: string; programme: string; seats: number } | { type: 'bundle'; kind: string };
type Quote = { lines: { description: string; amount_cents: number }[]; subtotal_cents: number; vat_cents: number; total_cents: number; months: number; renews_on: string };
type Buy = { kind: 'centre' } | { kind: 'seats'; centre: CentrePlan; programme?: string } | { kind: 'bundle' };

const KEY = ['plan'] as const;
const day = (d: string) => new Date(d).toLocaleDateString('en-ZA', { day: 'numeric', month: 'long', year: 'numeric' });

/**
 * CP-4: Plan & seats. Every centre with its programmes and seats (used and free), one renewal date for everything,
 * unpaid plan invoices, and the three actions: add a centre, add a programme or seats, move unused seats. Every
 * purchase is choose → see the price (pro-rated to the renewal date, with VAT) → one invoice; paying opens it.
 */
export function PlanSeats({ blocked }: { blocked: boolean }) {
  const { t } = useI18n();
  const q = useQuery({ queryKey: KEY, queryFn: async () => (await api<{ data: Plan }>('/plan')).data });
  const [buy, setBuy] = useState<Buy | null>(null);
  const [move, setMove] = useState<{ centre: CentrePlan; programme: ProgrammeSeats } | null>(null);
  const [rename, setRename] = useState<CentrePlan | null>(null);
  const [renew, setRenew] = useState(false);
  if (!q.data) return <Skeleton className="h-64 rounded-2xl" />;
  const p = q.data;
  const credits = Object.entries(p.bundle_credits).filter(([, n]) => n > 0);

  return (
    <div className="space-y-5">
      <Card className="flex flex-wrap items-center justify-between gap-3 p-5">
        <span className="flex items-center gap-3">
          <CalendarClock className="size-5 text-muted" aria-hidden />
          <span>
            <span className="block text-[15px] font-semibold text-ink">{!p.renews_on ? t('plan.noRenewal') : t(p.trial ? 'plan.trialUntil' : 'plan.renews', { date: day(p.renews_on) })}</span>
            <span className="block text-[13px] text-muted">{t(p.trial ? 'plan.trialHint' : 'plan.renewsHint', { n: p.months_left })}</span>
          </span>
        </span>
        <span className="flex flex-wrap gap-2">
          {credits.length > 0 && <span className="self-center text-[13px] text-muted">{credits.map(([k, n]) => t('plan.credit', { n: n.toLocaleString('en-ZA'), kind: t(`plan.bundle.${k}` as 'plan.bundle.sms') })).join(' · ')}</span>}
          {!p.trial && <Button variant="ghost" disabled={blocked} onClick={() => setBuy({ kind: 'bundle' })}>{t('plan.addBundle')}</Button>}
          {!p.trial && <Button variant="ghost" icon={<Plus className="size-4" />} disabled={blocked || p.centre_year_cents == null} onClick={() => setBuy({ kind: 'centre' })}>{t('plan.addCentre')}</Button>}
          <Button icon={<RefreshCw className="size-4" />} disabled={blocked || p.centres.length === 0 || p.pending.length > 0} onClick={() => setRenew(true)}>{t(p.trial ? 'plan.startPaid' : 'plan.renew')}</Button>
        </span>
      </Card>

      {p.pending.map((i) => (
        <p key={i.id} role="status" className="flex flex-wrap items-center gap-2 rounded-xl bg-[#FDF4E1] px-4 py-3 text-[14px] font-medium text-[#8A5A00] dark:bg-[#8A5A00]/25 dark:text-[#F5C46B]">
          {t('plan.pending', { number: i.number, amount: formatZar(i.balance_cents) })} <Link to="/admin/billing" className="underline">{t('plan.payNow')}</Link>
        </p>
      ))}

      {p.centres.map((c) => (
        <Card key={c.id} className="p-5" role="region" aria-label={c.name}>
          <div className="flex flex-wrap items-start justify-between gap-2">
            <span className="flex items-center gap-2">
              <Building2 className="size-5 text-muted" aria-hidden />
              <span>
                <span className="block text-[16px] font-bold text-ink">{c.name}</span>
                {c.address && <span className="block text-[13px] text-muted">{c.address}</span>}
              </span>
              <Button variant="ghost" size="sm" aria-label={t('plan.rename', { name: c.name })} icon={<Pencil className="size-3.5" />} onClick={() => setRename(c)} />
            </span>
            <span className="text-[13px] text-muted">{c.plan_until ? t('plan.centrePaid', { date: day(c.plan_until) }) : t('plan.centreIncluded')}</span>
          </div>
          {c.programmes.length === 0 ? <p className="mt-3 text-[14px] text-muted">{t('plan.noSeats')}</p> : (
            <ul className="mt-3 divide-y divide-line">
              {c.programmes.map((g) => (
                <li key={g.code} className="flex flex-wrap items-center justify-between gap-3 py-2.5">
                  <span>
                    <span className="block text-[14px] font-semibold text-ink">{g.title}</span>
                    <span className="block text-[13px] tabular-nums text-muted">{t('plan.seatsLine', { seats: g.seats, used: g.used, free: g.free })}</span>
                  </span>
                  <span className="flex gap-2">
                    <Button variant="ghost" size="sm" icon={<ArrowRightLeft className="size-4" />} disabled={g.free === 0 || p.centres.length < 2} onClick={() => setMove({ centre: c, programme: g })}>{t('plan.move')}</Button>
                    {!p.trial && <Button variant="ghost" size="sm" icon={<Plus className="size-4" />} disabled={blocked} onClick={() => setBuy({ kind: 'seats', centre: c, programme: g.code })}>{t('plan.addSeats')}</Button>}
                  </span>
                </li>
              ))}
            </ul>
          )}
          {!p.trial && <Button className="mt-3" variant="ghost" size="sm" icon={<Plus className="size-4" />} disabled={blocked} onClick={() => setBuy({ kind: 'seats', centre: c })}>{t('plan.addProgramme')}</Button>}
        </Card>
      ))}

      {buy && <BuyDrawer buy={buy} plan={p} onClose={() => setBuy(null)} />}
      {move && <MoveDrawer {...move} centres={p.centres} onClose={() => setMove(null)} />}
      {rename && <RenameDrawer centre={rename} onClose={() => setRename(null)} />}
      {renew && <RenewDrawer plan={p} onClose={() => setRenew(false)} />}
    </div>
  );
}

function useErr() {
  const { t } = useI18n();
  const toast = useToast();
  return (e: unknown) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error');
}

function BuyDrawer({ buy, plan, onClose }: { buy: Buy; plan: Plan; onClose: () => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const err = useErr();
  const offer = useQuery({ queryKey: ['signup-offer', ''], queryFn: async () => (await api<{ data: Offer }>('/signup/offer')).data });
  const [name, setName] = useState('');
  const [town, setTown] = useState('');
  const [seats, setSeats] = useState<Record<string, string>>(buy.kind === 'seats' && buy.programme ? { [buy.programme]: '' } : {});
  const [bundles, setBundles] = useState<Record<string, boolean>>({});
  const programmes = (offer.data?.programmes ?? []).filter((x) => x.prices.length > 0 && (buy.kind !== 'seats' || !buy.programme || x.code === buy.programme));

  const cart = useMemo<CartItem[]>(() => {
    const centre = buy.kind === 'seats' ? buy.centre.id : 'new-1';
    const items: CartItem[] = buy.kind === 'centre' && name.trim().length >= 2 ? [{ type: 'centre', ref: 'new-1', name: name.trim(), ...(town.trim() ? { town: town.trim() } : {}) }] : [];
    if (buy.kind !== 'bundle') for (const [programme, n] of Object.entries(seats)) if (Number(n) > 0) items.push({ type: 'seats', centre, programme, seats: Number(n) });
    if (buy.kind === 'bundle') for (const [kind, on] of Object.entries(bundles)) if (on) items.push({ type: 'bundle', kind });
    return items;
  }, [buy, name, town, seats, bundles]);
  const ready = buy.kind === 'centre' ? cart.some((i) => i.type === 'centre') : cart.length > 0;
  const quote = useQuery({
    queryKey: ['plan-quote', JSON.stringify(cart)], enabled: ready, retry: false,
    queryFn: async () => (await api<{ data: Quote }>('/plan/quote', { method: 'POST', body: { cart } })).data,
  });
  const order = useMutation({
    mutationFn: async () => (await api<{ data: { opened: boolean; invoice: { id: string; number: string } } }>('/plan/orders', { method: 'POST', body: { cart } })).data,
    onSuccess: (r) => { void qc.invalidateQueries({ queryKey: KEY }); toast(t(r.opened ? 'plan.opened' : 'plan.invoiced', { number: r.invoice.number })); onClose(); if (!r.opened) payNow(r.invoice.id); },
    onError: err,
  });
  const title = t(buy.kind === 'centre' ? 'plan.addCentre' : buy.kind === 'bundle' ? 'plan.addBundle' : buy.programme ? 'plan.addSeats' : 'plan.addProgramme');

  return (
    <Drawer open onClose={onClose} title={title} subtitle={buy.kind === 'seats' ? buy.centre.name : t('plan.prorated', { n: plan.months_left })} width="max-w-xl"
      footer={<Button loading={order.isPending} disabled={!quote.data} onClick={() => order.mutate()}>{t('plan.order')}</Button>}>
      <div className="space-y-4">
        {buy.kind === 'centre' && (
          <div className="grid gap-3 sm:grid-cols-2">
            <Field label={t('plan.centreName')} value={name} onChange={(e) => setName(e.target.value)} />
            <Field label={t('plan.town')} value={town} onChange={(e) => setTown(e.target.value)} />
          </div>
        )}
        {buy.kind !== 'bundle' && (
          <ul className="divide-y divide-line">
            {programmes.map((x) => (
              <li key={x.code} className="flex items-center justify-between gap-3 py-2">
                <span className="text-[14px] text-ink">{x.title}</span>
                <Field label={t('plan.seats')} inputMode="numeric" className="w-28" value={seats[x.code] ?? ''} onChange={(e) => setSeats({ ...seats, [x.code]: e.target.value.replace(/\D/g, '').slice(0, 5) })} />
              </li>
            ))}
          </ul>
        )}
        {buy.kind === 'bundle' && (offer.data?.bundles ?? []).filter((b) => b.cents > 0).map((b) => (
          <label key={b.kind} className="flex items-center gap-2 text-[14px] text-ink">
            <input type="checkbox" className="size-4" checked={!!bundles[b.kind]} onChange={(e) => setBundles({ ...bundles, [b.kind]: e.target.checked })} />
            {t(`plan.bundle.${b.kind}` as 'plan.bundle.sms')}: {b.size.toLocaleString('en-ZA')} · {formatZar(b.cents)}
          </label>
        ))}
        {quote.isError && <p role="alert" className="text-[14px] text-[#B42328] dark:text-[#FF9A9E]">{quote.error instanceof ApiError ? Object.values(quote.error.errors)[0]?.[0] ?? quote.error.message : t('common.error')}</p>}
        {quote.data && (
          <table className="w-full text-[13px]" aria-label={t('plan.price')}><tbody>
            {quote.data.lines.map((l, i) => <tr key={i} className="border-b border-line"><td className="py-1.5 pr-3">{l.description}</td><td className="py-1.5 text-right tabular-nums">{formatZar(l.amount_cents)}</td></tr>)}
            <tr><td className="pt-2 text-muted">{t('plan.vat')}</td><td className="pt-2 text-right tabular-nums">{formatZar(quote.data.vat_cents)}</td></tr>
            <tr><td className="pt-1 text-[15px] font-bold">{t('plan.total')}</td><td className="pt-1 text-right text-[15px] font-bold tabular-nums">{formatZar(quote.data.total_cents)}</td></tr>
          </tbody></table>
        )}
      </div>
    </Drawer>
  );
}

function MoveDrawer({ centre, programme, centres, onClose }: { centre: CentrePlan; programme: ProgrammeSeats; centres: CentrePlan[]; onClose: () => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const err = useErr();
  const others = centres.filter((c) => c.id !== centre.id);
  const [to, setTo] = useState(others[0]?.id ?? '');
  const [n, setN] = useState('');
  const move = useMutation({
    mutationFn: async () => (await api<{ data: Plan }>('/plan/move', { method: 'POST', body: { programme: programme.code, from: centre.id, to, seats: Number(n) } })).data,
    onSuccess: (d) => { qc.setQueryData(KEY, d); toast(t('plan.moved')); onClose(); },
    onError: err,
  });
  const ok = Number(n) >= 1 && Number(n) <= programme.free && to !== '';
  return (
    <Drawer open onClose={onClose} title={t('plan.moveTitle', { programme: programme.title })} subtitle={t('plan.moveHint', { free: programme.free, centre: centre.name })}
      footer={<Button loading={move.isPending} disabled={!ok} onClick={() => move.mutate()}>{t('plan.moveDo')}</Button>}>
      <div className="space-y-3">
        <label className="block text-[13px] font-semibold text-ink" htmlFor="move-to">{t('plan.moveTo')}</label>
        <select id="move-to" className={inputClass} value={to} onChange={(e) => setTo(e.target.value)}>{others.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select>
        <Field label={t('plan.moveSeats')} inputMode="numeric" value={n} onChange={(e) => setN(e.target.value.replace(/\D/g, '').slice(0, 5))} />
      </div>
    </Drawer>
  );
}

function RenameDrawer({ centre, onClose }: { centre: CentrePlan; onClose: () => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const err = useErr();
  const [name, setName] = useState(centre.name);
  const [address, setAddress] = useState(centre.address ?? '');
  const save = useMutation({
    mutationFn: async () => (await api<{ data: Plan }>(`/plan/centres/${centre.id}`, { method: 'PATCH', body: { name, address: address || null } })).data,
    onSuccess: (d) => { qc.setQueryData(KEY, d); toast(t('plan.renamed')); onClose(); },
    onError: err,
  });
  return (
    <Drawer open onClose={onClose} title={t('plan.renameTitle')} footer={<Button loading={save.isPending} disabled={name.trim().length < 2} onClick={() => save.mutate()}>{t('plan.save')}</Button>}>
      <div className="space-y-3">
        <Field label={t('plan.centreName')} value={name} onChange={(e) => setName(e.target.value)} />
        <Field label={t('plan.address')} value={address} onChange={(e) => setAddress(e.target.value)} />
      </div>
    </Drawer>
  );
}

type Renewal = { items: { centre: string; programme: string; seats: number }[]; quote: Quote & { starts_on: string } };

/** CP-5: renew everything for 12 months (or start the paid plan after the free trial): seats can be changed per row. */
function RenewDrawer({ plan, onClose }: { plan: Plan; onClose: () => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const err = useErr();
  const [seats, setSeats] = useState<Record<string, string>>({});
  const body = { seats: Object.fromEntries(Object.entries(seats).filter(([, v]) => v !== '').map(([k, v]) => [k, Number(v)])) };
  const q = useQuery({
    queryKey: ['plan-renewal', JSON.stringify(body)], retry: false, placeholderData: (prev) => prev,
    queryFn: async () => (await api<{ data: Renewal }>('/plan/renewal/quote', { method: 'POST', body })).data,
  });
  const renew = useMutation({
    mutationFn: async () => (await api<{ data: { opened: boolean; invoice: { id: string; number: string } } }>('/plan/renewal', { method: 'POST', body })).data,
    onSuccess: (r) => { void qc.invalidateQueries({ queryKey: KEY }); toast(t(r.opened ? 'plan.opened' : 'plan.renewInvoiced', { number: r.invoice.number })); onClose(); if (!r.opened) payNow(r.invoice.id); },
    onError: err,
  });
  const name = (id: string) => plan.centres.find((c) => c.id === id)?.name ?? '';
  const title = (centre: string, code: string) => plan.centres.find((c) => c.id === centre)?.programmes.find((g) => g.code === code)?.title ?? code;
  return (
    <Drawer open onClose={onClose} title={t(plan.trial ? 'plan.startPaid' : 'plan.renew')} width="max-w-xl"
      subtitle={q.data ? t('plan.renewPeriod', { from: day(q.data.quote.starts_on), to: day(q.data.quote.renews_on) }) : undefined}
      footer={<Button loading={renew.isPending} disabled={!q.data || q.isError} onClick={() => renew.mutate()}>{t('plan.order')}</Button>}>
      {!q.data ? (q.isError ? <p role="alert" className="text-[14px] text-[#B42328] dark:text-[#FF9A9E]">{q.error instanceof ApiError ? Object.values(q.error.errors)[0]?.[0] ?? q.error.message : t('common.error')}</p> : <Skeleton className="h-48 rounded-xl" />) : (
        <div className="space-y-4">
          <p className="text-[13px] text-muted">{t('plan.renewHint')}</p>
          <ul className="divide-y divide-line">
            {q.data.items.map((i) => {
              const key = `${i.centre}|${i.programme}`;
              return (
                <li key={key} className="flex items-center justify-between gap-3 py-2">
                  <span className="text-[14px] text-ink">{title(i.centre, i.programme)}<span className="block text-[12px] text-muted">{name(i.centre)}</span></span>
                  <Field label={t('plan.seats')} inputMode="numeric" className="w-28" value={seats[key] ?? String(i.seats)} onChange={(e) => setSeats({ ...seats, [key]: e.target.value.replace(/\D/g, '').slice(0, 5) })} />
                </li>
              );
            })}
          </ul>
          {q.isError && <p role="alert" className="text-[14px] text-[#B42328] dark:text-[#FF9A9E]">{q.error instanceof ApiError ? Object.values(q.error.errors)[0]?.[0] ?? q.error.message : t('common.error')}</p>}
          <table className="w-full text-[13px]" aria-label={t('plan.price')}><tbody>
            {q.data.quote.lines.map((l, i) => <tr key={i} className="border-b border-line"><td className="py-1.5 pr-3">{l.description}</td><td className="py-1.5 text-right tabular-nums">{formatZar(l.amount_cents)}</td></tr>)}
            <tr><td className="pt-2 text-muted">{t('plan.vat')}</td><td className="pt-2 text-right tabular-nums">{formatZar(q.data.quote.vat_cents)}</td></tr>
            <tr><td className="pt-1 text-[15px] font-bold">{t('plan.total')}</td><td className="pt-1 text-right text-[15px] font-bold tabular-nums">{formatZar(q.data.quote.total_cents)}</td></tr>
          </tbody></table>
          <p className="text-[13px] text-muted">{t('plan.payHow')}</p>
        </div>
      )}
    </Drawer>
  );
}

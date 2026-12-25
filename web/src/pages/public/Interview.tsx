import { useEffect, useState, type CSSProperties } from 'react';
import { useParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CalendarCheck, CalendarPlus, Clock, MapPin, Phone, ShieldCheck, Video } from 'lucide-react';
import { Button, Card, cx, inputClass, Skeleton } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { TestCodeHint } from '../../components/auth/TestCodeHint';
import { intlLocale } from '@simuwork/core';

type Slot = { id: string; starts_at: string; minutes: number; place: string; online: boolean };
type View = { status: 'invited' | 'booked' | 'done'; outcome: string | null; with: string | null; kind: 'academy' | 'project' | 'company'; project: string | null; booked: Slot | null; slots: Slot[]; screening: { question: string; options: string[] }[] };
type Brand = { logo: string | null; colour: string; initials: string; phone: string | null; email: string | null };
type Info = { provider: string; programme: string; first_name: string; phone_hint: string; brand: Brand; with: string | null };

/**
 * U7-3b, redesigned in OB-5 (20 Dec 2026): an applicant's invite-only interview page, in the academy's own logo and
 * colour and addressed to the applicant by name. Nothing shows until the one-time code sent to the applicant's own
 * phone is entered; then they answer the short screening test (if any), pick a time from cards grouped by day, and
 * get a confirmation with the place or the online link and "Add to calendar".
 */
export default function Interview() {
  const { token = '' } = useParams();
  const { t, needStaff, staffReady } = useI18n();
  useEffect(() => needStaff(), [needStaff]); // this page's text loads with the site part (PE-1a: kept out of the first load)
  const [session, setSession] = useState<string | null>(null);
  const info = useQuery({ queryKey: ['interview', token], retry: false, queryFn: async () => (await api<{ data: Info }>(`/interview/${token}`)).data });
  const view = useQuery<View>({ queryKey: ['interview-view', token], enabled: false }); // follows the booking below
  if (info.isError && staffReady) return <Shell><Card className="p-6 text-center text-[15px] text-ink">{t('iv.expired')}</Card></Shell>;
  if (!staffReady || !info.data) return <Shell><Skeleton className="h-48 rounded-2xl" /></Shell>;
  const i = info.data;
  const done = view.data?.booked != null;
  return (
    <Shell brand={i.brand} provider={i.provider}>
      <div>
        <h1 className="text-[24px] font-bold leading-tight text-ink">{t(done ? 'iv.hiBooked' : 'iv.hi', { name: i.first_name })}</h1>
        <p className="mt-1.5 text-[15px] text-muted">{i.with ? t('iv.leadWith', { company: i.with, programme: i.programme }) : t('iv.lead', { provider: i.provider, programme: i.programme })}</p>
      </div>
      {session ? <Booking token={token} session={session} info={i} /> : <Code token={token} hint={i.phone_hint} onOpen={setSession} />}
    </Shell>
  );
}

function Shell({ children, brand, provider }: { children: React.ReactNode; brand?: Brand; provider?: string }) {
  const { t } = useI18n();
  return (
    <div className="min-h-dvh bg-bg" style={brand ? ({ '--iv': brand.colour } as CSSProperties) : undefined}>
      {brand && (
        <header className="border-t-4 border-[var(--iv)] bg-surface">
          <div className="mx-auto flex max-w-xl items-center gap-3 px-4 py-3">
            {brand.logo ? <img src={brand.logo} alt="" className="h-9 w-auto max-w-[140px] object-contain" /> : <span aria-hidden className="grid size-9 place-items-center rounded-lg bg-[var(--iv)] text-[14px] font-bold text-white">{brand.initials}</span>}
            <span className="text-[15px] font-bold text-ink">{provider}</span>
          </div>
        </header>
      )}
      <main className="sw-in mx-auto max-w-xl space-y-4 px-4 py-6">{children}</main>
      {brand && (brand.phone || brand.email) && (
        <p className="mx-auto max-w-xl px-4 pb-8 text-[13px] text-muted">
          {t('iv.questions')} {brand.phone && <a className="font-semibold text-ink underline" href={`tel:${brand.phone}`}>{brand.phone}</a>}{brand.phone && brand.email ? ' · ' : ''}{brand.email && <a className="font-semibold text-ink underline" href={`mailto:${brand.email}`}>{brand.email}</a>}
        </p>
      )}
    </div>
  );
}

function Code({ token, hint, onOpen }: { token: string; hint: string; onOpen: (session: string) => void }) {
  const { t } = useI18n();
  const [sent, setSent] = useState(false);
  const [code, setCode] = useState('');
  const send = useMutation({ mutationFn: () => api(`/interview/${token}/code`, { method: 'POST' }), onSuccess: () => setSent(true) });
  const verify = useMutation({ mutationFn: () => api<{ data: { session: string } }>(`/interview/${token}/verify`, { method: 'POST', body: { code } }), onSuccess: (r) => onOpen(r.data.session) });
  return (
    <Card className="space-y-3 p-5">
      <p className="flex items-start gap-2 text-[14px] text-ink"><ShieldCheck className="mt-0.5 size-5 shrink-0 text-[var(--iv,var(--color-brand))]" />{t('iv.why', { hint })}</p>
      {send.isError && <p role="alert" className="text-[13px] text-[#C92A2F]">{send.error instanceof ApiError ? Object.values(send.error.errors)[0]?.[0] ?? send.error.message : t('common.error')}</p>}
      {!sent ? <Button className="w-full" size="lg" loading={send.isPending} onClick={() => send.mutate()}>{t('iv.sendCode')}</Button> : (
        <>
          <label className="block text-[13px] font-semibold text-ink">{t('iv.code')}
            <input className={cx(inputClass, 'mt-1 text-center text-[20px] tracking-[0.4em]')} inputMode="numeric" autoComplete="one-time-code" maxLength={8} value={code} onChange={(e) => setCode(e.target.value.trim())} />
          </label>
          <TestCodeHint onUse={setCode} />
          {verify.isError && <p role="alert" className="text-[13px] text-[#C92A2F]">{verify.error instanceof ApiError ? Object.values(verify.error.errors)[0]?.[0] ?? verify.error.message : t('common.error')}</p>}
          <Button className="w-full" size="lg" disabled={code.length < 4} loading={verify.isPending} onClick={() => verify.mutate()}>{t('iv.open')}</Button>
          <button type="button" className="w-full text-[13px] font-semibold text-brand" onClick={() => send.mutate()}>{t('iv.resend')}</button>
        </>
      )}
    </Card>
  );
}

function Booking({ token, session, info }: { token: string; session: string; info: Info }) {
  const { t, locale } = useI18n();
  const qc = useQueryClient();
  const headers = { 'X-Interview-Session': session };
  const q = useQuery({ queryKey: ['interview-view', token], queryFn: async () => (await api<{ data: View }>(`/interview/${token}/view`, { headers })).data });
  const [answers, setAnswers] = useState<Record<number, number>>({});
  const [slot, setSlot] = useState<string | null>(null);
  const book = useMutation({
    mutationFn: () => api<{ data: View }>(`/interview/${token}/book`, { method: 'POST', headers, body: { slot_id: slot, answers: (q.data?.screening ?? []).map((_, n) => answers[n] ?? -1) } }),
    onSuccess: (r) => qc.setQueryData(['interview-view', token], r.data),
  });
  const loc = intlLocale(locale);
  const day = (iso: string) => new Date(iso).toLocaleDateString(loc, { weekday: 'long', day: 'numeric', month: 'long' });
  const time = (iso: string) => new Date(iso).toLocaleTimeString(loc, { hour: '2-digit', minute: '2-digit' });
  const v = q.data;
  if (!v) return <Skeleton className="h-48 rounded-2xl" />;
  if (v.booked) return <Booked slot={v.booked} info={info} day={day} time={time} />;

  const days = new Map<string, Slot[]>();
  for (const s of v.slots) days.set(day(s.starts_at), [...(days.get(day(s.starts_at)) ?? []), s]);
  const ready = slot !== null && v.screening.every((_, n) => answers[n] !== undefined);
  return (
    <div className="space-y-4">
      {v.screening.length > 0 && (
        <Card className="space-y-4 p-5" aria-label={t('iv.screening')}>
          <div><p className="font-bold text-ink">{t('iv.screening')}</p><p className="text-[13px] text-muted">{t('iv.screeningHint')}</p></div>
          {v.screening.map((s, n) => (
            <fieldset key={n}><legend className="text-[14px] font-semibold text-ink">{n + 1}. {s.question}</legend>
              {s.options.map((o, k) => <label key={k} className="mt-1 flex items-center gap-2 text-[14px]"><input type="radio" name={`q${n}`} checked={answers[n] === k} onChange={() => setAnswers({ ...answers, [n]: k })} />{o}</label>)}
            </fieldset>
          ))}
        </Card>
      )}
      <Card className="space-y-4 p-5" aria-label={t('iv.pickTime')}>
        <p className="font-bold text-ink">{t('iv.pickTime')}</p>
        {v.slots.length === 0 && <p className="text-[14px] text-muted">{t('iv.noSlots')}</p>}
        {[...days.entries()].map(([d, list]) => (
          <section key={d} aria-label={d}>
            <h3 className="mb-2 text-[13px] font-semibold text-muted">{d}</h3>
            <div className="grid gap-2 sm:grid-cols-2">
              {list.map((s) => (
                <label key={s.id} className={cx('flex cursor-pointer flex-col gap-1 rounded-xl border-2 p-3 text-[14px] transition-colors', slot === s.id ? 'border-[var(--iv,var(--color-brand))] bg-brand-soft/30' : 'border-line hover:border-muted')}>
                  <input type="radio" name="slot" className="sr-only" checked={slot === s.id} onChange={() => setSlot(s.id)} />
                  <span className="text-[17px] font-bold text-ink">{time(s.starts_at)}</span>
                  <span className="flex items-center gap-1.5 text-muted"><Clock className="size-3.5" />{t('iv.minutes', { n: s.minutes })}</span>
                  <span className="flex items-center gap-1.5 text-muted">{s.online ? <><Video className="size-3.5" />{t('iv.online')}</> : <><MapPin className="size-3.5 shrink-0" /><span className="line-clamp-2">{s.place}</span></>}</span>
                </label>
              ))}
            </div>
          </section>
        ))}
        {book.isError && <p role="alert" className="text-[13px] text-[#C92A2F]">{book.error instanceof ApiError ? Object.values(book.error.errors)[0]?.[0] ?? book.error.message : t('common.error')}</p>}
        {v.slots.length > 0 && <Button className="w-full" size="lg" disabled={!ready} loading={book.isPending} onClick={() => book.mutate()}>{t('iv.book')}</Button>}
      </Card>
    </div>
  );
}

function Booked({ slot, info, day, time }: { slot: Slot; info: Info; day: (iso: string) => string; time: (iso: string) => string }) {
  const { t } = useI18n();
  const start = new Date(slot.starts_at);
  const end = new Date(start.getTime() + slot.minutes * 60000);
  const title = t('iv.calTitle', { provider: info.with ?? info.provider });
  const details = t('iv.calDetails', { programme: info.programme });
  const stamp = (d: Date) => d.toISOString().replace(/[-:]/g, '').replace(/\.\d{3}/, '');
  const google = `https://calendar.google.com/calendar/render?action=TEMPLATE&text=${encodeURIComponent(title)}&dates=${stamp(start)}/${stamp(end)}&details=${encodeURIComponent(details)}&location=${encodeURIComponent(slot.place)}`;
  const ics = () => {
    const esc = (s: string) => s.replace(/[\\,;]/g, (c) => `\\${c}`).replace(/\n/g, '\\n');
    const body = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Julo Code Simulators//Interview//EN', 'BEGIN:VEVENT', `UID:${slot.id}@interview`, `DTSTAMP:${stamp(new Date())}`,
      `DTSTART:${stamp(start)}`, `DTEND:${stamp(end)}`, `SUMMARY:${esc(title)}`, `DESCRIPTION:${esc(details)}`, `LOCATION:${esc(slot.place)}`, 'END:VEVENT', 'END:VCALENDAR'].join('\r\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([body], { type: 'text/calendar' }));
    a.download = 'interview.ics';
    a.click();
    URL.revokeObjectURL(a.href);
  };
  return (
    <Card className="overflow-hidden" aria-label={t('iv.bookedTitle')}>
      <div className="flex items-center gap-2 bg-[#E6F6F1] px-5 py-3 font-bold text-[#0B7A5C]"><CalendarCheck className="size-5" />{t('iv.bookedTitle')}</div>
      <div className="space-y-3 p-5 text-[15px]">
        <div>
          <p className="text-[20px] font-bold text-ink">{day(slot.starts_at)}</p>
          <p className="text-[15px] text-muted">{time(slot.starts_at)} · {t('iv.minutes', { n: slot.minutes })}</p>
        </div>
        {slot.online ? (
          <div className="space-y-2">
            <p className="flex items-center gap-2 text-ink"><Video className="size-4" />{t('iv.onlineBooked')}</p>
            <a href={slot.place} target="_blank" rel="noopener noreferrer" className="inline-flex h-11 items-center gap-2 rounded-xl bg-[var(--iv,var(--color-brand))] px-5 font-semibold text-white"><Video className="size-4" />{t('iv.join')}</a>
          </div>
        ) : (
          <p className="flex items-start gap-2 text-ink"><MapPin className="mt-1 size-4 shrink-0" /><a className="underline" href={`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(slot.place)}`} target="_blank" rel="noopener noreferrer">{slot.place}</a></p>
        )}
        {info.with && <p className="text-muted">{t('iv.with', { company: info.with })}</p>}
        <div className="flex flex-wrap gap-2 pt-1">
          <a href={google} target="_blank" rel="noopener noreferrer" className="inline-flex h-10 items-center gap-2 rounded-xl border border-line px-4 text-[14px] font-semibold text-ink"><CalendarPlus className="size-4" />{t('iv.calGoogle')}</a>
          <button type="button" onClick={ics} className="inline-flex h-10 items-center gap-2 rounded-xl border border-line px-4 text-[14px] font-semibold text-ink"><CalendarPlus className="size-4" />{t('iv.calOther')}</button>
        </div>
        <p className="rounded-xl bg-surface-2 p-3 text-[13px] text-muted">{t(slot.online ? 'iv.bringOnline' : 'iv.bring')}</p>
        {info.brand.phone && <p className="flex items-center gap-2 text-[13px] text-muted"><Phone className="size-3.5" />{t('iv.cantCome')} <a href={`tel:${info.brand.phone}`} className="font-semibold text-ink underline">{info.brand.phone}</a></p>}
      </div>
    </Card>
  );
}

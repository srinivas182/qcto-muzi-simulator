import { useState } from 'react';
import { useParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CalendarCheck, ShieldCheck } from 'lucide-react';
import { Button, Card, cx, inputClass, Skeleton } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { TestCodeHint } from '../../components/auth/TestCodeHint';
import { intlLocale } from '@simuwork/core';

type Slot = { id: string; starts_at: string; minutes: number; place: string };
type View = { status: 'invited' | 'booked' | 'done'; outcome: string | null; with: string | null; booked: Slot | null; slots: Slot[]; screening: { question: string; options: string[] }[] };

/**
 * U7-3b: an applicant's invite-only interview page. Nothing shows until the one-time code sent to the applicant's
 * own phone is entered; then they answer the short screening test (if any) and pick a time.
 */
export default function Interview() {
  const { token = '' } = useParams();
  const { t } = useI18n();
  const [session, setSession] = useState<string | null>(null);
  const info = useQuery({ queryKey: ['interview', token], retry: false, queryFn: () => api<{ data: { provider: string; programme: string; first_name: string; phone_hint: string } }>(`/interview/${token}`) });
  if (info.isError) return <Shell><Card className="p-6 text-center text-[15px] text-ink">{t('iv.expired')}</Card></Shell>;
  if (!info.data) return <Shell><Skeleton className="h-48 rounded-2xl" /></Shell>;
  const i = info.data.data;
  return (
    <Shell>
      <div><h1 className="text-[22px] font-bold text-ink">{t('iv.title', { name: i.first_name })}</h1><p className="mt-1 text-[14px] text-muted">{t('iv.lead', { provider: i.provider, programme: i.programme })}</p></div>
      {session ? <Booking token={token} session={session} /> : <Code token={token} hint={i.phone_hint} onOpen={setSession} />}
    </Shell>
  );
}

function Shell({ children }: { children: React.ReactNode }) {
  return <main className="sw-in mx-auto max-w-xl space-y-4 px-4 py-8">{children}</main>;
}

function Code({ token, hint, onOpen }: { token: string; hint: string; onOpen: (session: string) => void }) {
  const { t } = useI18n();
  const [sent, setSent] = useState(false);
  const [code, setCode] = useState('');
  const send = useMutation({ mutationFn: () => api(`/interview/${token}/code`, { method: 'POST' }), onSuccess: () => setSent(true) });
  const verify = useMutation({ mutationFn: () => api<{ data: { session: string } }>(`/interview/${token}/verify`, { method: 'POST', body: { code } }), onSuccess: (r) => onOpen(r.data.session) });
  return (
    <Card className="space-y-3 p-5">
      <p className="flex items-start gap-2 text-[14px] text-ink"><ShieldCheck className="mt-0.5 size-5 shrink-0 text-brand" />{t('iv.why', { hint })}</p>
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

function Booking({ token, session }: { token: string; session: string }) {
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
  const when = (s: Slot) => new Date(s.starts_at).toLocaleString(intlLocale(locale), { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' });
  const v = q.data;
  if (!v) return <Skeleton className="h-48 rounded-2xl" />;
  if (v.booked) {
    return (
      <Card className="space-y-2 p-5 text-[15px]" aria-label={t('iv.bookedTitle')}>
        <p className="flex items-center gap-2 font-bold text-ink"><CalendarCheck className="size-5 text-[#0B7A5C]" />{t('iv.bookedTitle')}</p>
        <p>{when(v.booked)} · {v.booked.place}</p>
        {v.with && <p className="text-muted">{t('iv.with', { company: v.with })}</p>}
        <p className="text-[13px] text-muted">{t('iv.bring')}</p>
      </Card>
    );
  }
  const ready = slot !== null && v.screening.every((_, n) => answers[n] !== undefined);
  return (
    <div className="space-y-4">
      {v.screening.length > 0 && (
        <Card className="space-y-4 p-5" aria-label={t('iv.screening')}>
          <p className="font-bold text-ink">{t('iv.screening')}</p>
          {v.screening.map((s, n) => (
            <fieldset key={n}><legend className="text-[14px] font-semibold text-ink">{n + 1}. {s.question}</legend>
              {s.options.map((o, k) => <label key={k} className="mt-1 flex items-center gap-2 text-[14px]"><input type="radio" name={`q${n}`} checked={answers[n] === k} onChange={() => setAnswers({ ...answers, [n]: k })} />{o}</label>)}
            </fieldset>
          ))}
        </Card>
      )}
      <Card className="space-y-2 p-5" aria-label={t('iv.pickTime')}>
        <p className="font-bold text-ink">{t('iv.pickTime')}</p>
        {v.slots.length === 0 ? <p className="text-[14px] text-muted">{t('iv.noSlots')}</p> : v.slots.map((s) => (
          <label key={s.id} className={cx('flex cursor-pointer items-start gap-2 rounded-xl border p-3 text-[14px]', slot === s.id ? 'border-brand bg-brand-soft/40' : 'border-line')}>
            <input type="radio" name="slot" checked={slot === s.id} onChange={() => setSlot(s.id)} className="mt-1" />
            <span><span className="font-semibold text-ink">{when(s)}</span><span className="block text-muted">{s.place} · {t('iv.minutes', { n: s.minutes })}</span></span>
          </label>
        ))}
        {book.isError && <p role="alert" className="text-[13px] text-[#C92A2F]">{book.error instanceof ApiError ? Object.values(book.error.errors)[0]?.[0] ?? book.error.message : t('common.error')}</p>}
        <Button className="w-full" size="lg" disabled={!ready} loading={book.isPending} onClick={() => book.mutate()}>{t('iv.book')}</Button>
      </Card>
    </div>
  );
}

import { useEffect, useRef, useState } from 'react';
import { Link, useParams, useSearchParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Camera, CircleCheck, Flame, MapPin, WifiOff } from 'lucide-react';
import { newId, ATTENDANCE_AT_RISK, attendanceStreak, type AttendanceCheckIn, type AttendanceFlag, type AttendanceStatus, type MyAttendance, intlLocale } from '@simuwork/core';
import { Badge, Button, Card, cx, inputClass, Skeleton, useToast } from '../../components/ui';
import { Confetti } from '../../components/rewards/Rewards';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { blobToDataUrl, compressPhoto, dataUrlToBlob } from '../../lib/photo';
import { CheckInPhone } from '../../components/learn/CheckInPhone';

type Waiting = AttendanceCheckIn & { selfie?: string };
const KEY = 'sw.attendance';
const waiting = (): Waiting[] => { try { return JSON.parse(localStorage.getItem(KEY) ?? '[]') as Waiting[]; } catch { return []; } };
const keep = (list: Waiting[]) => { try { localStorage.setItem(KEY, JSON.stringify(list)); } catch { /* full */ } };
type Result = { status: AttendanceStatus; flags: AttendanceFlag[]; enrolment_id?: string };

async function send(body: AttendanceCheckIn, selfie?: Blob): Promise<Result> {
  const form = new FormData();
  for (const [k, v] of Object.entries(body)) if (v !== undefined && v !== null) form.append(k, typeof v === 'boolean' ? (v ? '1' : '0') : String(v));
  if (selfie) form.append('selfie', selfie, 'me.jpg');
  return (await api<{ data: Result }>('/learn/attendance/check-in', { method: 'POST', body: form })).data;
}

/** Send check-ins saved while offline, oldest first; drops ones the server refuses (a wrong code). */
export async function sendWaitingCheckIns(): Promise<number> {
  let sent = 0;
  for (const w of waiting()) {
    try {
      const { selfie, ...body } = w;
      await send(body, selfie ? await dataUrlToBlob(selfie) : undefined);
      sent++;
    } catch (e) {
      if (!(e instanceof ApiError)) break;
    }
    keep(waiting().filter((x) => x.client_id !== w.client_id));
  }
  return sent;
}

/** Where the phone is, if it will say within 8 seconds (never required: indoors GPS often fails). */
const where = () => new Promise<GeolocationPosition | null>((ok) => {
  if (!('geolocation' in navigator)) { ok(null); return; }
  const giveUp = window.setTimeout(() => ok(null), 8000); // an unanswered permission prompt never calls back
  navigator.geolocation.getCurrentPosition((p) => { window.clearTimeout(giveUp); ok(p); }, () => { window.clearTimeout(giveUp); ok(null); }, { enableHighAccuracy: true, timeout: 8000, maximumAge: 60_000 });
});

/**
 * Learner: check in to class (Sprint 8.2). Scanning the class screen with the phone's camera opens this page with
 * the code filled in; otherwise type the six digits. Location and a selfie help the facilitator trust the mark.
 */
export default function Attendance() {
  const { eid } = useParams();
  const [params] = useSearchParams();
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [done, setDone] = useState<Result | 'queued' | null>(null);
  // Opened from the class screen's QR code, the class is known only after checking in.
  const target = eid ?? (done && done !== 'queued' ? done.enrolment_id : undefined);
  const mine = useQuery({ queryKey: ['my-attendance', target], enabled: !!target, queryFn: () => api<{ data: MyAttendance }>(`/learn/enrolments/${target}/attendance`) });
  const [code, setCode] = useState(params.get('c') ?? '');
  const session = params.get('s');
  const [selfie, setSelfie] = useState<Blob | null>(null);
  const [preview, setPreview] = useState<string | null>(null);
  const [consent, setConsent] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [queued, setQueued] = useState(waiting().length);
  const [needSelfie, setNeedSelfie] = useState(false);
  const file = useRef<HTMLInputElement>(null);
  useEffect(() => {
    const flush = () => void sendWaitingCheckIns().then((n) => { setQueued(waiting().length); if (n) void qc.invalidateQueries({ queryKey: ['my-attendance'] }); });
    flush();
    window.addEventListener('online', flush);
    return () => window.removeEventListener('online', flush);
  }, [qc]);
  useEffect(() => () => { if (preview) URL.revokeObjectURL(preview); }, [preview]);

  const submit = async () => {
    setBusy(true); setError(null);
    const pos = await where();
    const body: AttendanceCheckIn = {
      client_id: newId(), ...(eid ? { enrolment_id: eid } : {}), session_id: session, code: code.replace(/\D/g, ''),
      latitude: pos?.coords.latitude ?? null, longitude: pos?.coords.longitude ?? null, accuracy_m: pos ? Math.round(pos.coords.accuracy) : null,
      consent: selfie ? consent : undefined,
    };
    try {
      setDone(await send(body, selfie ?? undefined));
      void qc.invalidateQueries({ queryKey: ['my-attendance'] });
    } catch (e) {
      if (e instanceof ApiError) {
        const first = Object.entries(e.errors)[0];
        setError(first?.[0] === 'consent' ? t('ck.needConsent') : first?.[0] === 'selfie' ? t('ck.selfieRequired') : first?.[1]?.[0] ?? e.message);
        if (first?.[0] === 'selfie') setNeedSelfie(true);
      } else {
        keep([...waiting(), { ...body, at: new Date().toISOString(), offline: true, selfie: selfie ? await blobToDataUrl(selfie) : undefined }]);
        setQueued(waiting().length); setDone('queued');
      }
    } finally { setBusy(false); }
  };

  const m = mine.data?.data;
  const selfieAsked = needSelfie || !!m?.selfie_required;
  const streak = m ? attendanceStreak(m.sessions) : 0;
  const date = (iso: string) => new Date(iso).toLocaleDateString(intlLocale(locale), { weekday: 'short', day: 'numeric', month: 'short' });
  return (
    <div className="sw-in mx-auto max-w-md space-y-4">
      <Link to={eid ? `/learn/enrolments/${eid}` : '/learn'} className="inline-flex items-center gap-1 text-[14px] font-semibold text-brand hover:underline"><ArrowLeft className="size-4" />{t('nav.learn')}</Link>
      <h1 className="text-[24px] font-bold text-ink">{t('ck.title')}</h1>
      <CheckInPhone highlight={params.get('register') === '1'} />

      {done ? (
        <Card className="relative overflow-hidden p-6 text-center">
          {done !== 'queued' && <Confetti />}
          {done === 'queued' ? <WifiOff className="mx-auto size-14 text-[#8A5A00]" /> : <CircleCheck className="sw-pop mx-auto size-16 text-[#16A34A]" />}
          <p className="mt-3 text-[20px] font-bold text-ink">{t(done === 'queued' ? 'ck.queued' : done.status === 'late' ? 'ck.inLate' : 'ck.in')}</p>
          {done !== 'queued' && streak > 0 && <p className="mt-2 inline-flex items-center gap-1.5 text-[15px] font-semibold text-[#C2410C]"><Flame className="size-5" />{t('ck.streak', { n: streak })}</p>}
          {done !== 'queued' && done.flags.includes('outside') && <p className="mt-2 text-[13px] text-muted">{t('ck.outside')}</p>}
          <Link to={target ? `/learn/enrolments/${target}` : '/learn'} className="mt-5 block"><Button className="w-full" size="lg">{t('ck.toClass')}</Button></Link>
        </Card>
      ) : (
        <Card className="space-y-4 p-5">
          <p className="text-[14px] text-muted">{t(session ? 'ck.scanned' : 'ck.lead')}</p>
          <label className="block text-[13px] font-semibold text-ink">{t('ck.code')}
            <input inputMode="numeric" autoComplete="one-time-code" maxLength={7} autoFocus={!code} value={code} onChange={(e) => setCode(e.target.value.replace(/[^\d ]/g, ''))}
              className={cx(inputClass, 'mt-1 h-16 text-center font-mono text-[32px] font-bold tracking-[0.3em]')} placeholder="000 000" />
          </label>
          <div className="space-y-2">
            <input ref={file} id="ck-selfie" type="file" accept="image/*" capture="user" className="sr-only" onChange={async (e) => {
              const f = e.target.files?.[0];
              if (!f) return;
              try { const b = await compressPhoto(f, 150 * 1024, 480); setSelfie(b); setPreview(URL.createObjectURL(b)); } catch { toast(t('as.lb.photoFail'), 'error'); }
            }} />
            <div className="flex items-center gap-3">
              {preview ? <img src={preview} alt="" className="size-14 rounded-full object-cover" /> : null}
              <label htmlFor="ck-selfie" className="inline-flex h-11 cursor-pointer items-center gap-2 rounded-xl border border-line px-4 text-[14px] font-semibold text-ink"><Camera className="size-4" />{t(selfie ? 'ck.selfieAgain' : 'ck.selfie')}</label>
            </div>
            {selfie && <label className="flex items-start gap-2 text-[13px] text-muted"><input type="checkbox" className="mt-0.5 size-4 accent-[var(--brand-primary)]" checked={consent} onChange={(e) => setConsent(e.target.checked)} />{t('ck.consent')}</label>}
          </div>
          {selfieAsked && !selfie && <p className="text-[13px] font-medium text-[#8A5A00]">{t('ck.selfieRequired')}</p>}
          <p className="flex items-center gap-1.5 text-[12px] text-muted"><MapPin className="size-3.5" />{t('ck.location')}</p>
          {error && <p role="alert" className="text-[13px] text-[#C92A2F]">{error}</p>}
          <Button className="w-full" size="lg" loading={busy} disabled={code.replace(/\D/g, '').length !== 6 || (!!selfie && !consent) || (selfieAsked && !selfie)} onClick={() => void submit()}>{t('ck.send')}</Button>
        </Card>
      )}
      {queued > 0 && <p role="status" className="flex items-center gap-2 rounded-xl bg-[#FFF4E5] px-3 py-2 text-[14px] text-[#7A4B00]"><WifiOff className="size-4" />{t('ck.waiting', { n: queued })}</p>}

      {eid && (!m ? <Skeleton className="h-32 rounded-2xl" /> : (
        <Card className="space-y-3 p-5">
          <div className="flex items-center gap-4">
            <div><p className={cx('text-[28px] font-bold tabular-nums', m.rate !== null && m.rate < ATTENDANCE_AT_RISK ? 'text-[#B42328]' : 'text-ink')}>{m.rate === null ? '–' : `${m.rate}%`}</p><p className="text-[12px] text-muted">{t('ck.rate')}</p></div>
            <div className="ml-auto text-right"><p className="inline-flex items-center gap-1 text-[22px] font-bold text-[#C2410C]"><Flame className="size-5" />{streak}</p><p className="text-[12px] text-muted">{t('ck.inARow')}</p></div>
          </div>
          {m.rate !== null && m.rate < ATTENDANCE_AT_RISK && <p className="rounded-xl bg-[#FDECEC] px-3 py-2 text-[13px] text-[#B42328]">{t('ck.atRisk', { n: ATTENDANCE_AT_RISK })}</p>}
          <div className="flex flex-wrap gap-1.5" aria-label={t('ck.history')}>
            {[...m.sessions].reverse().map((s) => (
              <span key={s.id} title={`${date(s.starts_at)}${s.title ? ` · ${s.title}` : ''}`} className={cx('size-5 rounded-md', s.status === 'present' ? 'bg-[#16A34A]' : s.status === 'late' ? 'bg-[#F59E0B]' : s.status === 'absent' ? 'bg-[#DC2626]' : 'border border-dashed border-line')} />
            ))}
          </div>
          <div className="flex gap-3 text-[12px] text-muted">
            <Badge tone="success">{t('ck.present')}</Badge><Badge tone="warning">{t('ck.late')}</Badge><Badge tone="danger">{t('ck.absent')}</Badge>
          </div>
        </Card>
      ))}
    </div>
  );
}

import { useEffect, useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Bell, CalendarCheck, Camera, CircleCheck, Clock, FileDown, Hand, LogOut, Lock, MapPinOff, Maximize2, MapPin, Smartphone, TriangleAlert, Users, UserX, WifiOff } from 'lucide-react';
import { attendanceLink, type PracticalPatternsData, type AttendanceRegister, type AttendanceRow, type AttendanceStatus, type AttendanceToday } from '@simuwork/core';
import { Badge, Button, Card, cx, inputClass, Skeleton, useToast } from '../../components/ui';
import { QrCode } from '../../components/cohorts/QrCode';
import { API_BASE, api, ApiError, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { useSession } from '../../lib/session';
import { HelpFlag } from '../../components/attendance/HelpFlag';
import { HelpBar } from '../../components/attendance/HelpBar';
import { signingLocation } from '../../lib/signingLocation';
import { PhoneDecision } from '../../components/cohorts/PhoneDecision';

const time = (iso: string) => new Date(iso).toLocaleTimeString('en-ZA', { hour: '2-digit', minute: '2-digit' });

/** Facilitator: today's registers, open a new one, and run a live register (Sprint 8.2). */
export default function Attendance() {
  const { id } = useParams();
  return id ? <LiveRegister id={id} /> : <Today />;
}

function Today() {
  const { t } = useI18n();
  const toast = useToast();
  const nav = useNavigate();
  const q = useQuery({ queryKey: ['attendance-today'], queryFn: () => api<{ data: AttendanceToday }>('/attendance/today') });
  const d = q.data?.data;
  const [params] = useSearchParams();
  const asked = params.get('cohort'); // 5c-4: "Open register" on the class page picks the class
  const [cohort, setCohort] = useState('');
  useEffect(() => { if (asked && d?.cohorts.some((c) => c.id === asked)) setCohort(asked); }, [asked, d]);
  const [title, setTitle] = useState('');
  const [minutes, setMinutes] = useState(180);
  const [online, setOnline] = useState(false);
  const [noSelfie, setNoSelfie] = useState(false); // W6.3: switch the selfie off for this register only
  const [clash, setClash] = useState<string | null>(null); // ONE-1: the class's register that is still open
  const open = useMutation({
    onMutate: () => setClash(null),
    mutationFn: async (replace?: boolean) => {
      const start = new Date();
      start.setSeconds(0, 0);
      const where = online ? { location: 'unavailable' as const } : await signingLocation(); // 5c-4: where the register was opened
      return api<{ data: AttendanceRegister }>(`/cohorts/${cohort || d?.cohorts[0]?.id}/attendance-sessions`, { method: 'POST', body: {
        starts_at: start.toISOString(), ends_at: new Date(start.getTime() + minutes * 60_000).toISOString(), title: title.trim() || null, place: online ? 'online' : 'centre', ...(noSelfie ? { selfie: false } : {}), ...(replace === true ? { replace: true } : {}), ...where,
      } });
    },
    onSuccess: (r) => nav(`/teach/attendance/${r.data.id}`),
    onError: (e) => {
      const m = e instanceof ApiError ? e.errors.open?.[0] : undefined;
      if (m?.startsWith('already_open:')) { setClash(m.slice('already_open:'.length)); return; }
      toast(e instanceof ApiError ? e.message : t('common.error'), 'error');
    },
  });

  return (
    <div className="sw-in mx-auto max-w-3xl space-y-5">
      <div><h1 className="text-[26px] font-bold tracking-tight text-ink">{t('at.title')}</h1><p className="mt-1 text-[14px] text-muted">{t('at.lead')}</p></div>
      {!d ? <Skeleton className="h-48 rounded-2xl" /> : (
        <>
          {d.sessions.length > 0 && (
            <Card className="p-0">
              <ul className="divide-y divide-line">
                {d.sessions.map((s) => (
                  <li key={s.id}>
                    <Link to={`/teach/attendance/${s.id}`} className="flex items-center gap-3 px-4 py-3 hover:bg-surface-2">
                      <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-soft text-brand"><CalendarCheck className="size-5" /></span>
                      <div className="min-w-0 flex-1">
                        <p className="font-semibold text-ink">{s.cohort.name}{s.title ? ` · ${s.title}` : ''}</p>
                        <p className="text-[13px] text-muted">{`${time(s.starts_at)}–${time(s.ends_at)}`} · {t('at.countLine', { present: s.counts.present + s.counts.late, total: s.rows.length })}</p>
                      </div>
                      {s.closed ? <Badge><Lock className="size-3" />{t('at.closed')}</Badge> : <Badge tone="success">{t('at.open')}</Badge>}
                    </Link>
                  </li>
                ))}
              </ul>
            </Card>
          )}
          {d.cohorts.length === 0 ? <Card className="p-6 text-center text-[14px] text-muted">{t('at.noClasses')}</Card> : (
            <Card className="space-y-4 p-5">
              <h2 className="text-[16px] font-semibold text-ink">{t('at.new')}</h2>
              <div className="grid gap-3 sm:grid-cols-2">
                <label className="text-[13px] font-semibold text-ink">{t('at.class')}
                  <select className={cx(inputClass, 'mt-1')} value={cohort || d.cohorts[0]!.id} onChange={(e) => setCohort(e.target.value)}>{d.cohorts.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select>
                </label>
                <label className="text-[13px] font-semibold text-ink">{t('at.topic')}<input className={cx(inputClass, 'mt-1')} maxLength={120} value={title} onChange={(e) => setTitle(e.target.value)} placeholder={t('at.topicHint')} /></label>
                <label className="text-[13px] font-semibold text-ink">{t('at.length')}
                  <select className={cx(inputClass, 'mt-1')} value={minutes} onChange={(e) => setMinutes(Number(e.target.value))}>{[60, 120, 180, 240, 360, 480].map((m) => <option key={m} value={m}>{t('at.hours', { n: m / 60 })}</option>)}</select>
                </label>
                <label className="flex items-center gap-2 self-end pb-2 text-[14px] text-ink"><input type="checkbox" className="size-4 accent-[var(--brand-primary)]" checked={online} onChange={(e) => setOnline(e.target.checked)} />{t('at.online')}</label>
                <label className="flex items-center gap-2 self-end pb-2 text-[14px] text-ink"><input type="checkbox" className="size-4 accent-[var(--brand-primary)]" checked={noSelfie} onChange={(e) => setNoSelfie(e.target.checked)} />{t('at.noSelfie')}</label>
              </div>
              <Button size="lg" className="w-full" icon={<CalendarCheck className="size-5" />} loading={open.isPending} onClick={() => open.mutate(false)}>{t('at.start')}</Button>
              {clash && (
                <div role="alert" className="space-y-2 rounded-xl bg-[#FFF7E6] p-3 text-[14px] text-[#8A5A00]">
                  <p className="font-semibold">{t('at.alreadyOpen')}</p>
                  <div className="flex flex-wrap gap-2">
                    <Button size="sm" onClick={() => nav(`/teach/attendance/${clash}`)}>{t('at.useOpen')}</Button>
                    <Button size="sm" variant="secondary" loading={open.isPending} onClick={() => open.mutate(true)}>{t('at.replace')}</Button>
                  </div>
                </div>
              )}
            </Card>
          )}
          {d.cohorts.length > 0 && <Export cohorts={d.cohorts} />}
          <Patterns />
        </>
      )}
    </div>
  );
}

/** Download a class's registers over a period as CSV (for SETA claims and the provider's records). */
function Export({ cohorts }: { cohorts: { id: string; name: string }[] }) {
  const { t } = useI18n();
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const today = new Date().toLocaleDateString('en-CA');
  const [cohort, setCohort] = useState(cohorts[0]!.id);
  const [from, setFrom] = useState(`${today.slice(0, 8)}01`);
  const [to, setTo] = useState(today);
  return (
    <Card className="space-y-3 p-5">
      <h2 className="text-[16px] font-semibold text-ink">{t('at.export')}</h2>
      <div className="grid gap-3 sm:grid-cols-3">
        <label className="text-[13px] font-semibold text-ink">{t('at.class')}<select className={cx(inputClass, 'mt-1')} value={cohort} onChange={(e) => setCohort(e.target.value)}>{cohorts.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></label>
        <label className="text-[13px] font-semibold text-ink">{t('at.from')}<input type="date" className={cx(inputClass, 'mt-1')} value={from} max={to} onChange={(e) => setFrom(e.target.value)} /></label>
        <label className="text-[13px] font-semibold text-ink">{t('at.to')}<input type="date" className={cx(inputClass, 'mt-1')} value={to} min={from} onChange={(e) => setTo(e.target.value)} /></label>
      </div>
      {/* SEC-7: a download (not a link) so "Confirm it's you" can be asked first. */}
      <Button variant="secondary" icon={<FileDown className="size-4" />} loading={busy} onClick={() => { setBusy(true); void downloadFile(`/cohorts/${cohort}/attendance.csv?from=${from}&to=${to}`, `attendance-${from}-${to}.csv`).catch(() => toast(t('common.error'), 'error')).finally(() => setBusy(false)); }}>{t('at.csv')}</Button>
    </Card>
  );
}

/** The live register: a big rotating code with its QR code, and the class filling in as learners check in. */
function LiveRegister({ id }: { id: string }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['attendance', id], queryFn: () => api<{ data: AttendanceRegister }>(`/attendance-sessions/${id}`), refetchInterval: (r) => (r.state.data?.data.closed ? false : 4000), refetchIntervalInBackground: true });
  const r = q.data?.data;
  const [left, setLeft] = useState(30);
  const [now, setNow] = useState(() => Date.now());
  // Varad, 28 Dec 2026: never show a code that has already changed (a background tab or lost signal): "Updating…".
  const stale = !!r?.now && now > q.dataUpdatedAt + r.now.seconds_left * 1000 + 1500;
  const [big, setBig] = useState(false);
  const [editing, setEditing] = useState<AttendanceRow | null>(null);
  useEffect(() => {
    if (!r?.now) return;
    setLeft(r.now.seconds_left);
    const tick = window.setInterval(() => { setNow(Date.now()); setLeft((s) => {
      if (s <= 1) { void qc.invalidateQueries({ queryKey: ['attendance', id] }); return 30; }
      return s - 1;
    }); }, 1000);
    return () => window.clearInterval(tick);
  }, [r?.now?.code, r?.now, id, qc]);
  const close = useMutation({
    mutationFn: () => api(`/attendance-sessions/${id}/close`, { method: 'POST' }),
    onSuccess: () => { toast(t('at.closedMsg')); void qc.invalidateQueries({ queryKey: ['attendance', id] }); },
  });
  const ping = useMutation({ // 5c-4: ask every phone to tap "I'm still here"
    mutationFn: () => api(`/attendance-sessions/${id}/ping`, { method: 'POST' }),
    onSuccess: () => { toast(t('atp.pingSent')); void qc.invalidateQueries({ queryKey: ['attendance', id] }); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const me = useSession().data;
  const fallback = useMutation({ // PUSH-1: WhatsApp/SMS to learners who do not answer (academy admins; it costs)
    mutationFn: (on: boolean) => api('/attendance/still-here-fallback', { method: 'PUT', body: { on } }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['attendance', id] }),
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const [heads, setHeads] = useState('');
  const headcount = useMutation({
    mutationFn: () => api(`/attendance-sessions/${id}/headcount`, { method: 'POST', body: { count: Number(heads) } }),
    onSuccess: () => { setHeads(''); void qc.invalidateQueries({ queryKey: ['attendance', id] }); },
  });

  if (!r) return <Skeleton className="h-96 rounded-2xl" />;
  const attended = r.counts.present + r.counts.late;
  const code = stale ? '' : r.now?.code ?? '';
  return (
    <div className="sw-in space-y-4">
      <Link to="/teach/attendance" className="inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('at.title')}</Link>
      {!r.closed && <HelpBar session={r.id} learners={r.rows.map((x) => ({ key: x.enrolment_id, name: x.name, mark_id: x.mark_id, help: x.help }))} refresh={['attendance', r.id]} />}
      <div className="flex flex-wrap items-end gap-3">
        <div className="min-w-0 flex-1">
          <h1 className="text-[24px] font-bold tracking-tight text-ink">{r.cohort.name}{r.title ? ` · ${r.title}` : ''}</h1>
          <p className="text-[14px] text-muted">{`${time(r.starts_at)}–${time(r.ends_at)}`} · {t(r.place === 'online' ? 'at.placeOnline' : 'at.placeCentre')} · {t('at.grace', { n: r.grace_minutes })}</p>
        </div>
        <Link to={`/teach/attendance/${r.id}/practical`} className="inline-flex h-10 items-center gap-2 rounded-xl bg-brand px-4 text-[14px] font-semibold text-white hover:opacity-90"><Camera className="size-4" />{t('prc.open')}</Link>
        <a href={`${API_BASE}/attendance-sessions/${r.id}/register.pdf`} className="inline-flex h-10 items-center gap-2 rounded-xl border border-line bg-surface px-4 text-[14px] font-semibold text-ink hover:bg-surface-2"><FileDown className="size-4" />{t('at.pdf')}</a>
        {!r.closed && <Button variant="secondary" icon={<Lock className="size-4" />} loading={close.isPending} onClick={() => (window.confirm(t('at.closeConfirm', { n: r.counts.waiting })) ? close.mutate() : undefined)}>{t('at.close')}</Button>}
      </div>

      <div className="grid gap-4 lg:grid-cols-[minmax(0,360px)_1fr]">
        {r.now ? (
          <Card className={cx('flex flex-col items-center gap-3 p-5 text-center', big && 'fixed inset-0 z-50 justify-center rounded-none')}>
            <p className="text-[13px] font-semibold uppercase tracking-wide text-muted">{t('at.scanOrType')}</p>
            {code && <QrCode text={attendanceLink(window.location.origin, r.id, code)} label={t('at.qrLabel')} size={big ? 360 : 220} />}
            <p className={cx('font-mono font-bold tracking-[0.2em] text-ink tabular-nums', big ? 'text-[72px]' : 'text-[44px]')} aria-live="polite">{code ? `${code.slice(0, 3)} ${code.slice(3)}` : t('at.updating')}</p>
            <div className="h-1.5 w-full max-w-60 overflow-hidden rounded-full bg-surface-2" aria-hidden><div className="h-full rounded-full bg-brand transition-[width] duration-1000 ease-linear" style={{ width: `${(left / 30) * 100}%` }} /></div>
            <p className="text-[12px] text-muted">{t('at.changes', { n: left })}</p>
            <Button variant="ghost" size="sm" icon={<Maximize2 className="size-4" />} onClick={() => setBig(!big)}>{t(big ? 'at.smaller' : 'at.bigScreen')}</Button>
          </Card>
        ) : (
          <Card className="flex flex-col items-center justify-center gap-2 p-6 text-center"><Lock className="size-8 text-muted" /><p className="font-semibold text-ink">{t('at.closed')}</p>{r.auto_closed && r.closed_at && <p className="text-[13px] text-muted">{t('at.autoClosed', { t: time(r.closed_at) })}</p>}</Card>
        )}
        <div className="space-y-3">
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
            {([['at.present', attended, 'success'], ['at.late', r.counts.late, 'warning'], ['at.waiting', r.counts.waiting, 'neutral'], ['at.flagged', r.counts.flagged, 'warning']] as const).map(([k, v, tone]) => (
              <Card key={k} className={cx('p-3', tone === 'warning' && v > 0 && 'border-[#F5C26B] bg-[#FFF7E6]')}><p className="text-[12px] font-semibold text-muted">{t(k)}</p><p className="text-[22px] font-bold tabular-nums text-ink">{v}</p></Card>
            ))}
          </div>
          {r.over_headcount && <p role="alert" className="flex items-start gap-2 rounded-xl bg-[#FDECEC] px-3 py-2 text-[14px] text-[#B42328]"><TriangleAlert className="mt-0.5 size-4 shrink-0" />{t('atp.overHead', { n: attended, h: r.headcount ?? 0 })}</p>}
          {!r.closed && (
            <Card className="flex flex-wrap items-center gap-3 p-3">
              <form className="flex items-center gap-2" onSubmit={(e) => { e.preventDefault(); if (heads !== '') headcount.mutate(); }}>
                <Users className="size-4 text-muted" aria-hidden />
                <label className="text-[13px] font-semibold text-ink" htmlFor="heads">{t('atp.headcount')}</label>
                <input id="heads" inputMode="numeric" style={{ width: '5rem' }} className={cx(inputClass, 'h-9')} value={heads} placeholder={r.headcount != null ? String(r.headcount) : ''} onChange={(e) => setHeads(e.target.value.replace(/\D/g, '').slice(0, 4))} />
                <Button size="sm" variant="secondary" type="submit" className="whitespace-nowrap" disabled={heads === ''} loading={headcount.isPending}>{t('atp.headcountSave')}</Button>
              </form>
              <div className="ml-auto flex items-center gap-2">
                {r.ping ? <span className="text-[13px] font-semibold text-brand" role="status">{t('atp.pingOpen', { n: r.ping.answered, total: attended, time: time(r.ping.until) })}</span>
                  : <Button size="sm" variant="secondary" icon={<Hand className="size-4" />} loading={ping.isPending} disabled={attended === 0} onClick={() => ping.mutate()}>{t('atp.ping')}</Button>}
              </div>
              <p className="basis-full text-[12px] text-muted">
                {t('atp.phonesLine', { n: r.phones ?? 0, total: r.rows.length })}
                {r.place === 'centre' && ` · ${r.opener_located ? (r.opener_distance_m != null ? t('atp.openedAt', { m: r.opener_distance_m }) : t('atp.openedHere')) : t('atp.openedNoLoc')}`}
              </p>
              {r.notifications_ready && <p className="basis-full text-[12px] text-muted">{t('atp.pnLine', { n: r.rows.filter((x) => x.notifications).length, total: r.rows.length })}</p>}
              {me?.permissions.includes('academy.manage') && (
                <label className="flex basis-full items-center gap-2 text-[13px] text-ink">
                  <input type="checkbox" className="size-4 accent-[var(--brand)]" checked={!!r.still_here_fallback} disabled={fallback.isPending} onChange={(e) => fallback.mutate(e.target.checked)} />
                  {t('atp.pnFallback')}
                </label>
              )}
            </Card>
          )}
          <div className="h-2 overflow-hidden rounded-full bg-surface-2" role="progressbar" aria-valuemin={0} aria-valuemax={r.rows.length} aria-valuenow={attended} aria-label={t('at.present')}>
            <div className="h-full rounded-full bg-[#1F9D55] transition-[width] duration-500" style={{ width: `${r.rows.length ? (100 * attended) / r.rows.length : 0}%` }} />
          </div>
          <Card className="p-0">
            <ul className="divide-y divide-line">
              {r.rows.length === 0 && <li className="p-5 text-center text-[14px] text-muted">{t('at.noLearners')}</li>}
              {[...r.rows].sort((a, c) => Number(!!c.help) - Number(!!a.help)).map((row) => <Row key={row.enrolment_id} session={id} row={row} onEdit={() => setEditing(row)} />)}
            </ul>
          </Card>
        </div>
      </div>
      {editing && <MarkDialog id={id} row={editing} onDone={() => { setEditing(null); void qc.invalidateQueries({ queryKey: ['attendance', id] }); }} />}
    </div>
  );
}

function Row({ session, row, onEdit }: { session: string; row: AttendanceRow; onEdit: () => void }) {
  const { t } = useI18n();
  const tone = row.status === 'present' ? 'success' : row.status === 'late' ? 'warning' : row.status === 'absent' ? 'danger' : 'neutral';
  return (
    <li className="flex items-center gap-3 px-4 py-2.5">
      {row.selfie && row.mark_id ? <img src={`${API_BASE}/attendance-marks/${row.mark_id}/selfie`} alt="" loading="lazy" className="size-10 shrink-0 rounded-full object-cover" />
        : <span className="grid size-10 shrink-0 place-items-center rounded-full bg-surface-2 text-[14px] font-semibold text-muted">{row.name.slice(0, 1)}</span>}
      <div className="min-w-0 flex-1">
        <p className="truncate font-semibold text-ink">{row.name}</p>
        <p className="flex flex-wrap items-center gap-x-2 text-[12px] text-muted">
          {row.checked_in_at && <span className="inline-flex items-center gap-1"><Clock className="size-3" />{time(row.checked_in_at)}</span>}
          {row.flags.includes('outside') && <span className="inline-flex items-center gap-1 text-[#8A5A00]"><MapPin className="size-3" />{t('at.flagOutside', { m: row.distance_m ?? 0 })}</span>}
          {row.flags.includes('no_location') && <span className="inline-flex items-center gap-1 text-[#8A5A00]"><MapPinOff className="size-3" />{t('at.flagNoLocation')}</span>}
          {row.flags.includes('offline') && <span className="inline-flex items-center gap-1"><WifiOff className="size-3" />{t('at.flagOffline')}</span>}
          {row.method === 'phone' && <span className="inline-flex items-center gap-1 text-[#1F7A4D]"><Smartphone className="size-3" />{t('atp.byPhone')}</span>}
          {row.flags.includes('not_registered') && <span className="inline-flex items-center gap-1 text-[#8A5A00]"><Smartphone className="size-3" />{t('atp.flagNotRegistered')}</span>}
          {row.flags.includes('same_phone') && <span className="inline-flex items-center gap-1 text-[#B42328]"><TriangleAlert className="size-3" />{t('atp.flagSamePhone')}</span>}
          {row.flags.includes('missed_check') && <span className="inline-flex items-center gap-1 text-[#B42328]"><Hand className="size-3" />{t('atp.flagMissed', { n: row.missed ?? 1 })}</span>}
          {row.help && <HelpFlag session={session} mark={row.mark_id} help={row.help} refresh={['attendance', session]} />}
          {(row.reached ?? []).length > 0 && <span className="inline-flex items-center gap-1 text-brand"><Bell className="size-3" />{t('atp.pnReached', { how: (row.reached ?? []).map((h) => t(`atp.pnBy.${h}`)).join(' + ') })}</span>}
          {row.checked_out_at && <span className={cx('inline-flex items-center gap-1', row.flags.includes('left_early') && 'text-[#8A5A00]')}><LogOut className="size-3" />{t(row.flags.includes('left_early') ? 'atp.leftEarly' : 'atp.out', { time: time(row.checked_out_at) })}</span>}
          {row.source === 'manual' && row.reason && <span>{t('at.byHand', { reason: row.reason })}</span>}
        </p>
      </div>
      {row.phone_request && <PhoneDecision id={row.phone_request.id} name={row.name} replaces={row.phone_request.replaces} invalidate={['attendance']} />}
      <Badge tone={tone}>{row.status === 'present' ? <CircleCheck className="size-3" /> : row.status === 'absent' ? <UserX className="size-3" /> : row.status === 'waiting' ? <Camera className="size-3" /> : <Clock className="size-3" />}{t(`at.${row.status}`)}</Badge>
      <Button variant="ghost" size="sm" onClick={onEdit}>{t('at.change')}</Button>
    </li>
  );
}

function MarkDialog({ id, row, onDone }: { id: string; row: AttendanceRow; onDone: () => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const [status, setStatus] = useState<AttendanceStatus>(row.status === 'waiting' ? 'present' : row.status);
  const [reason, setReason] = useState('');
  const save = useMutation({
    mutationFn: () => api(`/attendance-sessions/${id}/marks`, { method: 'POST', body: { enrolment_id: row.enrolment_id, status, reason: reason.trim() } }),
    onSuccess: () => { toast(t('at.saved')); onDone(); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  return (
    <div role="dialog" aria-modal="true" aria-labelledby="mark-title" className="fixed inset-0 z-50 grid place-items-center bg-black/40 p-4" onClick={onDone}>
      <Card className="w-full max-w-sm space-y-4 p-5" onClick={(e) => e.stopPropagation()}>
        <h2 id="mark-title" className="text-[17px] font-semibold text-ink">{row.name}</h2>
        <fieldset className="flex gap-2">
          <legend className="sr-only">{t('at.change')}</legend>
          {(['present', 'late', 'absent'] as const).map((s) => (
            <label key={s} className={cx('flex h-11 flex-1 cursor-pointer items-center justify-center rounded-xl border-[1.5px] text-[14px] font-semibold', status === s ? 'border-brand bg-brand-soft text-brand' : 'border-line text-ink')}>
              <input type="radio" name="status" className="sr-only" checked={status === s} onChange={() => setStatus(s)} />{t(`at.${s}`)}
            </label>
          ))}
        </fieldset>
        <label className="block text-[13px] font-semibold text-ink">{t('at.reason')}<input autoFocus className={cx(inputClass, 'mt-1')} maxLength={200} value={reason} onChange={(e) => setReason(e.target.value)} placeholder={t('at.reasonHint')} /></label>
        <div className="flex gap-2"><Button variant="secondary" className="flex-1" onClick={onDone}>{t('common.cancel')}</Button><Button className="flex-1" disabled={reason.trim().length < 3} loading={save.isPending} onClick={() => save.mutate()}>{t('common.save')}</Button></div>
      </Card>
    </div>
  );
}

/** PE-1b: for whoever manages staff, flag counts per facilitator over 30 days, so misuse shows early. */
function Patterns() {
  const { t } = useI18n();
  const me = useSession().data;
  const can = me?.permissions.includes('staff.manage') ?? false;
  const q = useQuery({ queryKey: ['practical-patterns'], enabled: can, retry: false, queryFn: () => api<{ data: PracticalPatternsData }>('/practical/patterns') });
  const p = q.data?.data;
  if (!can || !p || p.staff.length === 0) return null;
  const flags = ['outside_centre', 'no_location', 'marked_by_hand', 'old_photo', 'photo_reused', 'not_right'] as const;
  return (
    <Card className="space-y-3 p-5">
      <div><h2 className="text-[16px] font-semibold text-ink">{t('prs.patterns', { n: p.days })}</h2><p className="text-[13px] text-muted">{t('prs.patternsLead')}</p></div>
      <div className="overflow-x-auto">
        <table className="w-full text-left text-[13px]">
          <thead className="text-muted"><tr><th className="py-1 pr-3 font-semibold">{t('prs.who')}</th><th className="py-1 pr-3 font-semibold">{t('prs.records')}</th><th className="py-1 pr-3 font-semibold">{t('prs.flagged')}</th>{flags.map((f) => <th key={f} className="py-1 pr-3 font-semibold">{t(`prv.f.${f}`)}</th>)}</tr></thead>
          <tbody className="divide-y divide-line">
            {p.staff.map((r) => (
              <tr key={r.name}>
                <td className="py-1.5 pr-3 font-semibold text-ink">{r.name}</td><td className="py-1.5 pr-3 tabular-nums">{r.records}</td>
                <td className={cx('py-1.5 pr-3 tabular-nums', r.records > 0 && r.flagged / r.records >= 0.25 && 'font-bold text-[#8A5A00]')}>{`${r.flagged} (${r.records ? Math.round((100 * r.flagged) / r.records) : 0}%)`}</td>
                {flags.map((f) => <td key={f} className="py-1.5 pr-3 tabular-nums">{r.flags[f] ?? 0}</td>)}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </Card>
  );
}

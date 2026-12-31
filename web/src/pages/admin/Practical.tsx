import { useEffect, useRef, useState } from 'react';
import { Link, useParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Camera, CircleCheck, ClipboardCheck, Lock, MapPin, MapPinOff, Undo2, WifiOff, X } from 'lucide-react';
import type { PracticalBoard, PracticalRecordRow, PracticalStatus } from '@simuwork/core';
import { Badge, Button, Card, cx, inputClass, Skeleton, useToast } from '../../components/ui';
import { API_BASE, api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { blobToDataUrl, compressPhoto } from '../../lib/photo';
import { signingLocation, type SigningLocation } from '../../lib/signingLocation';
import { flushPractical, noSignal, queue, waitingCount } from '../../lib/practicalOutbox';
import { HelpFlag } from '../../components/attendance/HelpFlag';
import { HelpBar } from '../../components/attendance/HelpBar';

const time = (iso: string) => new Date(iso).toLocaleTimeString('en-ZA', { hour: '2-digit', minute: '2-digit' });
const STATUSES: PracticalStatus[] = ['done', 'done_with_help', 'not_yet', 'not_today', 'note'];
type Noted = 'done_with_help' | 'not_yet' | 'not_today' | 'note';
const NEEDS_NOTE: PracticalStatus[] = ['done_with_help', 'not_yet', 'not_today', 'note'];
const FLAGS = ['outside_centre', 'no_location', 'marked_by_hand', 'old_photo', 'photo_reused'] as const;
const isFlag = (f: string): f is (typeof FLAGS)[number] => (FLAGS as readonly string[]).includes(f);
const NEEDS_PHOTO: PracticalStatus[] = ['done', 'done_with_help'];
const tone = (s: PracticalRecordRow['status']) => (s === 'done' ? 'success' : s === 'done_with_help' || s === 'not_yet' ? 'warning' : s === 'withdrawn' ? 'danger' : 'neutral');

/** A photo taken in this class: sent (id) or still on this phone with no signal (client id + preview). */
interface Shot { id?: string; client_id: string; preview: string; flags: string[] }

/**
 * PE-1a: the facilitator records each present learner's real work in the live class: status, note, checklist and
 * photos, stamped with where and when. One photo can be tagged to a group. Works with no signal (queued).
 */
export default function Practical() {
  const { id = '' } = useParams();
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const key = ['practical', id];
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: PracticalBoard }>(`/attendance-sessions/${id}/practical`), refetchInterval: 10_000 }); // HELP-1: help requests show by themselves
  const b = q.data?.data;
  const [picked, setPicked] = useState<string[]>([]);
  const [status, setStatus] = useState<PracticalStatus>('done');
  const [note, setNote] = useState('');
  const [ticks, setTicks] = useState<boolean[]>([]);
  const [shots, setShots] = useState<Shot[]>([]);
  const [place, setPlace] = useState<SigningLocation | null>(null);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [uploading, setUploading] = useState(false); // a photo on its way: Save waits for it (story run, 29 Dec 2026)
  const [left, setLeft] = useState(() => waitingCount(id));
  const camera = useRef<HTMLInputElement>(null);
  const task = b?.tasks.find((x) => x.id === b.task_id) ?? null;
  const academy = task?.academy ?? [];
  const items = [...(task?.items ?? []), ...academy.map((a) => a.item)]; // curriculum, then the academy's own
  const checks = ticks.length === items.length ? ticks : items.map(() => false); // a new task starts unticked

  useEffect(() => { void signingLocation(6000).then(setPlace); }, []);
  const refresh = () => { setLeft(waitingCount(id)); void qc.invalidateQueries({ queryKey: key }); };
  useEffect(() => {
    const on = () => void flushPractical().then(() => { setLeft(waitingCount(id)); void qc.invalidateQueries({ queryKey: ['practical', id] }); });
    window.addEventListener('online', on);
    // Varad, 28 Dec 2026: the "online" event can come before the network works, so also try every 10 seconds while
    // something waits, and when the page opens or comes back to the front.
    const timer = window.setInterval(() => { if (waitingCount(id) > 0) on(); }, 10_000);
    const front = () => { if (document.visibilityState === 'visible' && waitingCount(id) > 0) on(); };
    document.addEventListener('visibilitychange', front);
    if (waitingCount(id) > 0) on();
    return () => { window.removeEventListener('online', on); window.clearInterval(timer); document.removeEventListener('visibilitychange', front); };
  }, [id, qc]);

  const setTask = useMutation({
    mutationFn: (task_id: string) => api<{ data: PracticalBoard }>(`/attendance-sessions/${id}/practical/task`, { method: 'PUT', body: { task_id: task_id || null } }),
    onSuccess: (r) => qc.setQueryData(key, r),
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });

  const where = (p: SigningLocation | null) => (p ? { latitude: p.latitude, longitude: p.longitude, accuracy: p.accuracy, location: p.location } : { location: 'unavailable' });

  async function takePhoto(file: File) {
    setError('');
    if (shots.length >= 3) { setError(t('prc.max3')); return; }
    setUploading(true);
    try {
      const small = await compressPhoto(file, 300 * 1024, 1280);
      const preview = await blobToDataUrl(small);
      const client_id = crypto.randomUUID();
      const taken = new Date(file.lastModified || Date.now()).toISOString();
      const p = await signingLocation(6000);
      setPlace(p);
      const form = new FormData();
      form.append('photo', small, 'work.jpg');
      form.append('taken_at', taken);
      form.append('client_id', client_id);
      for (const [k, v] of Object.entries(where(p))) if (v !== undefined) form.append(k, String(v));
      try {
        const r = await api<{ data: { id: string; flags: string[] } }>(`/attendance-sessions/${id}/practical/photos`, { method: 'POST', body: form });
        setShots((s) => [...s, { id: r.data.id, client_id, preview, flags: r.data.flags }]);
      } catch (e) {
        if (!noSignal(e)) throw e;
        queue({ kind: 'photo', session: id, client_id, image: preview, taken_at: taken, place: where(p) });
        setShots((s) => [...s, { client_id, preview, flags: [] }]);
        setLeft(waitingCount(id));
      }
    } catch (e) {
      setError(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('prc.photoFail'));
    } finally {
      setUploading(false);
    }
  }

  async function save(ids: string[], s: PracticalStatus = status) {
    setError('');
    if (NEEDS_NOTE.includes(s) && note.trim().length < 3) { setError(t(`prc.need.${s as Noted}`)); return; }
    if (NEEDS_PHOTO.includes(s) && shots.length === 0) { setError(t('prc.needPhoto')); return; }
    setBusy(true);
    const p = await signingLocation(6000);
    setPlace(p);
    const body = {
      enrolment_ids: ids, status: s, note: note.trim() || undefined, checklist: items.length ? checks : undefined, client_id: crypto.randomUUID(),
      photo_ids: shots.filter((x) => x.id).map((x) => x.id), photo_client_ids: shots.filter((x) => !x.id).map((x) => x.client_id), ...where(p),
    };
    try {
      const r = await api<{ data: PracticalBoard }>(`/attendance-sessions/${id}/practical/records`, { method: 'POST', body });
      qc.setQueryData(key, r);
      toast(t('prc.saved', { n: ids.length }));
      setPicked([]); setNote(''); setShots([]); setStatus('done'); setTicks([]);
    } catch (e) {
      if (noSignal(e)) {
        queue({ kind: 'record', session: id, client_id: body.client_id, body });
        setLeft(waitingCount(id));
        toast(t('prc.queued'));
        setPicked([]); setNote(''); setShots([]);
      } else setError(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'));
    } finally { setBusy(false); }
  }

  const withdraw = useMutation({
    mutationFn: ({ rid, reason }: { rid: string; reason: string }) => api<{ data: PracticalBoard }>(`/practical-records/${rid}/withdraw`, { method: 'POST', body: { reason, ...where(place) } }),
    onSuccess: (r) => { qc.setQueryData(key, r); toast(t('prc.withdrawn')); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });

  if (!b) return <Skeleton className="h-96 rounded-2xl" />;
  const here = b.learners.filter((l) => l.present).sort((a, c) => Number(!!c.help) - Number(!!a.help)); // HELP-1: who needs help first
  const notHere = b.learners.filter((l) => !l.present);
  const toggle = (e: string) => setPicked((p) => (p.includes(e) ? p.filter((x) => x !== e) : [...p, e]));
  const latest = (r: PracticalRecordRow[]) => [...r].reverse().find((x) => x.status !== 'withdrawn' && x.status !== 'note');
  const allDone = here.filter((l) => latest(l.records)?.status !== 'done').map((l) => l.enrolment_id);

  return (
    <div className="sw-in space-y-4 pb-40">
      <Link to={`/teach/attendance/${id}`} className="inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('prc.back')}</Link>
      <div>
        <h1 className="text-[24px] font-bold tracking-tight text-ink">{t('prc.title')}</h1>
        <p className="text-[14px] text-muted">{b.session.class}{b.session.title ? ` · ${b.session.title}` : ''} · {`${time(b.session.starts_at)}–${time(b.session.ends_at)}`}</p>
      </div>

      <HelpBar session={id} learners={here.map((l) => ({ key: l.enrolment_id, name: l.name, mark_id: l.mark_id, help: l.help }))} refresh={key} />
      {!b.session.open && <p role="status" className="flex items-center gap-2 rounded-xl bg-surface-2 px-3 py-2 text-[14px] text-muted"><Lock className="size-4" />{t('prc.closed')}</p>}
      {left > 0 && (
        <p role="status" className="flex flex-wrap items-center gap-2 rounded-xl bg-[#FFF7E6] px-3 py-2 text-[14px] text-[#8A5A00]">
          <WifiOff className="size-4" />{t('prc.waiting', { n: left })}
          <Button size="sm" variant="secondary" className="ml-auto" onClick={() => void flushPractical().then(refresh)}>{t('prc.sendNow')}</Button>
        </p>
      )}

      <Card className="space-y-2 p-4">
        <label htmlFor="prc-task" className="text-[13px] font-semibold text-ink">{t('prc.task')}</label>
        {b.tasks.length === 0 ? <p className="text-[14px] text-muted">{t('prc.noTasks')}</p> : (
          <select id="prc-task" className={inputClass} value={b.task_id ?? ''} disabled={!b.session.open || setTask.isPending} onChange={(e) => setTask.mutate(e.target.value)}>
            <option value="">{t('prc.chooseTask')}</option>
            {b.tasks.map((x) => <option key={x.id} value={x.id}>{`${x.code} · ${x.title}${x.own ? ` (${t('prt.own')})` : ''}`}</option>)}
          </select>
        )}
        {task?.own && <p className="text-[12px] text-muted">{t('prt.ownLine', { module: task.module ?? '', centre: task.centre ?? '' })}</p>}
        {task && !task.own && <Checklist session={id} task={task} open={b.session.open} onDone={(next) => qc.setQueryData(key, next)} />}
        {task?.own && <ul className="list-disc space-y-0.5 pl-5 text-[13px] text-ink">{task.items.map((i) => <li key={i}>{i}</li>)}</ul>}
        {b.session.open && <OwnTask session={id} modules={b.modules ?? []} task={task?.own && task.editable ? task : null} onDone={(next) => qc.setQueryData(key, next)} />}
        <p className="flex items-center gap-1.5 text-[12px] text-muted">
          {place?.location === 'shared' ? <><MapPin className="size-3.5" />{t('prc.locOn', { m: place.accuracy ?? 0 })}</> : <><MapPinOff className="size-3.5" />{t('prc.locOff')}</>}
        </p>
      </Card>

      {b.session.open && b.task_id && here.length > 0 && (
        <div className="flex flex-wrap gap-2">
          <Button size="sm" variant="secondary" onClick={() => setPicked(picked.length === here.length ? [] : here.map((l) => l.enrolment_id))}>{t(picked.length === here.length ? 'prc.clear' : 'prc.pickAll')}</Button>
          {allDone.length > 0 && <Button size="sm" variant="secondary" icon={<CircleCheck className="size-4" />} onClick={() => { setPicked(allDone); setStatus('done'); }}>{t('prc.allDone', { n: allDone.length })}</Button>}
        </div>
      )}

      <Card className="divide-y divide-line p-0">
        {here.length === 0 && <p className="p-4 text-[14px] text-muted">{t('prc.nobody')}</p>}
        {here.map((l) => {
          const last = latest(l.records);
          return (
            <div key={l.enrolment_id} className="p-3">
              <label className="flex items-center gap-3">
                <input type="checkbox" className="size-5 accent-[var(--color-brand)]" checked={picked.includes(l.enrolment_id)} disabled={!b.session.open} onChange={() => toggle(l.enrolment_id)} aria-label={l.name} />
                <span className="min-w-0 flex-1">
                  <span className="block font-semibold text-ink">{l.name}</span>
                  <span className="text-[12px] text-muted">{t(l.present === 'checked_in' ? 'prc.checkedIn' : 'prc.byHand')}</span>
                  {l.help && <span className="mt-1 block"><HelpFlag session={id} mark={l.mark_id} help={l.help} refresh={key} /></span>}
                </span>
                {last && <Badge tone={tone(last.status)}>{t(`prc.s.${last.status}`)}{last.try > 1 ? ` · ${t('prc.try', { n: last.try })}` : ''}</Badge>}
              </label>
              {l.records.length > 0 && (
                <details className="mt-2 pl-8">
                  <summary className="cursor-pointer text-[12px] font-semibold text-brand">{t('prc.history', { n: l.records.length })}</summary>
                  <ul className="mt-2 space-y-2">
                    {l.records.map((r) => (
                      <li key={r.id} className={cx('rounded-xl bg-surface-2 p-2 text-[13px]', r.status === 'withdrawn' && 'opacity-70')}>
                        <div className="flex flex-wrap items-center gap-1.5">
                          <Badge tone={tone(r.status)}>{t(`prc.s.${r.status}`)}</Badge>
                          {r.flags.filter(isFlag).map((f) => <Badge key={f} tone="warning">{t(`prc.f.${f}`)}</Badge>)}
                          <span className="text-muted">{`${time(r.at)} · ${r.by ?? ''}`}</span>
                          {r.status !== 'withdrawn' && b.session.open && (
                            <button type="button" className="ml-auto inline-flex items-center gap-1 text-[12px] font-semibold text-muted hover:text-ink" onClick={() => { const reason = window.prompt(t('prc.whyWithdraw')); if (reason && reason.trim().length >= 3) withdraw.mutate({ rid: r.id, reason: reason.trim() }); }}>
                              <Undo2 className="size-3.5" />{t('prc.withdraw')}
                            </button>
                          )}
                        </div>
                        {r.note && <p className="mt-1 text-ink">{r.note}</p>}
                        {r.withdrawn_reason && <p className="mt-1 text-muted">{t('prc.withdrawnWhy', { reason: r.withdrawn_reason })}</p>}
                        {r.photo_ids.length > 0 && <div className="mt-1 flex gap-1.5">{r.photo_ids.map((p) => <img key={p} src={`${API_BASE}/practical-photos/${p}`} alt={t('prc.photoOf', { name: l.name })} className="h-12 w-16 rounded-md object-cover" loading="lazy" />)}</div>}
                        <p className="mt-1 text-[11px] text-muted">{r.where}</p>
                        {(r.replies ?? []).length > 0 && (
                          <ul className="mt-2 space-y-1.5 border-l-2 border-line pl-2">
                            {(r.replies ?? []).map((x) => (
                              <li key={x.id}>
                                <p className="text-[11px] font-semibold text-muted">{x.author === 'learner' ? l.name : x.name}{x.not_right ? ` · ${t('prc.notRight')}` : ''}</p>
                                <p className="text-ink">{x.body}</p>
                                {x.photo && <img src={`${API_BASE}/practical-replies/${x.id}/photo`} alt={t('prc.photo')} className="mt-1 h-12 w-16 rounded-md object-cover" loading="lazy" />}
                              </li>
                            ))}
                          </ul>
                        )}
                        {r.status !== 'withdrawn' && <Answer record={r.id} onDone={(next) => qc.setQueryData(key, next)} />}
                      </li>
                    ))}
                  </ul>
                </details>
              )}
            </div>
          );
        })}
      </Card>
      {notHere.length > 0 && <p className="text-[13px] text-muted">{t('prc.notHere', { names: notHere.map((l) => l.name).join(', ') })}</p>}
      {(b.practice ?? []).length > 0 && <SendPractice session={id} board={b} onDone={(next) => qc.setQueryData(key, next)} />}

      {picked.length > 0 && b.session.open && (
        <Card role="dialog" aria-label={t('prc.recordFor', { n: picked.length })} className="fixed inset-x-0 bottom-0 z-40 mx-auto max-h-[80vh] max-w-2xl space-y-3 overflow-y-auto rounded-b-none p-4 shadow-xl">
          <div className="flex items-center gap-2">
            <ClipboardCheck className="size-5 text-brand" />
            <h2 className="flex-1 font-bold text-ink">{t('prc.recordFor', { n: picked.length })}</h2>
            <button type="button" aria-label={t('common.close')} className="rounded-lg p-1 text-muted hover:bg-surface-2" onClick={() => setPicked([])}><X className="size-5" /></button>
          </div>
          <div className="flex flex-wrap gap-2" role="radiogroup" aria-label={t('prc.status')}>
            {STATUSES.map((s) => (
              <button key={s} type="button" role="radio" aria-checked={status === s} onClick={() => setStatus(s)}
                className={cx('rounded-full border px-3 py-1.5 text-[13px] font-semibold', status === s ? 'border-brand bg-brand text-white' : 'border-line bg-surface text-ink hover:bg-surface-2')}>{t(`prc.s.${s}`)}</button>
            ))}
          </div>
          {items.length > 0 && status !== 'note' && (
            <fieldset className="space-y-1.5">
              <legend className="text-[13px] font-semibold text-ink">{t('prc.checklist')}</legend>
              {items.map((item, i) => (
                <label key={`${i}-${item}`} className="flex items-center gap-2 text-[14px] text-ink">
                  <input type="checkbox" className="size-4" checked={checks[i] ?? false} onChange={() => setTicks(checks.map((v, j) => (j === i ? !v : v)))} />
                  <span>{item}{i >= (task?.items.length ?? 0) && <span className="ml-1.5 rounded-full bg-brand-soft px-1.5 py-0.5 text-[11px] font-semibold text-brand">{t('prs.academy')}</span>}</span>
                </label>
              ))}
            </fieldset>
          )}
          <div>
            <label htmlFor="prc-note" className="text-[13px] font-semibold text-ink">{(NEEDS_NOTE.includes(status) ? t(`prc.noteLabel.${status as Noted}`) : t('prc.noteOptional'))}</label>
            <textarea id="prc-note" rows={2} maxLength={500} className={cx(inputClass, 'mt-1 h-auto py-2')} value={note} onChange={(e) => setNote(e.target.value)} />
          </div>
          {status !== 'note' && (
            <div className="space-y-2">
              <div className="flex flex-wrap items-center gap-2">
                {shots.map((s) => (
                  <span key={s.client_id} className="relative">
                    <img src={s.preview} alt={t('prc.photo')} className="h-16 w-20 rounded-lg object-cover" />
                    {!s.id && <WifiOff className="absolute left-1 top-1 size-4 rounded bg-white/80 p-0.5 text-[#8A5A00]" aria-label={t('prc.onPhone')} />}
                    <button type="button" aria-label={t('prc.removePhoto')} className="absolute -right-1.5 -top-1.5 rounded-full bg-ink p-0.5 text-white" onClick={() => setShots((x) => x.filter((y) => y.client_id !== s.client_id))}><X className="size-3" /></button>
                  </span>
                ))}
                {shots.length < 3 && <Button size="sm" variant="secondary" icon={<Camera className="size-4" />} onClick={() => camera.current?.click()}>{t('prc.takePhoto')}</Button>}
                <input ref={camera} type="file" accept="image/*" capture="environment" className="hidden" data-testid="prc-camera" onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) void takePhoto(f); }} />
              </div>
              {shots.some((s) => s.flags.length > 0) && <p className="text-[12px] text-[#8A5A00]">{t('prc.photoFlagged')}</p>}
              {picked.length > 1 && <p className="text-[12px] text-muted">{t('prc.groupPhoto', { n: picked.length })}</p>}
            </div>
          )}
          {error && <p role="alert" className="text-[14px] font-semibold text-[#B42328]">{error}</p>}
          <Button className="w-full" loading={busy || uploading} onClick={() => void save(picked)}>{t('prc.save', { n: picked.length })}</Button>
          <p className="text-[11px] text-muted">{t('prc.stamp')}</p>
        </Card>
      )}
    </div>
  );
}

/** PE-1b: staff answer the learner on a record (the learner gets a bell message). */
function Answer({ record, onDone }: { record: string; onDone: (b: { data: PracticalBoard }) => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const [text, setText] = useState('');
  const send = useMutation({
    mutationFn: async () => {
      const p = await signingLocation(6000);
      return api<{ data: PracticalBoard }>(`/practical-records/${record}/replies`, { method: 'POST', body: { body: text.trim(), client_id: crypto.randomUUID(), latitude: p.latitude, longitude: p.longitude, accuracy: p.accuracy, location: p.location } });
    },
    onSuccess: (r) => { setText(''); onDone(r); toast(t('prc.answered')); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  return (
    <form className="mt-2 flex gap-2" onSubmit={(e) => { e.preventDefault(); if (text.trim()) send.mutate(); }}>
      <input aria-label={t('prc.answer')} placeholder={t('prc.answer')} maxLength={1000} className={cx(inputClass, 'h-9 flex-1')} value={text} onChange={(e) => setText(e.target.value)} />
      <Button size="sm" variant="secondary" type="submit" disabled={!text.trim()} loading={send.isPending}>{t('prc.send')}</Button>
    </form>
  );
}

/** PE-1b (decision 2): simulators stay a value add. After class, send the one that matches today's task. */
function SendPractice({ session, board, onDone }: { session: string; board: PracticalBoard; onDone: (b: { data: PracticalBoard }) => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const sims = board.practice ?? [];
  const [sim, setSim] = useState(sims[0]?.id ?? '');
  const send = useMutation({
    mutationFn: (to: 'class' | 'not_yet' | 'absent') => api<{ data: PracticalBoard; sent: number }>(`/attendance-sessions/${session}/practical/practice`, { method: 'POST', body: { activity_id: sim, to } }),
    onSuccess: (r) => { onDone(r); toast(t('prs.sent', { n: r.sent })); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const chosen = sims.find((x) => x.id === sim);
  return (
    <Card className="space-y-3 p-4">
      <div><h2 className="font-bold text-ink">{t('prs.title')}</h2><p className="text-[13px] text-muted">{t('prs.lead')}</p></div>
      <select aria-label={t('prs.sim')} className={inputClass} value={sim} onChange={(e) => setSim(e.target.value)}>
        {sims.map((x) => <option key={x.id} value={x.id}>{x.title}</option>)}
      </select>
      {chosen && chosen.sent > 0 && <p className="text-[12px] text-muted">{t('prs.already', { n: chosen.sent })}</p>}
      <div className="flex flex-wrap gap-2">
        <Button size="sm" variant="secondary" loading={send.isPending && send.variables === 'not_yet'} disabled={!board.not_there_yet} onClick={() => send.mutate('not_yet')}>{t('prs.toNotYet', { n: board.not_there_yet ?? 0 })}</Button>
        <Button size="sm" variant="secondary" loading={send.isPending && send.variables === 'absent'} disabled={!board.absent} onClick={() => send.mutate('absent')}>{t('prs.toAbsent', { n: board.absent ?? 0 })}</Button>
        <Button size="sm" variant="secondary" loading={send.isPending && send.variables === 'class'} onClick={() => send.mutate('class')}>{t('prs.toClass')}</Button>
      </div>
      <p className="text-[12px] text-muted">{t('prs.toNotYetHint')}</p>
    </Card>
  );
}

/**
 * PE-2b: today's checklist (copied from the curriculum) and the academy's own items on top. The facilitator of the
 * class or an academy manager adds an item; it belongs to this academy only and is ticked after the curriculum's.
 */
function Checklist({ session, task, open, onDone }: { session: string; task: PracticalBoard['tasks'][number]; open: boolean; onDone: (b: { data: PracticalBoard }) => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const [text, setText] = useState('');
  const fail = (e: unknown) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error');
  // 31 Dec 2026 (live story run): a refused item says why under the field, not only in a passing toast.
  const [why, setWhy] = useState<string | null>(null);
  const add = useMutation({
    mutationFn: () => { setWhy(null); return api<{ data: PracticalBoard }>(`/attendance-sessions/${session}/practical/items`, { method: 'POST', body: { item: text.trim() } }); },
    onSuccess: (r) => { setText(''); onDone(r); toast(t('prs.added')); },
    onError: (e) => { setWhy(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error')); fail(e); },
  });
  const remove = useMutation({
    mutationFn: (itemId: string) => api<{ data: PracticalBoard }>(`/attendance-sessions/${session}/practical/items/${itemId}`, { method: 'DELETE' }),
    onSuccess: (r) => { onDone(r); toast(t('prs.removed')); },
    onError: fail,
  });
  return (
    <details className="rounded-xl border border-line p-3" open={(task.academy ?? []).length > 0}>
      <summary className="cursor-pointer text-[13px] font-semibold text-ink">{t('prs.checklistOf', { n: task.items.length + (task.academy ?? []).length })}</summary>
      <ul className="mt-2 space-y-1 text-[13px] text-ink">
        {task.items.map((x, i) => <li key={`c${i}`} className="flex gap-2"><span className="text-muted">•</span>{x}</li>)}
        {(task.academy ?? []).map((a) => (
          <li key={a.id} className="flex items-center gap-2">
            <span className="text-muted">•</span><span className="flex-1">{a.item} <span className="text-[11px] text-muted">{t('prs.addedBy', { name: a.by ?? '' })}</span></span>
            {a.mine && open && <button type="button" aria-label={t('prs.remove', { item: a.item })} className="text-muted hover:text-ink" onClick={() => remove.mutate(a.id)}><X className="size-4" /></button>}
          </li>
        ))}
      </ul>
      <p className="mt-1 text-[11px] text-muted">{t('prs.fromCurriculum')}</p>
      {open && (
        <form className="mt-2 flex gap-2" onSubmit={(e) => { e.preventDefault(); if (text.trim().length >= 3) add.mutate(); }}>
          <input aria-label={t('prs.addItem')} placeholder={t('prs.addItemHint')} maxLength={200} className={cx(inputClass, 'h-9 flex-1')} value={text} onChange={(e) => setText(e.target.value)} />
          <Button size="sm" variant="secondary" type="submit" disabled={text.trim().length < 3} loading={add.isPending}>{t('prs.addItem')}</Button>
        </form>
      )}
      {open && why && <p role="alert" className="mt-1 text-[13px] text-[#C92A2F]">{why}</p>}
    </details>
  );
}

/**
 * PE-2c (Srini, 28 Dec 2026): a practical task of the academy's own, for work that is in no checklist. Filed under a
 * module of the programme; the whole academy sees it; never counts for QCTO readiness. Its maker (or a manager) can
 * change it: once work is recorded, items can only be added at the end.
 */
function OwnTask({ session, modules, task, onDone }: { session: string; modules: string[]; task: PracticalBoard['tasks'][number] | null; onDone: (b: { data: PracticalBoard }) => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const [mode, setMode] = useState<'closed' | 'new' | 'edit'>('closed');
  const [title, setTitle] = useState('');
  const [module, setModule] = useState('');
  const [items, setItems] = useState('');
  // 30 Dec 2026 (live story run): the reason a task cannot be added stays on screen, not only in a passing toast.
  const [err, setErr] = useState<string | null>(null);
  const fail = (e: unknown) => { const m = e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'); setErr(m); toast(m, 'error'); };
  const list = () => items.split('\n').map((x) => x.trim()).filter(Boolean);
  const save = useMutation({
    mutationFn: () => mode === 'edit' && task
      ? api<{ data: PracticalBoard }>(`/attendance-sessions/${session}/practical/tasks/${task.id}`, { method: 'PATCH', body: { title: title.trim(), items: list() } })
      : api<{ data: PracticalBoard }>(`/attendance-sessions/${session}/practical/tasks`, { method: 'POST', body: { title: title.trim(), module, items: list() } }),
    onMutate: () => setErr(null),
    onSuccess: (r) => { onDone(r); setMode('closed'); toast(t(mode === 'edit' ? 'prt.saved' : 'prt.added')); },
    onError: fail,
  });
  const retire = useMutation({
    mutationFn: () => api<{ data: PracticalBoard }>(`/attendance-sessions/${session}/practical/tasks/${task?.id ?? ''}`, { method: 'PATCH', body: { retire: true } }),
    onSuccess: (r) => { onDone(r); setMode('closed'); toast(t('prt.retired')); },
    onError: fail,
  });
  const open = (m: 'new' | 'edit') => {
    setMode(m);
    setTitle(m === 'edit' && task ? task.title : '');
    setModule(m === 'edit' && task ? task.module ?? '' : modules[0] ?? '');
    setItems(m === 'edit' && task ? task.items.join('\n') : '');
  };
  if (mode === 'closed') {
    return (
      <div className="flex flex-wrap gap-3 text-[13px] font-semibold">
        {modules.length > 0 && <button type="button" className="text-brand hover:underline" onClick={() => open('new')}>{t('prt.add')}</button>}
        {task && <button type="button" className="text-brand hover:underline" onClick={() => open('edit')}>{t('prt.edit')}</button>}
        {task && <button type="button" className="text-muted hover:text-ink" disabled={retire.isPending} onClick={() => window.confirm(t('prt.retireAsk')) && retire.mutate()}>{t('prt.retire')}</button>}
      </div>
    );
  }
  const n = list().length;
  return (
    <form className="space-y-2 rounded-xl bg-surface-2 p-3" onSubmit={(e) => { e.preventDefault(); save.mutate(); }}>
      <p className="text-[13px] text-muted">{t('prt.lead')}</p>
      <label className="block text-[13px] font-semibold text-ink" htmlFor="prt-title">{t('prt.title')}</label>
      <input id="prt-title" className={inputClass} value={title} maxLength={190} onChange={(e) => setTitle(e.target.value)} required minLength={3} />
      {mode === 'new' && (
        <>
          <label className="block text-[13px] font-semibold text-ink" htmlFor="prt-module">{t('prt.module')}</label>
          <select id="prt-module" className={inputClass} value={module} onChange={(e) => setModule(e.target.value)}>{modules.map((m) => <option key={m} value={m}>{m}</option>)}</select>
        </>
      )}
      <label className="block text-[13px] font-semibold text-ink" htmlFor="prt-items">{t('prt.items')}</label>
      <textarea id="prt-items" className={cx(inputClass, 'min-h-28')} value={items} onChange={(e) => setItems(e.target.value)} />
      <p className="text-[12px] text-muted">{t(task?.used && mode === 'edit' ? 'prt.usedHint' : 'prt.itemsHint', { n })}</p>
      <div className="flex gap-2">
        {err && <p role="alert" className="basis-full text-[13px] text-[#C92A2F]">{err}</p>}
        <Button type="submit" size="sm" loading={save.isPending} disabled={title.trim().length < 3 || n < 2 || n > 15}>{t(mode === 'edit' ? 'prt.save' : 'prt.create')}</Button>
        <Button type="button" size="sm" variant="ghost" onClick={() => setMode('closed')}>{t('common.cancel')}</Button>
      </div>
    </form>
  );
}

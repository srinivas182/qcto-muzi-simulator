import { useEffect, useRef, useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { FileUser, MapPin, Trash2, Video } from 'lucide-react';
import { Badge, Button, Card, cx, DateTimeFields, Field, useToast } from '../../components/ui';
import { api, ApiError, apiBlobGet } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { todayLocal } from '../../lib/time';
import { intlLocale } from '@simuwork/core';
import { InterviewNotes, type InterviewNote } from '../../components/interviews/InterviewNotes';

type Slot = { id: string; starts_at: string; minutes: number; place: string; online: boolean; capacity: number; booked: number; company_id: string | null };
type Row = { id: string; name: string; status: 'invited' | 'booked' | 'done'; outcome: string | null; company: string | null; slot: { starts_at: string; place: string } | null; screening: { score: number; of: number } | null; opened: boolean; notes: InterviewNote[]; average: number | null; cv?: boolean; opening?: string | null };
type Board = { free: number; interviews: Row[]; slots: Slot[] };
const OUTCOMES = ['appointed', 'reserve', 'declined', 'no_show'] as const;

/**
 * U7-3b: interview times and interviews, for the provider (base `/projects/{id}`) or a company contact
 * (base `/company/projects/{id}`). Outcomes in one tap. OB-5 (20 Dec 2026): with no project it is the academy's own
 * admission interviews (`/interviews`), and each time is in person (an address) or online (a meeting link).
 */
export default function InterviewBoard({ projectId, company, bare = false, addFirst = false }: { projectId?: string; company: boolean; bare?: boolean; addFirst?: boolean }) {
  const { t, locale } = useI18n();
  // OB-11 (Varad #8): opened from "Add time", the form for a new time comes first, in view, with the date ready to pick.
  const addRef = useRef<HTMLFormElement>(null);
  useEffect(() => {
    if (!addFirst || !addRef.current) return;
    addRef.current.scrollIntoView?.({ block: 'nearest', behavior: 'smooth' });
    addRef.current.querySelector<HTMLInputElement>('input[type="date"]')?.focus({ preventScroll: true });
  }, [addFirst]);
  const toast = useToast();
  const qc = useQueryClient();
  const base = projectId === undefined ? '' : company ? `/company/projects/${projectId}` : `/projects/${projectId}`;
  const key = ['interviews', base];
  const q = useQuery({ queryKey: key, queryFn: async () => (await api<{ data: Board }>(`${base}/interviews`)).data });
  const fail = (e: unknown) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error');
  const call = useMutation({ mutationFn: ({ path, method, body }: { path: string; method: 'POST' | 'DELETE'; body?: Record<string, unknown> }) => api(path, { method, body }),
    onSuccess: () => { toast(t('ivs.saved')); void qc.invalidateQueries({ queryKey: ['interviews'] }); }, onError: fail });
  const [slot, setSlot] = useState({ starts_at: '', place: '', capacity: '1', minutes: '30', online: false });
  const when = (iso: string) => new Date(iso).toLocaleString(intlLocale(locale), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
  const add = (e: FormEvent) => {
    e.preventDefault();
    const body = { starts_at: slot.starts_at, place: slot.place.trim(), capacity: Number(slot.capacity), minutes: Number(slot.minutes), ...(company || projectId === undefined ? {} : { project_id: projectId }) };
    call.mutate({ path: company ? `${base}/slots` : '/interview-slots', method: 'POST', body });
  };
  const b = q.data;
  const Wrap = bare ? 'div' : Card;
  const addForm = (
      <form ref={addRef} className={cx(addFirst ? 'mb-3' : 'mt-3', 'space-y-2 rounded-xl border border-line p-3')} onSubmit={add} aria-label={t('ivs.addTime')}>
        <div role="radiogroup" aria-label={t('ivs.mode')} className="inline-flex rounded-lg border border-line p-0.5 text-[13px]">
          {([false, true] as const).map((on) => (
            <button key={String(on)} type="button" role="radio" aria-checked={slot.online === on} onClick={() => setSlot({ ...slot, online: on, place: '' })}
              className={cx('inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 font-semibold', slot.online === on ? 'bg-brand text-white' : 'text-muted')}>
              {on ? <Video className="size-3.5" /> : <MapPin className="size-3.5" />}{t(on ? 'ivs.onlineMode' : 'ivs.inPerson')}
            </button>
          ))}
        </div>
        <div className="grid items-end gap-2 sm:grid-cols-[1.6fr_0.6fr_0.6fr]">
          <DateTimeFields label={t('ivs.when')} min={todayLocal()} value={slot.starts_at} onChange={(v) => setSlot({ ...slot, starts_at: v })} required />
          <Field label={t('ivs.minutes')} type="number" min={10} max={240} step={5} value={slot.minutes} onChange={(e) => setSlot({ ...slot, minutes: e.target.value })} />
          <Field label={t('ivs.capacity')} type="number" min={1} max={50} value={slot.capacity} onChange={(e) => setSlot({ ...slot, capacity: e.target.value })} />
        </div>
        {slot.online
          ? <Field label={t('ivs.link')} type="url" pattern="https://.+" placeholder="https://meet.google.com/…" hint={t('ivs.linkHint')} value={slot.place} onChange={(e) => setSlot({ ...slot, place: e.target.value })} required />
          : <Field label={t('ivs.address')} value={slot.place} onChange={(e) => setSlot({ ...slot, place: e.target.value })} required />}
        <Button type="submit" loading={call.isPending}>{t('ivs.addTime')}</Button>
      </form>
  );
  return (
    <Wrap className={bare ? '' : 'p-4'} aria-label={t('ivs.title')}>
      {addFirst && addForm}
      <h2 className="text-[15px] font-bold text-ink">{t(projectId === undefined ? 'ivs.academyTitle' : 'ivs.title')}</h2>
      <p className="text-[13px] text-muted">{t(projectId === undefined ? 'ivs.academyHint' : 'ivs.hint')}</p>
      <ul className="mt-3 divide-y divide-line text-[13px]">
        {(b?.interviews ?? []).map((i) => (
          <li key={i.id} className="py-2" aria-label={i.name}><div className="flex flex-wrap items-center justify-between gap-2">
            <span>
              <span className="font-semibold text-ink">{i.name}</span>
              {i.company && !company && <span className="text-muted"> · {i.company}</span>}
              {i.opening && <span className="text-muted"> · {i.opening}</span>}
              {/* OB-7: a company opens a CV only when the applicant agreed to share it with them */}
              {company && i.cv && <button type="button" onClick={() => void apiBlobGet(`${base}/interviews/${i.id}/cv`).then((b) => window.open(URL.createObjectURL(b), '_blank', 'noopener')).catch(() => toast(t('common.error'), 'error'))}
                className="ml-2 inline-flex items-center gap-1 font-semibold text-brand hover:underline"><FileUser className="size-3.5" aria-hidden />{t('opn.viewCv')}</button>}
              <span className="block text-muted">{i.slot ? `${when(i.slot.starts_at)} · ${i.slot.place}` : t(i.opened ? 'ivs.openedNoTime' : 'ivs.notOpened')}{i.screening ? ` · ${t('ivs.screening', { score: i.screening.score, of: i.screening.of })}` : ''}</span>
            </span>
            {i.outcome ? <Badge tone={i.outcome === 'appointed' ? 'success' : i.outcome === 'reserve' ? 'warning' : 'neutral'}>{t(`ivs.o.${i.outcome}` as 'ivs.o.appointed')}</Badge> : (
              <span className="flex flex-wrap gap-1">{OUTCOMES.map((o) => <Button key={o} size="sm" variant={o === 'appointed' ? 'primary' : 'ghost'} onClick={() => call.mutate({ path: company ? `${base}/interviews/${i.id}/outcome` : `/interviews/${i.id}/outcome`, method: 'POST', body: { outcome: o } })}>{t(`ivs.o.${o}`)}</Button>)}</span>
            )}
            </div>
            <InterviewNotes notes={i.notes ?? []} average={i.average ?? null} post={company ? `${base}/interviews/${i.id}/notes` : `/interviews/${i.id}/notes`} company={company} hasCompany={i.company !== null} />
          </li>
        ))}
        {b && b.interviews.length === 0 && <li className="py-2 text-muted">{t('ivs.none')}</li>}
      </ul>
      <h3 className="mt-4 text-[14px] font-bold text-ink">{t('ivs.times')}</h3>
      <ul className="mt-1 text-[13px]">
        {(b?.slots ?? []).map((s) => (
          <li key={s.id} className="flex items-center justify-between gap-2 py-1">
            <span className="min-w-0"><span className="font-semibold text-ink">{when(s.starts_at)}</span> · {t('iv.minutes', { n: s.minutes })} · {s.online ? <a href={s.place} target="_blank" rel="noopener noreferrer" className="font-semibold text-brand underline">{t('ivs.onlineMode')}</a> : s.place} · {t('ivs.booked', { n: s.booked, of: s.capacity })}</span>
            <Button size="sm" variant="ghost" aria-label={t('ivs.remove')} icon={<Trash2 className="size-4" />} onClick={() => call.mutate({ path: company ? `${base}/slots/${s.id}` : `/interview-slots/${s.id}`, method: 'DELETE' })} />
          </li>
        ))}
      </ul>
      {!addFirst && addForm}
    </Wrap>
  );
}

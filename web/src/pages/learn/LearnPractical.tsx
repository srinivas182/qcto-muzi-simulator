import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Camera, Flag, Gamepad2, Send, X } from 'lucide-react';
import type { MyPracticalRecord, PracticeSent } from '@simuwork/core';
import { Badge, Button, Card, cx, inputClass, PageHeader, Skeleton, useToast } from '../../components/ui';
import { API_BASE, api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { compressPhoto } from '../../lib/photo';
import { signingLocation } from '../../lib/signingLocation';

const when = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short', year: 'numeric' }) : '');
const tone = (s: MyPracticalRecord['status']) => (s === 'done' ? 'success' : s === 'done_with_help' || s === 'not_yet' ? 'warning' : 'neutral');

/**
 * PE-1b (approved by Srini, 25 Dec 2026): the learner sees the practical work their facilitator recorded in class,
 * with the notes and photos, and answers it, or says "That's not right" (the assessor sees that flag).
 */
export default function LearnPractical() {
  const { t, needSims, simsReady } = useI18n();
  useEffect(() => needSims(), [needSims]); // this page's words load with it (kept out of the first load)
  const q = useQuery({ queryKey: ['learn-practical'], queryFn: () => api<{ data: MyPracticalRecord[]; practice?: PracticeSent[] }>('/learn/practical') });
  const list = q.data?.data;
  const practice = q.data?.practice ?? [];
  if (!simsReady) return <Skeleton className="mx-auto h-64 max-w-2xl rounded-2xl" />;
  return (
    <div className="sw-in mx-auto max-w-2xl space-y-4">
      <Link to="/learn/attendance" className="inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('lat.title')}</Link>
      <PageHeader title={t('lpw.title')} lead={t('lpw.lead')} />
      {practice.length > 0 && (
        <Card className="space-y-2 p-4">
          <h2 className="flex items-center gap-2 font-bold text-ink"><Gamepad2 className="size-5 text-brand" />{t('lpw.practice')}</h2>
          <ul className="space-y-2">
            {practice.map((p) => (
              <li key={p.id} className="flex flex-wrap items-center gap-2">
                <span className="min-w-0 flex-1 text-[14px] text-ink">{p.title}<span className="block text-[12px] text-muted">{t('lpw.sentBy', { name: p.by ?? '', date: when(p.at) })}</span></span>
                <Link to={`/learn/enrolments/${p.enrolment_id}/simulators/${p.activity_id}`}><Button size="sm">{t('lpw.practiseNow')}</Button></Link>
              </li>
            ))}
          </ul>
        </Card>
      )}
      {!list ? <Skeleton className="h-40 rounded-2xl" /> : list.length === 0 ? <Card className="p-5 text-[14px] text-muted">{t('lpw.none')}</Card>
        : list.map((r) => <Item key={r.id} r={r} />)}
    </div>
  );
}

function Item({ r }: { r: MyPracticalRecord }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const [body, setBody] = useState('');
  const [notRight, setNotRight] = useState(false);
  const [photo, setPhoto] = useState<Blob | null>(null);
  const [error, setError] = useState('');
  const camera = useRef<HTMLInputElement>(null);
  const send = useMutation({
    mutationFn: async () => {
      const p = await signingLocation(6000);
      const form = new FormData();
      form.append('body', body.trim());
      form.append('client_id', crypto.randomUUID());
      if (notRight) form.append('not_right', '1');
      if (photo) form.append('photo', photo, 'mine.jpg');
      for (const [k, v] of Object.entries({ latitude: p.latitude, longitude: p.longitude, accuracy: p.accuracy, location: p.location })) if (v !== undefined) form.append(k, String(v));
      return api(`/learn/practical-records/${r.id}/replies`, { method: 'POST', body: form });
    },
    onSuccess: () => { setBody(''); setPhoto(null); setNotRight(false); setOpen(false); toast(t('lpw.sent')); void qc.invalidateQueries({ queryKey: ['learn-practical'] }); },
    onError: (e) => setError(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error')),
  });
  const submit = () => {
    setError('');
    if (body.trim().length < (notRight ? 3 : 1)) { setError(t(notRight ? 'lpw.sayWhat' : 'lpw.write')); return; }
    send.mutate();
  };

  return (
    <Card className="space-y-3 p-4">
      <div className="flex flex-wrap items-start gap-2">
        <div className="min-w-0 flex-1">
          <p className="font-semibold text-ink">{r.task ? `${r.task.code} · ${r.task.title}` : t('lpw.note')}</p>
          <p className="text-[13px] text-muted">{[r.class, r.session_title, when(r.session_at)].filter(Boolean).join(' · ')}</p>
        </div>
        <Badge tone={tone(r.status)}>{t(`lpw.s.${r.status}`)}{r.try > 1 ? ` · ${t('lpw.try', { n: r.try })}` : ''}</Badge>
        {r.not_right && <Badge tone="warning"><Flag className="size-3" />{t('lpw.flagged')}</Badge>}
      </div>
      {r.decision && (
        <p className={cx('rounded-xl px-3 py-2 text-[14px]', r.decision.result === 'competent' ? 'bg-[#E6F6F1] text-[#0B7A5C]' : 'bg-[#FFF7E6] text-[#8A5A00]')}>
          <span className="font-semibold">{t(r.decision.result === 'competent' ? 'lpw.competent' : 'lpw.notYetAssessor', { name: r.decision.by ?? '' })}</span>{r.decision.feedback ? ` ${r.decision.feedback}` : ''}
        </p>
      )}
      {r.note && <p className="rounded-xl bg-surface-2 px-3 py-2 text-[14px] text-ink">{t('lpw.from', { name: r.by ?? '' })} {r.note}</p>}
      {r.photo_ids.length > 0 && (
        <div className="flex flex-wrap gap-2">{r.photo_ids.map((p) => <img key={p} src={`${API_BASE}/learn/practical-photos/${p}`} alt={t('lpw.photo')} className="h-20 w-28 rounded-lg object-cover" loading="lazy" />)}</div>
      )}
      {r.replies.length > 0 && (
        <ul className="space-y-2 border-l-2 border-line pl-3">
          {r.replies.map((x) => (
            <li key={x.id} className="text-[14px]">
              <p className="text-[12px] font-semibold text-muted">{x.author === 'learner' ? t('lpw.you') : x.name}{x.not_right ? ` · ${t('lpw.flagged')}` : ''}</p>
              <p className="text-ink">{x.body}</p>
              {x.photo && <img src={`${API_BASE}/learn/practical-replies/${x.id}/photo`} alt={t('lpw.photo')} className="mt-1 h-16 w-20 rounded-md object-cover" loading="lazy" />}
            </li>
          ))}
        </ul>
      )}
      {!open ? (
        <div className="flex flex-wrap gap-2">
          <Button size="sm" variant="secondary" icon={<Send className="size-4" />} onClick={() => setOpen(true)}>{t('lpw.reply')}</Button>
          {!r.not_right && <Button size="sm" variant="ghost" icon={<Flag className="size-4" />} onClick={() => { setNotRight(true); setOpen(true); }}>{t('lpw.notRight')}</Button>}
        </div>
      ) : (
        <div className="space-y-2">
          <label htmlFor={`lpw-${r.id}`} className="text-[13px] font-semibold text-ink">{t(notRight ? 'lpw.whatNotRight' : 'lpw.yourReply')}</label>
          <textarea id={`lpw-${r.id}`} rows={3} maxLength={1000} className={cx(inputClass, 'h-auto py-2')} value={body} onChange={(e) => setBody(e.target.value)} />
          <div className="flex flex-wrap items-center gap-2">
            {photo ? (
              <span className="inline-flex items-center gap-1 rounded-full bg-surface-2 px-2 py-1 text-[12px] text-ink">{t('lpw.photoAdded')}
                <button type="button" aria-label={t('lpw.removePhoto')} onClick={() => setPhoto(null)}><X className="size-3.5" /></button>
              </span>
            ) : <Button size="sm" variant="ghost" icon={<Camera className="size-4" />} onClick={() => camera.current?.click()}>{t('lpw.addPhoto')}</Button>}
            <input ref={camera} type="file" accept="image/*" className="hidden" data-testid={`lpw-photo-${r.id}`}
              onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) void compressPhoto(f, 300 * 1024, 1280).then(setPhoto).catch(() => setError(t('lpw.photoFail'))); }} />
            <span className="flex-1" />
            <Button size="sm" variant="ghost" onClick={() => { setOpen(false); setNotRight(false); setError(''); }}>{t('common.cancel')}</Button>
            <Button size="sm" loading={send.isPending} onClick={submit}>{t('lpw.send')}</Button>
          </div>
          {error && <p role="alert" className="text-[14px] font-semibold text-[#B42328]">{error}</p>}
        </div>
      )}
    </Card>
  );
}

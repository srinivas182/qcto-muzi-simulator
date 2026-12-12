import { useEffect, useRef, useState } from 'react';
import { useLocation, useNavigate } from 'react-router';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { ArrowRight, BellRing, Check, Mic, Send, Sparkles, Square, Volume2, VolumeX } from 'lucide-react';
import type { AskAction, AskAnswer, AskStatus, AskTurn } from '@simuwork/core';
import { Button, Drawer, cx } from '../ui';
import { api, apiBlob, ApiError } from '../../lib/api';
import { areaPrefix } from '../../lib/area';
import { useI18n } from '../../lib/i18n';

export type AskRole = 'learner' | 'staff' | 'hq';
const MAX_SECONDS = 30;

/**
 * J3a "Ask": a side panel to type or speak a question and get an answer from the person's own permitted facts,
 * with buttons to the right screens and an option to hear the answer. The chat lives only in this panel.
 */
export default function AskPanel({ open, onClose, status, role }: { open: boolean; onClose: () => void; status: AskStatus; role: AskRole }) {
  const { t, locale } = useI18n();
  const navigate = useNavigate();
  const { pathname } = useLocation();
  const qc = useQueryClient();
  const [turns, setTurns] = useState<AskTurn[]>([]);
  const [text, setText] = useState('');
  const [left, setLeft] = useState(status.left);
  const [error, setError] = useState<string | null>(null);
  const end = useRef<HTMLDivElement>(null);
  useEffect(() => { end.current?.scrollIntoView?.({ block: 'end' }); }, [turns.length]);

  const ask = useMutation({
    mutationFn: (question: string) => api<{ data: AskAnswer }>(`${areaPrefix()}/assistant/ask`, { method: 'POST', body: {
      question, page: pathname, locale, history: turns.slice(-6).map((x) => ({ q: x.q, a: x.a })),
    } }),
    onSuccess: (r, q) => { setTurns((x) => [...x, { q, a: r.data.answer, links: r.data.links, actions: r.data.actions ?? [] }]); setLeft(r.data.left); setText(''); setError(null); void qc.invalidateQueries({ queryKey: ['ask-status'] }); },
    onError: (e) => setError(e instanceof ApiError ? e.message : t('ask.unavailable')),
  });
  const send = (q = text) => { const v = q.trim(); if (v.length >= 2 && !ask.isPending) ask.mutate(v); };
  const suggestions = role === 'learner' ? ['ask.s.learner1', 'ask.s.learner2', 'ask.s.learner3'] as const
    : role === 'hq' ? ['ask.s.hq1', 'ask.s.hq2', 'ask.s.hq3'] as const : ['ask.s.staff1', 'ask.s.staff2', 'ask.s.staff3'] as const;

  return (
    <Drawer open={open} onClose={onClose} title={<span className="flex items-center gap-2"><Sparkles className="size-5 text-brand" />{t('ask.title')}</span>} subtitle={t('ask.lead')} width="max-w-md"
      footer={
        <div className="grid w-full gap-2">
          {error && <p role="alert" className="rounded-lg bg-[#FDECEC] px-3 py-2 text-[13px] text-[#B42328]">{error}</p>}
          <form className="flex w-full items-end gap-2" onSubmit={(e) => { e.preventDefault(); send(); }}>
            <textarea value={text} onChange={(e) => setText(e.target.value)} rows={1} maxLength={600} placeholder={t('ask.placeholder')} aria-label={t('ask.placeholder')}
              onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); } }}
              className="max-h-32 min-h-11 min-w-0 flex-1 resize-none rounded-xl border-[1.5px] border-line bg-surface px-3 py-2.5 text-[15px] text-ink focus:border-brand focus:outline-none" />
            {status.listen.includes(locale) && <MicButton onText={(v) => setText((x) => (x ? `${x} ${v}` : v))} onError={setError} />}
            <Button type="submit" icon={<Send className="size-4" />} loading={ask.isPending} disabled={text.trim().length < 2} aria-label={t('ask.send')}>{''}</Button>
          </form>
          <p className="flex justify-between gap-2 text-[11px] text-muted"><span>{t('ask.private')}</span><span className={cx('shrink-0', left < 5 && 'font-semibold text-[#B25E00]')}>{t('ask.left', { n: left })}</span></p>
        </div>
      }>
      <div className="grid gap-4" aria-live="polite">
        {turns.length === 0 && (
          <div>
            <p className="mb-2 text-[13px] font-semibold text-muted">{t('ask.try')}</p>
            <div className="flex flex-wrap gap-2">
              {suggestions.map((k) => (
                <button key={k} type="button" onClick={() => send(t(k))} className="rounded-full border border-line bg-surface px-3 py-1.5 text-left text-[13px] text-ink hover:border-brand hover:text-brand">{t(k)}</button>
              ))}
            </div>
          </div>
        )}
        {turns.map((x, i) => (
          <div key={i} className="grid gap-2">
            <p className="ml-auto max-w-[85%] whitespace-pre-line rounded-2xl rounded-br-md bg-brand px-3.5 py-2 text-[14px] text-white">{x.q}</p>
            <div className="max-w-[94%] rounded-2xl rounded-bl-md bg-surface-2 px-3.5 py-2.5 text-[14px] leading-relaxed text-ink">
              <p className="whitespace-pre-line">{x.a}</p>
              {(x.links.length > 0 || status.speak.includes(locale)) && (
                <div className="mt-2 flex flex-wrap items-center gap-1.5">
                  {x.links.map((l) => (
                    <button key={l.path} type="button" onClick={() => { onClose(); void navigate(l.path); }}
                      className="inline-flex items-center gap-1 rounded-lg bg-surface px-2.5 py-1 text-[13px] font-semibold text-brand ring-1 ring-line hover:ring-brand">
                      {l.label}<ArrowRight className="size-3.5" />
                    </button>
                  ))}
                  {status.speak.includes(locale) && <ReadAloud text={x.a} />}
                </div>
              )}
              {(x.actions ?? []).map((a) => <ActionCard key={a.enrolment_id} action={a} />)}
            </div>
          </div>
        ))}
        {ask.isPending && <p className="flex items-center gap-2 text-[13px] text-muted"><Sparkles className="size-4 animate-pulse text-brand" />{t('ask.thinking')}</p>}
        {turns.length > 0 && !ask.isPending && <button type="button" onClick={() => { setTurns([]); setError(null); }} className="justify-self-start text-[12px] font-semibold text-muted hover:text-ink">{t('ask.new')}</button>}
        <div ref={end} />
      </div>
    </Drawer>
  );
}

/** J3b: an action Ask suggests. Nothing happens until the person confirms; the normal permission checks apply. */
function ActionCard({ action }: { action: AskAction }) {
  const { t } = useI18n();
  const [asking, setAsking] = useState(false);
  const send = useMutation({ mutationFn: () => api(`/enrolments/${action.enrolment_id}/nudge`, { method: 'POST' }) });
  if (send.isSuccess) return <p role="status" className="mt-2 flex items-center gap-1.5 text-[13px] font-semibold text-[#1E7A46]"><Check className="size-4" />{t('ask.action.sent', { name: action.learner })}</p>;
  if (send.isError) return <p role="status" className="mt-2 text-[13px] text-[#B42328]">{t('ask.action.failed', { name: action.learner })}</p>;
  return (
    <div className="mt-2 rounded-xl border border-line bg-surface p-2.5">
      {!asking ? (
        <button type="button" onClick={() => setAsking(true)} className="inline-flex items-center gap-1.5 text-[13px] font-semibold text-brand hover:underline">
          <BellRing className="size-4" />{t('ask.action.remind', { name: action.learner })}
        </button>
      ) : (
        <div className="flex flex-wrap items-center gap-2">
          <span className="text-[13px] text-ink">{t('ask.action.remind', { name: action.learner })}?</span>
          <Button size="sm" loading={send.isPending} onClick={() => send.mutate()}>{t('ask.action.confirm')}</Button>
          <Button size="sm" variant="ghost" onClick={() => setAsking(false)}>{t('ask.action.cancel')}</Button>
        </div>
      )}
    </div>
  );
}

/** Tap to start, tap to stop (at most 30 seconds). The recording goes to the server once, to be written down. */
function MicButton({ onText, onError }: { onText: (text: string) => void; onError: (message: string | null) => void }) {
  const { t, locale } = useI18n();
  const [state, setState] = useState<'idle' | 'recording' | 'sending'>('idle');
  const rec = useRef<MediaRecorder | null>(null);
  const timer = useRef<number | undefined>(undefined);
  useEffect(() => () => { window.clearTimeout(timer.current); rec.current?.stream.getTracks().forEach((x) => x.stop()); }, []);

  const start = async () => {
    onError(null);
    let stream: MediaStream;
    try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); } catch { onError(t('ask.noMic')); return; }
    const r = new MediaRecorder(stream);
    const chunks: Blob[] = [];
    r.ondataavailable = (e) => { if (e.data.size) chunks.push(e.data); };
    r.onstop = async () => {
      stream.getTracks().forEach((x) => x.stop());
      window.clearTimeout(timer.current);
      setState('sending');
      const form = new FormData();
      form.append('audio', new Blob(chunks, { type: r.mimeType || 'audio/webm' }), 'question.webm');
      form.append('locale', locale);
      try {
        const res = await api<{ data: { text: string } }>(`${areaPrefix()}/assistant/listen`, { method: 'POST', body: form });
        if (res.data.text) onText(res.data.text);
      } catch (e) { onError(e instanceof ApiError ? e.message : t('ask.noVoice')); }
      setState('idle');
    };
    rec.current = r;
    r.start();
    setState('recording');
    timer.current = window.setTimeout(() => r.state === 'recording' && r.stop(), MAX_SECONDS * 1000);
  };
  const stop = () => rec.current?.state === 'recording' && rec.current.stop();
  return (
    <button type="button" onClick={() => (state === 'recording' ? stop() : state === 'idle' ? void start() : undefined)} disabled={state === 'sending'}
      aria-label={state === 'recording' ? t('ask.stop') : t('ask.speak')} title={state === 'recording' ? t('ask.listening') : state === 'sending' ? t('ask.transcribing') : t('ask.speak')}
      className={cx('grid size-11 shrink-0 place-items-center rounded-xl border-[1.5px] transition', state === 'recording' ? 'animate-pulse border-[#B42328] bg-[#FDECEC] text-[#B42328]' : 'border-line bg-surface text-ink hover:border-brand hover:text-brand', state === 'sending' && 'opacity-60')}>
      {state === 'recording' ? <Square className="size-4 fill-current" /> : <Mic className="size-5" />}
    </button>
  );
}

/** Plays the answer in the person's language; the audio is made on request and not kept. */
function ReadAloud({ text }: { text: string }) {
  const { t, locale } = useI18n();
  const [audio, setAudio] = useState<HTMLAudioElement | null>(null);
  const [busy, setBusy] = useState(false);
  useEffect(() => () => { audio?.pause(); }, [audio]);
  const play = async () => {
    if (audio) { audio.pause(); setAudio(null); return; }
    setBusy(true);
    try {
      const a = new Audio(URL.createObjectURL(await apiBlob(`${areaPrefix()}/assistant/speak`, { text: text.slice(0, 1500), locale })));
      a.onended = () => setAudio(null);
      setAudio(a);
      await a.play();
    } catch { setAudio(null); }
    setBusy(false);
  };
  return (
    <button type="button" onClick={() => void play()} disabled={busy} aria-label={audio ? t('ask.stopReading') : t('ask.readAloud')} title={audio ? t('ask.stopReading') : t('ask.readAloud')}
      className="grid size-7 place-items-center rounded-lg text-muted hover:bg-surface hover:text-brand disabled:opacity-50">
      {audio ? <VolumeX className="size-4" /> : <Volume2 className={cx('size-4', busy && 'animate-pulse')} />}
    </button>
  );
}

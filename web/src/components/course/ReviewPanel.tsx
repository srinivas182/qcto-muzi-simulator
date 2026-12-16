import { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, ShieldAlert, ThumbsUp, Wrench } from 'lucide-react';
import type { TopicStep } from '@simuwork/core';
import { Button, cx, inputClass, useToast } from '../ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Verdict = 'right' | 'change' | 'wrong';
interface Mine { signed_off: number[]; items: { id: string; step: string; verdict: Verdict; body: string | null; quote: string | null; fixed: boolean; at: string }[] }

const KEY = 'sw.review';
/** U5-4c: review mode is a choice on this device (Me → Review mode, or a link with ?review=1). */
export const reviewMode = {
  get: (): boolean => { try { if (new URLSearchParams(window.location.search).get('review') === '1') localStorage.setItem(KEY, '1'); return localStorage.getItem(KEY) === '1'; } catch { return false; } },
  set: (on: boolean) => { try { if (on) localStorage.setItem(KEY, '1'); else localStorage.removeItem(KEY); } catch { /* this visit only */ } },
};

const VERDICTS: { v: Verdict; icon: typeof ThumbsUp; tone: string }[] = [
  { v: 'right', icon: ThumbsUp, tone: 'border-[#0B7A5C] text-[#0B7A5C] bg-[#E6F7F1]' },
  { v: 'change', icon: Wrench, tone: 'border-[#B45309] text-[#8A4B0F] bg-[#FFF8E6]' },
  { v: 'wrong', icon: ShieldAlert, tone: 'border-[#B42318] text-[#B42318] bg-[#FFE8EC]' },
];

export function useMyFeedback(eid: string) {
  return useQuery({ queryKey: ['my-feedback', eid], queryFn: async () => (await api<{ data: Mine }>(`/learn/enrolments/${eid}/feedback`)).data });
}

/** U5-4c (approved preview R1): the banner at the top of every step in review mode. */
export function ReviewBanner({ eid, topics }: { eid: string; topics: number }) {
  const { t } = useI18n();
  const mine = useMyFeedback(eid);
  return (
    <div role="status" className="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-[#3730A3] px-4 py-2.5 text-[13px] font-semibold text-white">
      <span>{t('rv2.banner')}</span>
      <span className="whitespace-nowrap">{t('rv2.count', { n: mine.data?.signed_off.length ?? 0, total: topics })}</span>
    </div>
  );
}

/**
 * U5-4c (approved preview R1): beside the step a reviewer sees exactly what learners see and gives feedback in one tap
 * (Looks right · Needs a change · Wrong / unsafe), with the words they highlighted; what they said earlier on this
 * topic and whether HQ has fixed it; and "I've reviewed this topic", signed off by the expert, never on their behalf.
 */
export function ReviewPanel({ eid, step, topic }: { eid: string; step: TopicStep; topic: TopicStep[] }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const mine = useMyFeedback(eid);
  const [verdict, setVerdict] = useState<Verdict | null>(null);
  const [body, setBody] = useState('');
  const [quote, setQuote] = useState('');
  // Highlighting text anywhere on the page brings it along as the quote.
  useEffect(() => {
    const pick = () => { const s = (window.getSelection()?.toString() ?? '').trim(); if (s.length > 2) setQuote(s.slice(0, 500)); };
    document.addEventListener('mouseup', pick);
    document.addEventListener('keyup', pick);
    return () => { document.removeEventListener('mouseup', pick); document.removeEventListener('keyup', pick); };
  }, []);
  const done = () => { void qc.invalidateQueries({ queryKey: ['my-feedback', eid] }); };
  const send = useMutation({
    mutationFn: () => api(`/learn/enrolments/${eid}/feedback`, { method: 'POST', body: { step: step.key, verdict, activity_id: step.activity, body: body.trim() || null, quote: quote.trim() || null } }),
    onSuccess: () => { toast(t('cp.fb.sent')); setVerdict(null); setBody(''); setQuote(''); done(); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const signOff = useMutation({
    mutationFn: () => api(`/learn/enrolments/${eid}/feedback`, { method: 'POST', body: { step: `topic:${step.unit}`, verdict: 'right', body: t('rv2.signedBody', { n: step.unit }) } }),
    onSuccess: () => { toast(t('rv2.signedToast', { n: step.unit })); done(); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const keys = new Set(topic.map((s) => s.key));
  const earlier = (mine.data?.items ?? []).filter((f) => keys.has(f.step));
  const seen = new Set(earlier.map((f) => f.step));
  const signed = mine.data?.signed_off.includes(step.unit) ?? false;
  const needsBody = verdict !== null && verdict !== 'right';
  return (
    <aside aria-label={t('rv2.title')} className="rounded-2xl border border-line bg-surface p-5">
      <h2 className="text-[18px] font-bold text-ink">{t('rv2.title')}</h2>
      <div role="radiogroup" aria-label={t('rv2.title')} className="mt-3 grid grid-cols-3 gap-2">
        {VERDICTS.map(({ v, icon: Icon, tone }) => (
          <button key={v} type="button" role="radio" aria-checked={verdict === v} onClick={() => setVerdict(v)}
            className={cx('flex items-center gap-1.5 rounded-xl border-[1.5px] px-2.5 py-2 text-left text-[13px] font-semibold', verdict === v ? tone : 'border-line text-ink hover:border-brand')}>
            <Icon className="size-4 shrink-0" />{t(`cp.fb.${v}`)}
          </button>
        ))}
      </div>
      {quote ? (
        <div className="mt-3 rounded-xl border border-line bg-surface-2 p-3 text-[13px]">
          <p className="text-muted">{t('rv2.onText')}</p>
          <p className="mt-1 text-ink">“{quote}”</p>
          <button type="button" onClick={() => setQuote('')} className="mt-1 text-[12px] font-semibold text-brand hover:underline">{t('cp.fb.dropQuote')}</button>
        </div>
      ) : <p className="mt-3 text-[12px] text-muted">{t('rv2.highlight')}</p>}
      <label className="mt-3 block text-[13px] font-semibold text-ink">{t(needsBody ? 'cp.fb.whatNeeded' : 'cp.fb.comment')}
        <textarea value={body} onChange={(e) => setBody(e.target.value)} rows={3} maxLength={2000} className={cx(inputClass, 'mt-1 h-auto py-2 text-[14px]')} placeholder={t('cp.fb.placeholder')} />
      </label>
      <Button className="mt-3" disabled={!verdict || (needsBody && body.trim().length < 2)} loading={send.isPending} onClick={() => send.mutate()}>{t('rv2.send')}</Button>

      <div className="mt-5 border-t border-line pt-4">
        <h3 className="text-[12px] font-bold uppercase tracking-wide text-muted">{t('rv2.earlier')}</h3>
        {earlier.length === 0 ? <p className="mt-2 text-[13px] text-muted">{t('rv2.none')}</p> : (
          <ul className="mt-2 grid gap-1.5">
            {earlier.slice(0, 6).map((f) => (
              <li key={f.id} className="flex items-start gap-2 text-[13px] text-ink">
                <span className={cx('shrink-0 rounded-md px-1.5 py-0.5 text-[11px] font-bold', f.fixed ? 'bg-[#E7F6F0] text-[#0B7A5C]' : f.verdict === 'right' ? 'bg-surface-2 text-muted' : 'bg-[#FFF1DB] text-[#B45309]')}>{t(f.fixed ? 'rv2.fixed' : f.verdict === 'right' ? 'rv2.ok' : 'rv2.withHq')}</span>
                <span className="min-w-0">{f.body ?? f.quote ?? t(`cp.fb.${f.verdict}`)}</span>
              </li>
            ))}
          </ul>
        )}
      </div>

      {step.unit > 0 && (
        <div className="mt-5 border-t border-line pt-4">
          <h3 className="text-[12px] font-bold uppercase tracking-wide text-muted">{t('rv2.signOff', { n: step.unit })}</h3>
          <p className="mt-2 flex flex-wrap gap-x-2 gap-y-1 text-[12px] text-muted">
            {topic.map((s) => <span key={s.key} className="inline-flex items-center gap-0.5">{t(`lh4.kind.${s.kind}`)} {seen.has(s.key) ? <Check className="size-3.5 text-[#0B7A5C]" aria-label={t('rv2.looked')} /> : <span aria-hidden>□</span>}</span>)}
          </p>
          {signed ? <p className="mt-3 inline-flex items-center gap-1.5 rounded-xl bg-[#E7F6F0] px-3 py-2 text-[13px] font-semibold text-[#0B7A5C]"><Check className="size-4" />{t('rv2.signed')}</p>
            : <Button className="mt-3" size="sm" variant="secondary" icon={<Check className="size-4" />} loading={signOff.isPending} onClick={() => signOff.mutate()}>{t('rv2.reviewed')}</Button>}
          <p className="mt-2 text-[11px] text-muted">{t('rv2.byYou')}</p>
        </div>
      )}
    </aside>
  );
}

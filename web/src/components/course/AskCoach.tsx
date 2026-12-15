import { useState } from 'react';
import { useMutation } from '@tanstack/react-query';
import { MessageCircleQuestion, Send, Sparkles } from 'lucide-react';
import { Button, Drawer, cx } from '../ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Turn = { q: string; a: string; source: 'ai' | 'lesson' };

/**
 * J1 "Ask the coach": in lessons, practice tests and recaps (never in real assessments). The coach answers about the
 * material in front of the learner, in their language. Questions are not stored; only a daily count.
 * U1-3: in a lesson it is "Ask about this lesson" and answers from the lesson's text only; without the AI it shows the
 * lesson's own passages that match the question.
 */
export function AskCoach({ eid, lessonId, unit, className }: { eid: string; lessonId?: string; unit?: number; className?: string }) {
  const { t, locale } = useI18n();
  const [open, setOpen] = useState(false);
  const [q, setQ] = useState('');
  const [turns, setTurns] = useState<Turn[]>([]);
  const [left, setLeft] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const ask = useMutation({
    mutationFn: (question: string) => api<{ data: { answer: string; left: number; source?: 'ai' | 'lesson' } }>(`/learn/enrolments/${eid}/ask`, { method: 'POST', body: { question, lesson_id: lessonId ?? null, unit: unit ?? null, locale } }),
    onSuccess: (r, question) => { setTurns((x) => [...x, { q: question, a: r.data.answer, source: r.data.source ?? 'ai' }]); setLeft(r.data.left); setQ(''); setError(null); },
    onError: (e) => setError(e instanceof ApiError ? e.message : t('common.error')),
  });
  const title = lessonId ? t('lq.ask') : t('pth.ask');
  const send = () => { const v = q.trim(); if (v.length >= 3 && !ask.isPending) ask.mutate(v); };
  return (
    <>
      <Button variant="secondary" size="sm" icon={<MessageCircleQuestion className="size-4" />} onClick={() => setOpen(true)} className={className}>{title}</Button>
      <Drawer open={open} onClose={() => setOpen(false)} title={title} subtitle={lessonId ? t('lq.lead') : t('pth.askLead')}
        footer={
          <form className="flex w-full gap-2" onSubmit={(e) => { e.preventDefault(); send(); }}>
            <input value={q} onChange={(e) => setQ(e.target.value)} maxLength={500} placeholder={t('pth.askPlaceholder')} aria-label={t('pth.askPlaceholder')}
              className="h-11 min-w-0 flex-1 rounded-lg border-[1.5px] border-line bg-surface px-3 text-[15px] text-ink focus:border-brand focus:outline-none" />
            <Button type="submit" icon={<Send className="size-4" />} loading={ask.isPending} disabled={q.trim().length < 3}>{t('pth.send')}</Button>
          </form>
        }>
        <div className="grid gap-3" aria-live="polite">
          {turns.map((x, i) => (
            <div key={i} className="grid gap-2">
              <p className="ml-auto max-w-[85%] rounded-2xl rounded-br-md bg-brand px-3.5 py-2 text-[14px] text-white">{x.q}</p>
              <p className="flex max-w-[92%] gap-2 rounded-2xl rounded-bl-md bg-surface-2 px-3.5 py-2.5 text-[14px] leading-relaxed text-ink">
                <Sparkles className="mt-0.5 size-4 shrink-0 text-brand" /><span className="whitespace-pre-line">{x.a || t('lq.notCovered')}</span>
              </p>
              {x.source === 'lesson' && x.a && <p className="text-[12px] text-muted">{t('lq.fromLesson')}</p>}
            </div>
          ))}
          {ask.isPending && <p className="text-[13px] text-muted">{t('pth.thinking')}</p>}
          {error && <p className="rounded-lg bg-[#FDECEC] px-3 py-2 text-[13px] text-[#B42328]">{error}</p>}
          {left !== null && <p className={cx('text-[12px]', left < 5 ? 'text-[#B25E00]' : 'text-muted')}>{t('pth.left', { n: left })}</p>}
        </div>
      </Drawer>
    </>
  );
}

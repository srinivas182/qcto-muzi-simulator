import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CircleCheck, CircleHelp } from 'lucide-react';
import type { LogbookEntryOut } from '@simuwork/core';
import { useI18n } from '../lib/i18n';
import { Badge, Button, Card, cx, inputClass, Skeleton } from './ui';
import { intlLocale } from '@simuwork/core';

export type MentorDay = LogbookEntryOut & { learner: string; employer: string; outcome_labels: string[] };
type Choice = { action: 'confirm' | 'query'; note: string };
type Decision = { id: string; action: 'confirm' | 'query'; note: string | null };

/** The days a mentor confirms or queries (Sprint 5.3b), the same for link mentors and mentor accounts. */
export function MentorDayList({ queryKey, load, send, showLearner = false }: {
  queryKey: unknown[]; load: () => Promise<MentorDay[]>; send: (d: Decision[]) => Promise<{ confirmed: number; queried: number }>; showLearner?: boolean;
}) {
  const { t, locale } = useI18n();
  const qc = useQueryClient();
  const q = useQuery({ queryKey, retry: false, queryFn: load });
  const [choice, setChoice] = useState<Record<string, Choice>>({});
  const [done, setDone] = useState<string | null>(null);
  const save = useMutation({
    mutationFn: () => send(Object.entries(choice).map(([id, c]) => ({ id, action: c.action, note: c.note || null }))),
    onSuccess: (r) => { setChoice({}); setDone(t('as.mt.done', { c: r.confirmed, q: r.queried })); void qc.invalidateQueries({ queryKey }); },
  });
  const days = q.data;
  if (!days) return <Skeleton className="h-48" />;
  const waiting = days.filter((d) => d.status === 'submitted');
  const pick = (id: string, c: Choice | null) => setChoice((x) => { const n = { ...x }; if (c) n[id] = c; else delete n[id]; return n; });
  const ready = Object.keys(choice).length > 0 && Object.values(choice).every((c) => c.action === 'confirm' || c.note.trim() !== '');
  const date = (d: string) => new Date(`${d}T12:00:00`).toLocaleDateString(intlLocale(locale), { weekday: 'long', day: 'numeric', month: 'long' });
  return (
    <div className="space-y-3">
      {done && <p role="status" className="rounded-xl bg-[#E6F4F0] px-4 py-3 text-[14px] font-medium text-[#0E7C66]">{done}</p>}
      {waiting.length === 0 ? <Card className="p-6 text-center text-[14px] text-muted">{t('as.mt.none')}</Card> : (
        <>
          <div className="flex items-center justify-between"><p className="text-[14px] font-semibold text-ink">{t('as.mt.waiting', { n: waiting.length })}</p>
            <button type="button" className="text-[13px] font-semibold text-brand" onClick={() => setChoice(Object.fromEntries(waiting.map((d) => [d.id, { action: 'confirm', note: '' } as Choice])))}>{t('as.mt.confirmAll')}</button></div>
          {waiting.map((d) => {
            const c = choice[d.id];
            return (
              <Card key={d.id} className="space-y-2 p-4">
                {showLearner && <p className="text-[12px] font-bold uppercase tracking-wide text-muted">{d.learner} · {d.employer}</p>}
                <p className="font-semibold text-ink">{date(d.day)} · {t('as.lb.hours', { n: d.hours })}</p>
                {d.outcome_labels.length > 0 && <ul className="list-disc pl-5 text-[13px] text-ink">{d.outcome_labels.map((l) => <li key={l}>{l}</li>)}</ul>}
                {d.note && <p className="text-[13px] text-muted">“{d.note}”</p>}
                <div role="radiogroup" aria-label={date(d.day)} className="flex gap-2">
                  <button type="button" role="radio" aria-checked={c?.action === 'confirm'} onClick={() => pick(d.id, c?.action === 'confirm' ? null : { action: 'confirm', note: '' })}
                    className={cx('flex h-10 flex-1 items-center justify-center gap-1.5 rounded-xl border text-[14px] font-semibold', c?.action === 'confirm' ? 'border-[#0E7C66] bg-[#E6F4F0] text-[#0E7C66]' : 'border-line text-ink')}><CircleCheck className="size-4" />{t('as.mt.confirm')}</button>
                  <button type="button" role="radio" aria-checked={c?.action === 'query'} onClick={() => pick(d.id, c?.action === 'query' ? null : { action: 'query', note: '' })}
                    className={cx('flex h-10 flex-1 items-center justify-center gap-1.5 rounded-xl border text-[14px] font-semibold', c?.action === 'query' ? 'border-[#B26B00] bg-[#FDF4E1] text-[#8A5A00]' : 'border-line text-ink')}><CircleHelp className="size-4" />{t('as.mt.ask')}</button>
                </div>
                {c?.action === 'query' && <input className={inputClass} aria-label={t('as.mt.askWhat')} placeholder={t('as.mt.askWhat')} maxLength={300} value={c.note} onChange={(e) => pick(d.id, { action: 'query', note: e.target.value })} />}
              </Card>
            );
          })}
          <Button className="w-full" size="lg" disabled={!ready} loading={save.isPending} onClick={() => save.mutate()}>{t('as.mt.send', { n: Object.keys(choice).length })}</Button>
        </>
      )}
      {days.some((d) => d.status === 'confirmed') && <p className="flex items-center gap-1.5 text-[13px] text-muted"><Badge tone="success">{t('as.lb.confirmed')}</Badge>{t('as.mt.recent', { n: days.filter((d) => d.status === 'confirmed').length })}</p>}
    </div>
  );
}

import { useState } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { Button, Card, cx, inputClass, useToast } from '../ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Day = { id: string; day: string; hours: number; note: string | null; status: string; confirmed_name: string | null };
type Answer = { answer: string; points: string[]; replaced: number };
type Pane = 'learner' | 'mentor' | 'ask';

const errorOf = (e: unknown, fallback: string) => (e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : fallback);

/**
 * U7-4c: beside the decision, the assessor can send work back (to the learner for more evidence, or to the mentor to
 * check days again) and ask the AI desk about the evidence. Names and numbers are replaced before the AI sees
 * anything, and the AI explains; it never decides.
 */
export default function AssessorDesk({ enrolmentId, taskId, canSignOff }: { enrolmentId: string; taskId: string; canSignOff: boolean }) {
  const { t } = useI18n();
  const toast = useToast();
  const [pane, setPane] = useState<Pane | null>(null);
  const [note, setNote] = useState('');
  const [picked, setPicked] = useState<string[]>([]);
  const [question, setQuestion] = useState('');
  const [answer, setAnswer] = useState<Answer | null>(null);
  const [error, setError] = useState<string | null>(null);
  const base = `/assess/enrolments/${enrolmentId}`;
  const daysQ = useQuery({ queryKey: ['send-back-days', enrolmentId], queryFn: async () => api<{ data: Day[]; elsewhere?: string[] }>(`${base}/send-back`), enabled: pane === 'mentor' });
  const days = { data: daysQ.data?.data, refetch: daysQ.refetch };
  // Varad, 31 Dec 2026: workplace days belong to one programme; say where this learner's days are.
  const elsewhere = daysQ.data?.elsewhere ?? [];
  const send = useMutation({
    mutationFn: (to: 'learner' | 'mentor') => api(`${base}/send-back`, { method: 'POST', body: to === 'learner' ? { to, note, task_id: taskId } : { to, note, entry_ids: picked } }),
    onSuccess: (_r, to) => { toast(t(to === 'learner' ? 'ad.sentLearner' : 'ad.sentMentor')); setNote(''); setPicked([]); setPane(null); void days.refetch(); },
    onError: (e) => setError(errorOf(e, t('common.error'))),
  });
  const ask = useMutation({
    mutationFn: async () => (await api<{ data: Answer }>(`${base}/ask`, { method: 'POST', body: { question } })).data,
    onSuccess: (a) => setAnswer(a),
    onError: (e) => setError(errorOf(e, t('common.error'))),
  });
  const open = (p: Pane) => { setPane(pane === p ? null : p); setError(null); };
  const panes: Pane[] = canSignOff ? ['learner', 'mentor', 'ask'] : ['ask'];

  return (
    <Card id="send-back" className="p-5">
      <h2 className="text-[15px] font-semibold text-ink">{t('ad.title')}</h2>
      <div className="mt-2 flex flex-wrap gap-2" role="group" aria-label={t('ad.title')}>
        {panes.map((p) => (
          <button key={p} type="button" aria-expanded={pane === p} onClick={() => open(p)}
            className={cx('h-9 rounded-xl border px-3 text-[13px] font-semibold', pane === p ? 'border-brand bg-brand/10 text-brand' : 'border-line text-ink')}>{t(`ad.${p}`)}</button>
        ))}
      </div>
      {(pane === 'learner' || pane === 'mentor') && (
        <div className="mt-3 space-y-2">
          {pane === 'mentor' && (
            <fieldset>
              <legend className="text-[13px] font-semibold text-ink">{t('ad.pickDays')}</legend>
              {days.data?.length === 0 && <p className="text-[13px] text-muted">{t('ad.noDays')}</p>}
              {days.data?.length === 0 && elsewhere.length > 0 && <p className="text-[13px] font-medium text-ink">{t('ad.daysElsewhere', { programmes: elsewhere.join(', ') })}</p>}
              <ul className="mt-1 max-h-56 space-y-1 overflow-y-auto">
                {(days.data ?? []).map((d) => (
                  <li key={d.id}><label className="flex items-start gap-2 text-[13px] text-ink">
                    <input type="checkbox" className="mt-0.5 size-4" checked={picked.includes(d.id)} onChange={() => setPicked(picked.includes(d.id) ? picked.filter((x) => x !== d.id) : [...picked, d.id])} />
                    <span><b>{d.day}</b> · {t('ad.hours', { n: d.hours })}{d.note ? ` · ${d.note}` : ''}</span>
                  </label></li>
                ))}
              </ul>
            </fieldset>
          )}
          <label className="block">
            <span className="text-[13px] font-semibold text-ink">{t(pane === 'learner' ? 'ad.needLearner' : 'ad.needMentor')}</span>
            <textarea className={cx(inputClass, 'mt-1 min-h-20 py-2')} maxLength={1000} value={note} onChange={(e) => setNote(e.target.value)} />
          </label>
          {/* Varad, 30 Dec 2026: when Send back cannot be used yet, say why. */}
          {(() => {
            const why = pane === 'mentor' && days.data?.length === 0 ? t('ad.whyNoDays')
              : pane === 'mentor' && picked.length === 0 ? t('ad.whyPick')
              : note.trim().length < 5 ? t('ad.whyNote') : null;
            return (
              <div className="flex flex-wrap items-center gap-3">
                <Button disabled={why !== null} aria-describedby={why ? 'ad-why' : undefined} loading={send.isPending} onClick={() => { setError(null); send.mutate(pane); }}>{t('ad.send')}</Button>
                {why && <p id="ad-why" className="text-[13px] text-muted">{why}</p>}
              </div>
            );
          })()}
        </div>
      )}
      {pane === 'ask' && (
        <div className="mt-3 space-y-2">
          <p className="text-[12px] text-muted">{t('ad.askLead')}</p>
          <label className="block">
            <span className="text-[13px] font-semibold text-ink">{t('ad.question')}</span>
            <textarea className={cx(inputClass, 'mt-1 min-h-16 py-2')} maxLength={500} value={question} onChange={(e) => setQuestion(e.target.value)} />
          </label>
          <Button disabled={question.trim().length < 5} loading={ask.isPending} onClick={() => { setError(null); setAnswer(null); ask.mutate(); }}>{t('ad.askButton')}</Button>
          {answer && (
            <div role="status" className="rounded-xl bg-surface-2 p-3 text-[14px] text-ink">
              <p>{answer.answer}</p>
              {answer.points.length > 0 && <ul className="mt-2 list-disc pl-5 text-[13px] text-muted">{answer.points.map((p) => <li key={p}>{p}</li>)}</ul>}
              <p className="mt-2 text-[12px] font-semibold text-muted">{t('ad.youDecide')}</p>
            </div>
          )}
        </div>
      )}
      {error && <p role="alert" className="mt-2 text-[13px] text-[#C92A2F]">{error}</p>}
    </Card>
  );
}

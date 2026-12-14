/**
 * P2a-2 review mode: a teammate's pull request, reviewed step by step. Predict the output before running, run the
 * branch, mark the faulty lines on the diff, approve or request changes, and write the review comment (for the
 * assessor). Each step is one scored "type" step; the right answers are only in the steps, never shown.
 */
import { useMemo, useState } from 'react';
import { CheckCircle2, GitPullRequest, MessageSquareText, ThumbsUp, Wrench } from 'lucide-react';
import type { ScenarioStep, WorkbenchReview } from '@simuwork/core';
import { Button, cx } from '../../components/ui';
import { useI18n } from '../../lib/i18n';
import { diffLines } from './diff';

/** The diff of the pull request; in the "lines" step the learner taps line numbers to mark them. */
export function ReviewDiff({ review, after, marking, marked, onMark }: {
  review: WorkbenchReview; after: string; marking: boolean; marked: Set<number>; onMark: (line: number) => void;
}) {
  const { t } = useI18n();
  const rows = useMemo(() => diffLines(review.before, after), [review.before, after]);
  return (
    <div className="min-h-0 flex-1 overflow-auto py-2 font-mono text-[13.5px] leading-[1.65]" aria-label={t('code.review.diff')}>
      {rows.map((r, i) => {
        const on = r.line !== null && marked.has(r.line);
        return (
          <div key={i} className={cx('grid grid-cols-[3rem_1.25rem_1fr] whitespace-pre',
            r.kind === 'add' && 'bg-[rgb(60_220_150/0.12)]', r.kind === 'del' && 'bg-[rgb(255_90_110/0.13)] text-[#c3c8e8]/80', on && 'outline outline-2 -outline-offset-2 outline-[#ffb86b]')}>
            {r.line !== null && marking ? (
              <button type="button" aria-pressed={on} aria-label={t('code.review.markLine', { line: r.line })} onClick={() => onMark(r.line!)}
                className={cx('pr-2 text-right tabular-nums underline-offset-2 hover:underline', on ? 'font-bold text-[#ffb86b]' : 'text-[#7d84ad]')}>{r.line}</button>
            ) : <span className="pr-2 text-right tabular-nums text-[#4b527e]">{r.line ?? ''}</span>}
            <span className={r.kind === 'add' ? 'text-[#3cdc96]' : r.kind === 'del' ? 'text-[#ff8fa3]' : 'text-[#4b527e]'}>{r.kind === 'add' ? '+' : r.kind === 'del' ? '−' : ''}</span>
            <span className="pr-4 text-[#e6e8f5]">{r.text}</span>
          </div>
        );
      })}
    </div>
  );
}

/** The step the learner is on, as one card: predict, mark, decide, comment. */
export function ReviewSteps({ review, step, marked, onType, onRun, ran }: {
  review: WorkbenchReview; step: ScenarioStep; marked: Set<number>; onType: (object: string, text: string) => void; onRun: () => void; ran: boolean;
}) {
  const { t } = useI18n();
  const target = step.type === 'type' ? step.target : '';
  const [choice, setChoice] = useState<number | null>(null);
  const [why, setWhy] = useState('');
  const order = ['predict', 'lines', 'decision', 'why'];
  const at = order.indexOf(target);
  const done = (i: number) => at > i;
  const head = (i: number, label: string) => (
    <p className="flex items-center gap-2 text-[14px] font-bold text-ink">
      {done(i) ? <CheckCircle2 className="size-5 text-[#0B7A5C]" /> : <span className={cx('grid size-5 place-items-center rounded-full text-[11px] font-bold text-white', at === i ? 'bg-brand' : 'bg-[#c7cadb]')}>{i + 1}</span>}
      {label}
    </p>
  );

  return (
    <div className="space-y-4 p-4">
      <div className="rounded-xl border border-line bg-surface-2 p-3">
        <p className="flex items-center gap-2 text-[14px] font-bold text-ink"><GitPullRequest className="size-4 text-[#7e22ce]" />{review.title}</p>
        <p className="mt-1 text-[12.5px] text-muted">{t('code.review.by', { author: review.author, branch: review.branch })}</p>
        {review.description && <p className="mt-2 text-[13.5px] leading-relaxed text-ink">{review.description}</p>}
      </div>

      <div>
        {head(0, t('code.review.predictTitle'))}
        {at === 0 && (
          <div className="mt-2 space-y-2">
            <p className="text-[14px] text-ink">{review.predict.question}</p>
            <div role="radiogroup" className="space-y-1.5">
              {review.predict.options.map((o, i) => (
                <button key={o} type="button" role="radio" aria-checked={choice === i} onClick={() => setChoice(i)}
                  className={cx('flex w-full items-center gap-2.5 rounded-xl border-[1.5px] px-3 py-2 text-left font-mono text-[14px]', choice === i ? 'border-brand bg-brand-soft' : 'border-line bg-surface')}>
                  <span className={cx('size-4 shrink-0 rounded-full border-2', choice === i ? 'border-[5px] border-brand' : 'border-[#c7cadb]')} />{o}
                </button>
              ))}
            </div>
            <Button disabled={choice === null} onClick={() => choice !== null && onType('predict', String(choice))}>{t('code.review.lock')}</Button>
          </div>
        )}
      </div>

      <div>
        {head(1, t('code.review.linesTitle'))}
        {at === 1 && (
          <div className="mt-2 space-y-2">
            <p className="text-[13.5px] text-muted">{t('code.review.linesLead')}</p>
            {!ran && <Button variant="secondary" onClick={onRun}>{t('code.review.runBranch')}</Button>}
            <Button disabled={marked.size === 0} onClick={() => onType('lines', [...marked].sort((a, b) => a - b).join(','))}>{t('code.review.linesSend', { n: marked.size })}</Button>
          </div>
        )}
      </div>

      <div>
        {head(2, t('code.review.decideTitle'))}
        {at === 2 && (
          <div className="mt-2 flex flex-wrap gap-2">
            <Button variant="secondary" icon={<ThumbsUp className="size-4" />} onClick={() => onType('decision', 'approve')}>{t('code.review.approve')}</Button>
            <Button icon={<Wrench className="size-4" />} onClick={() => onType('decision', 'request')}>{t('code.review.request')}</Button>
          </div>
        )}
      </div>

      <div>
        {head(3, t('code.review.whyTitle'))}
        {at === 3 && (
          <form className="mt-2 space-y-2" onSubmit={(e) => { e.preventDefault(); onType('why', why); }}>
            <label className="block text-[13.5px] text-ink">{t('code.review.whyLead')}
              <textarea data-obj="why" value={why} onChange={(e) => setWhy(e.target.value)} placeholder={t('code.review.whyPlaceholder')} className="mt-1.5 block min-h-24 w-full rounded-xl border-[1.5px] border-line bg-surface px-3 py-2 text-[14px] text-ink outline-none focus:border-brand" />
            </label>
            <Button type="submit" icon={<MessageSquareText className="size-4" />} disabled={why.trim().length < 15}>{t('code.review.whySend')}</Button>
          </form>
        )}
      </div>
    </div>
  );
}

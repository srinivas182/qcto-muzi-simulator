import { useState } from 'react';
import { Link } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, MessageSquareWarning, RotateCcw, ShieldAlert, ThumbsUp, Wrench } from 'lucide-react';
import { Badge, Button, Card, cx, EmptyState, PageHeader, Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';

type Verdict = 'right' | 'change' | 'wrong';
type Item = {
  id: string; step: string; verdict: Verdict; body: string | null; quote: string | null; created_at: string; resolved_at: string | null; resolved_by: string | null;
  academy: string | null; programme: string | null; programme_code: string | null; activity: { id: string; title: string; kind: 'lesson' | 'scenario' } | null; author: string | null;
};
type Inbox = { counts: { open: number; right: number; change: number; wrong: number }; items: Item[] };
const ICON: Record<Verdict, typeof ThumbsUp> = { right: ThumbsUp, change: Wrench, wrong: ShieldAlert };
const TONE: Record<Verdict, 'success' | 'warning' | 'danger'> = { right: 'success', change: 'warning', wrong: 'danger' };

/** Where HQ fixes it: the lesson or scenario studio of the activity the feedback is about. */
const studio = (i: Item) => (i.activity && i.programme_code ? `/hq/programmes/${i.programme_code}/${i.activity.kind === 'lesson' ? 'lessons' : 'scenarios'}/${i.activity.id}` : null);

/**
 * HQ → Tester feedback (U2-3b, Srini 15 Dec 2026): content is live; Muzi's trainers and experts test it as learners and
 * mark steps "Looks right", "Needs a change" or "Wrong or unsafe". Wrong first, then changes; HQ fixes in place and
 * marks each one done.
 */
export default function FeedbackInbox() {
  const { t, locale } = useI18n();
  const qc = useQueryClient();
  const [done, setDone] = useState(false);
  const q = useQuery({ queryKey: ['hq-feedback', done], queryFn: () => api<{ data: Inbox }>(`/platform/feedback${done ? '?resolved=1' : ''}`) });
  const resolve = useMutation({
    mutationFn: ({ id, resolved }: { id: string; resolved: boolean }) => api(`/platform/feedback/${id}`, { method: 'PATCH', body: { resolved } }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['hq-feedback'] }),
  });
  const c = q.data?.data.counts;
  const stepName = (step: string) => {
    const kind = step.split(':')[0];
    return kind === 'lesson' || kind === 'guided' || kind === 'practice' || kind === 'job' || kind === 'quiz' ? t(`rq.fb.step.${kind}`) : null;
  };
  return (
    <div className="sw-in">
      <PageHeader title={t('rq.fb.title')} lead={t('rq.fb.lead')} />
      <div className="mb-4 flex flex-wrap items-center gap-2">
        <div role="radiogroup" aria-label={t('rq.fb.show')} className="flex gap-1.5">
          {[false, true].map((d) => (
            <button key={String(d)} type="button" role="radio" aria-checked={done === d} onClick={() => setDone(d)}
              className={cx('rounded-full px-3 py-1 text-[13px] font-semibold', done === d ? 'bg-brand-soft text-brand' : 'bg-surface-2 text-muted hover:text-ink')}>{t(d ? 'rq.fb.done' : 'rq.fb.open')}</button>
          ))}
        </div>
        {c && !done && <span className="ml-auto flex gap-2 text-[13px]"><Badge tone="danger">{t('rq.fb.n.wrong', { n: c.wrong })}</Badge><Badge tone="warning">{t('rq.fb.n.change', { n: c.change })}</Badge><Badge tone="success">{t('rq.fb.n.right', { n: c.right })}</Badge></span>}
      </div>
      {!q.data ? <Skeleton className="h-64 rounded-2xl" /> : q.data.data.items.length === 0 ? (
        <Card><EmptyState icon={<MessageSquareWarning className="size-6" />} title={t(done ? 'rq.fb.emptyDone' : 'rq.fb.empty')} body={t('rq.fb.emptyBody')} /></Card>
      ) : (
        <Card className="p-0">
          <ul>
            {q.data.data.items.map((i) => {
              const Icon = ICON[i.verdict];
              const to = studio(i);
              return (
                <li key={i.id} className="border-t border-line px-5 py-4 first:border-t-0">
                  <div className="flex flex-wrap items-start gap-3">
                    <Badge tone={TONE[i.verdict]}><Icon className="size-3" />{t(`cp.fb.${i.verdict}`)}</Badge>
                    <div className="min-w-0 flex-1">
                      <p className="font-semibold text-ink">{i.activity?.title ?? i.step}</p>
                      <p className="text-[13px] text-muted">{[i.programme, stepName(i.step), i.academy, i.author].filter(Boolean).join(' · ')} · {new Date(i.created_at).toLocaleString(intlLocale(locale))}</p>
                      {i.quote && <p className="mt-2 border-l-[3px] border-[#F59E0B] pl-3 text-[13px] italic text-ink">“{i.quote}”</p>}
                      {i.body && <p className="mt-2 whitespace-pre-line text-[14px] text-ink">{i.body}</p>}
                      {i.resolved_at && <p className="mt-2 text-[12px] text-muted">{t('rq.fb.resolvedBy', { name: i.resolved_by ?? '—' })}</p>}
                    </div>
                    <div className="flex shrink-0 gap-2">
                      {to && <Link to={to} className="inline-flex h-9 items-center rounded-lg border-[1.5px] border-line px-3 text-[13px] font-semibold text-ink hover:border-brand">{t('rq.fb.fix')}</Link>}
                      <Button size="sm" variant={i.resolved_at ? 'secondary' : 'primary'} icon={i.resolved_at ? <RotateCcw className="size-4" /> : <Check className="size-4" />}
                        loading={resolve.isPending && resolve.variables?.id === i.id} onClick={() => resolve.mutate({ id: i.id, resolved: !i.resolved_at })}>
                        {t(i.resolved_at ? 'rq.fb.reopen' : 'rq.fb.markDone')}
                      </Button>
                    </div>
                  </div>
                </li>
              );
            })}
          </ul>
        </Card>
      )}
    </div>
  );
}

import { useEffect, useState } from 'react';
import { useParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Loader2 } from 'lucide-react';
import { Button, Card, Skeleton, useToast, cx } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Letter = 'a' | 'b';
type Topic = { id: string; title: string; a: string | null; b: string | null; choice: Letter | null; comment: string | null };

/**
 * Public (A3): the prospect's blind presenter trial, opened from HQ's link. Each topic shows video A and video B
 * (the services in random order, never named); the prospect picks one and may say why.
 */
export default function PresenterTrialReview() {
  const { token = '' } = useParams();
  const { t, needStaff } = useI18n();
  useEffect(() => {
    needStaff(); // this page's text is in the staff/QA language parts
    const m = document.createElement('meta');
    m.name = 'robots';
    m.content = 'noindex';
    document.head.appendChild(m);
    return () => m.remove();
  }, [needStaff]);
  const q = useQuery({
    queryKey: ['presenter-trial', token], retry: false,
    queryFn: async () => (await api<{ data: { topics: Topic[] } }>(`/presenter-trial/${token}`)).data.topics,
    refetchInterval: (query) => (query.state.data?.some((x) => !x.a || !x.b) ? 30_000 : false),
  });
  const topics = q.data ?? [];
  const chosen = topics.filter((x) => x.choice).length;
  return (
    <main className="mx-auto w-full max-w-4xl flex-1 px-4 py-10">
      {q.isError ? <Card className="p-8 text-center text-[15px] text-muted">{t('ptr.gone')}</Card> : !q.data ? <Skeleton className="h-96 rounded-2xl" /> : (
        <>
          <h1 className="text-[26px] font-bold tracking-tight text-ink">{t('ptr.title')}</h1>
          <p className="mt-1 max-w-prose text-[15px] text-muted">{t('ptr.lead')}</p>
          <p className="mt-3 text-[13px] font-semibold text-ink">{t('ptr.done', { n: chosen, total: topics.length })}</p>
          <div className="mt-6 grid gap-6">{topics.map((x) => <TopicCard key={x.id} token={token} topic={x} />)}</div>
        </>
      )}
    </main>
  );
}

function TopicCard({ token, topic }: { token: string; topic: Topic }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [comment, setComment] = useState(topic.comment ?? '');
  const choose = useMutation({
    mutationFn: (choice: Letter) => api<{ data: { topics: Topic[] } }>(`/presenter-trial/${token}/${topic.id}`, { method: 'POST', body: { choice, comment: comment.trim() || null } }),
    onSuccess: (r) => { qc.setQueryData(['presenter-trial', token], r.data.topics); toast(t('ptr.saved')); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const ready = !!topic.a && !!topic.b;
  return (
    <Card className="p-5">
      <h2 className="text-[18px] font-bold text-ink">{topic.title}</h2>
      {!ready ? (
        <p className="mt-3 flex items-center gap-2 text-[14px] text-muted"><Loader2 className="size-4 animate-spin" />{t('ptr.wait')}</p>
      ) : (
        <>
          <div className="mt-4 grid gap-4 sm:grid-cols-2">
            {(['a', 'b'] as const).map((l) => (
              <div key={l} className={cx('rounded-xl border-[1.5px] p-3', topic.choice === l ? 'border-[#0B7A5C] bg-[#E6F6F1]/40' : 'border-line')}>
                <p className="mb-2 text-center text-[15px] font-bold text-ink">{l.toUpperCase()}</p>
                <video src={topic[l] ?? undefined} controls preload="metadata" playsInline className="mx-auto aspect-[9/16] max-h-[420px] rounded-lg bg-black" />
                <Button className="mt-3 w-full" variant={topic.choice === l ? 'primary' : 'secondary'} loading={choose.isPending && choose.variables === l}
                  icon={topic.choice === l ? <CheckCircle2 className="size-4" /> : undefined} onClick={() => choose.mutate(l)}>
                  {t('ptr.prefer', { x: l.toUpperCase() })}
                </Button>
              </div>
            ))}
          </div>
          <label className="mt-4 grid gap-1 text-[13px] font-semibold text-ink">{t('ptr.comment')}
            <textarea rows={2} maxLength={1000} value={comment} onChange={(e) => setComment(e.target.value)}
              className="rounded-lg border-[1.5px] border-line bg-surface px-3 py-2 text-[14px] font-normal text-ink focus:border-brand focus:outline-none" />
          </label>
        </>
      )}
    </Card>
  );
}

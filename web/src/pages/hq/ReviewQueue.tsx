import { useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, ListChecks, MessageSquare, RotateCcw, Sparkles } from 'lucide-react';
import { Badge, Button, Card, cx, EmptyState, PageHeader, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';

type Item = { type: 'activity' | 'task'; kind: string; id: string; code: string; title: string; programme: { code: string; title: string }; ai: boolean; open_comments: number; updated_at: string | null };
type Comment = { id: string; ref: string | null; body: string; author: string; at: string; resolved: boolean; resolved_by: string | null };

const studio = (i: Item) => `/hq/programmes/${i.programme.code}/${i.type === 'task' ? 'assessment' : i.kind === 'lesson' ? 'lessons' : 'scenarios'}/${i.id}`;

/**
 * HQ → Review queue (Sprint 6.4c): everything waiting for an SME's sign-off, across programmes, AI drafts first.
 * SMEs and authors talk in a comment thread per item; sign-off stays in the studio, next to the content.
 */
export default function ReviewQueue() {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['review-queue'], queryFn: () => api<{ data: Item[] }>('/platform/review-queue') });
  const [open, setOpen] = useState<string | null>(null);
  return (
    <div className="sw-in">
      <PageHeader title={t('rq.title')} lead={t('rq.lead')} />
      {!q.data ? <Skeleton className="h-64 rounded-2xl" /> : q.data.data.length === 0 ? (
        <Card><EmptyState icon={<ListChecks className="size-6" />} title={t('rq.empty')} body={t('rq.emptyBody')} /></Card>
      ) : (
        <Card className="p-0">
          <ul>
            {q.data.data.map((i) => (
              <li key={i.id} className="border-t border-line first:border-t-0">
                <div className="flex flex-wrap items-center gap-3 px-5 py-3">
                  <span className="min-w-0 flex-1">
                    <span className="flex flex-wrap items-center gap-2">
                      <span className="font-mono text-[12px] font-semibold text-ink">{i.code}</span>
                      <span className="font-semibold text-ink">{i.title}</span>
                      {i.ai && <Badge tone="warning"><Sparkles className="size-3" />{t('rq.ai')}</Badge>}
                    </span>
                    <span className="text-[13px] text-muted">{i.programme.title} · {t(`rq.k.${i.type === 'task' ? 'task' : i.kind === 'lesson' ? 'lesson' : 'scenario'}`)}</span>
                  </span>
                  <Button size="sm" variant="ghost" icon={<MessageSquare className="size-4" />} aria-expanded={open === i.id} onClick={() => setOpen(open === i.id ? null : i.id)}>
                    {t('rq.comments', { n: i.open_comments })}
                  </Button>
                  <Link to={studio(i)} className="inline-flex h-9 items-center rounded-lg bg-brand px-3 text-[13px] font-semibold text-white hover:opacity-90">{t('rq.open')}</Link>
                </div>
                {open === i.id && <Thread item={i} />}
              </li>
            ))}
          </ul>
        </Card>
      )}
    </div>
  );
}

function Thread({ item }: { item: Item }) {
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const key = ['content-comments', item.type, item.id];
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: Comment[] }>(`/platform/content-comments/${item.type}/${item.id}`) });
  const [body, setBody] = useState('');
  const [ref, setRef] = useState('');
  const refresh = () => { void qc.invalidateQueries({ queryKey: key }); void qc.invalidateQueries({ queryKey: ['review-queue'] }); };
  const add = useMutation({
    mutationFn: () => api('/platform/content-comments', { method: 'POST', body: { subject_type: item.type, subject_id: item.id, ref: ref.trim() || null, body } }),
    onSuccess: () => { setBody(''); setRef(''); refresh(); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const resolve = useMutation({
    mutationFn: (c: Comment) => api(`/platform/content-comments/${c.id}`, { method: 'PATCH', body: { resolved: !c.resolved } }),
    onSuccess: refresh,
  });
  const submit = (e: FormEvent) => { e.preventDefault(); if (body.trim().length >= 2) add.mutate(); };
  return (
    <div className="border-t border-line bg-surface-2 px-5 py-4">
      {q.data?.data.length === 0 && <p className="mb-3 text-[13px] text-muted">{t('rq.noComments')}</p>}
      <ul className="mb-3 space-y-2">
        {q.data?.data.map((c) => (
          <li key={c.id} className={cx('rounded-xl bg-surface p-3 text-[14px]', c.resolved && 'opacity-60')}>
            <p className="flex flex-wrap items-center gap-2 text-[12px] text-muted">
              <span className="font-semibold text-ink">{c.author}</span>{new Date(c.at).toLocaleDateString(intlLocale(locale))}
              {c.ref && <span className="rounded bg-surface-2 px-1.5 font-mono">{c.ref}</span>}
              {c.resolved && <span>{t('rq.resolvedBy', { name: c.resolved_by ?? '' })}</span>}
            </p>
            <p className={cx('mt-1 text-ink', c.resolved && 'line-through')}>{c.body}</p>
            <Button size="sm" variant="ghost" className="mt-1" icon={c.resolved ? <RotateCcw className="size-4" /> : <Check className="size-4" />} onClick={() => resolve.mutate(c)}>{t(c.resolved ? 'rq.reopen' : 'rq.resolve')}</Button>
          </li>
        ))}
      </ul>
      <form onSubmit={submit} className="space-y-2">
        <label htmlFor={`c-${item.id}`} className="text-[13px] font-semibold text-ink">{t('rq.add')}</label>
        <textarea id={`c-${item.id}`} rows={2} maxLength={2000} value={body} onChange={(e) => setBody(e.target.value)} className="w-full rounded-xl border-[1.5px] border-line bg-surface px-3 py-2 text-[14px] text-ink focus:border-brand focus:outline-none" />
        <div className="flex flex-wrap items-center gap-2">
          <input aria-label={t('rq.ref')} placeholder={t('rq.ref')} value={ref} maxLength={40} onChange={(e) => setRef(e.target.value)} className="h-9 w-44 rounded-lg border border-line bg-surface px-2 font-mono text-[13px] text-ink" />
          <Button type="submit" size="sm" loading={add.isPending} disabled={body.trim().length < 2}>{t('rq.post')}</Button>
        </div>
      </form>
    </div>
  );
}

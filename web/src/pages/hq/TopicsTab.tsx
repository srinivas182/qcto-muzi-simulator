import { useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { BookOpen, Box, ClipboardCheck, Eye, MessageSquareWarning, Sparkles, Video } from 'lucide-react';
import { Badge, Button, Card, cx, Drawer, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Status = 'ready' | 'partly' | 'missing';
interface Item { id: string; code: string; title: string; status: string }
interface Topic {
  number: number; title: string; status: Status; questions: number;
  outcomes: { code: string; statement: string }[];
  lessons: (Item & { video: boolean; questions: number })[];
  simulators: (Item & { level: string; family: string })[];
  feedback: { open: number; wrong: number };
}
interface Estimate { counts: Record<string, number>; make: { lessons: number; jobs: number; questions: number; repairs: number; quizzes?: number; quiz_questions?: number; pools?: number; pool_jobs?: number; }; estimate: { items: number; zar: number }; month: { left: number | null }; ai: boolean }

const TONE: Record<Status, 'success' | 'warning' | 'danger'> = { ready: 'success', partly: 'warning', missing: 'danger' };

/**
 * U4-2 (Srini, 15 Dec 2026: "HQ too hard"): the programme on one page as topic cards. Each card says what the topic
 * has and what it needs; the topic editor opens beside it with the outcomes, lessons (and their videos), simulators,
 * quiz questions and tester feedback, each one click from its studio, and "Generate what's missing" for that topic.
 */
export function TopicsTab({ code, canAuthor }: { code: string; canAuthor: boolean }) {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['hq-topics', code], queryFn: async () => (await api<{ data: { version: number | null; topics: Topic[] } }>(`/platform/programmes/${code}/topics`)).data });
  // U5-3: a square on the Programmes page opens its topic here (?topic=n).
  const [params] = useSearchParams();
  const [open, setOpen] = useState<number | null>(() => { const n = Number(params.get('topic')); return Number.isInteger(n) && n > 0 ? n : null; });
  const d = q.data;
  if (!d) return <Skeleton className="h-72 rounded-2xl" />;
  if (d.version === null) return <Card className="p-6 text-[14px] text-muted">{t('tpx.noVersion')}</Card>;
  const topic = d.topics.find((x) => x.number === open) ?? null;
  return (
    <>
      <p className="mb-3 text-[14px] text-muted">{t('tpx.lead')}</p>
      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        {d.topics.map((x) => (
          <button key={x.number} type="button" onClick={() => setOpen(x.number)} className="rounded-2xl border border-line bg-surface p-4 text-left transition hover:border-brand hover:shadow-sm">
            <span className="flex items-start gap-2">
              <span className="grid size-8 shrink-0 place-items-center rounded-lg bg-brand-soft text-[13px] font-bold text-brand">{x.number}</span>
              <span className="min-w-0 flex-1 text-[14px] font-bold leading-snug text-ink">{x.title}</span>
              <Badge tone={TONE[x.status]}>{t(`rd.st.${x.status}`)}</Badge>
            </span>
            <span className="mt-3 flex flex-wrap gap-x-3 gap-y-1 text-[12px] text-muted">
              <span className="inline-flex items-center gap-1"><BookOpen className="size-3.5" />{t('tpx.lessons', { n: x.lessons.length })}</span>
              <span className="inline-flex items-center gap-1"><Box className="size-3.5" />{t('tpx.sims', { n: x.simulators.length })}</span>
              <span className="inline-flex items-center gap-1"><ClipboardCheck className="size-3.5" />{t('tpx.questions', { n: x.questions })}</span>
              {x.feedback.open > 0 && <span className={cx('inline-flex items-center gap-1 font-semibold', x.feedback.wrong > 0 ? 'text-[#B42318]' : 'text-[#B45309]')}><MessageSquareWarning className="size-3.5" />{t('tpx.feedback', { n: x.feedback.open })}</span>}
            </span>
          </button>
        ))}
      </div>
      {topic && <TopicDrawer code={code} topic={topic} canAuthor={canAuthor} onClose={() => setOpen(null)} />}
    </>
  );
}

function TopicDrawer({ code, topic, canAuthor, onClose }: { code: string; topic: Topic; canAuthor: boolean; onClose: () => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const outcomes = topic.outcomes.map((o) => o.code);
  const query = `kinds[]=lesson&kinds[]=simulator&kinds[]=assessment&${outcomes.map((c) => `outcomes[]=${encodeURIComponent(c)}`).join('&')}`;
  const est = useQuery({ queryKey: ['hq-topic-estimate', code, topic.number], enabled: canAuthor && outcomes.length > 0,
    queryFn: async () => (await api<{ data: Estimate }>(`/platform/programmes/${code}/build/estimate?${query}`)).data });
  const generate = useMutation({
    mutationFn: () => api(`/platform/programmes/${code}/build`, { method: 'POST', body: { kinds: ['lesson', 'simulator', 'assessment'], outcomes, videos: false } }),
    onSuccess: () => { toast(t('rd.started')); void qc.invalidateQueries({ queryKey: ['hq-topics', code] }); onClose(); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const e = est.data;
  const section = (title: string, children: React.ReactNode) => <section className="mt-5"><h3 className="text-[13px] font-bold text-ink">{title}</h3><div className="mt-2">{children}</div></section>;
  return (
    <Drawer open onClose={onClose} title={`${topic.number}. ${topic.title}`} subtitle={t(`rd.st.${topic.status}`)}
      footer={canAuthor && e && e.estimate.items > 0 ? (
        <div className="flex w-full flex-wrap items-center justify-between gap-2">
          <span className="text-[13px] text-muted">{t('bq.planMakes', { lessons: e.make.lessons, jobs: e.make.jobs, questions: e.make.questions })}{e.make.repairs > 0 ? ` ${t('bq.planRepairs', { n: e.make.repairs })}` : ''}{(e.make.quizzes ?? 0) > 0 ? ` ${t('bq.planQuizzes', { n: e.make.quizzes ?? 0, q: e.make.quiz_questions ?? 0 })}` : ''}{(e.make.pools ?? 0) > 0 ? ` ${t('bq.planPools', { n: e.make.pools ?? 0, jobs: e.make.pool_jobs ?? 0 })}` : ''} {t('bq.planAi')}: ≈ R{e.estimate.zar.toFixed(2)}</span>
          <Button icon={<Sparkles className="size-4" />} loading={generate.isPending} disabled={!e.ai || (e.month.left !== null && e.estimate.zar > e.month.left)} onClick={() => generate.mutate()}>{t('tpx.generate')}</Button>
        </div>
      ) : undefined}>
      {section(t('tpx.outcomes'), <ul className="grid gap-1.5 text-[13px] text-ink">{topic.outcomes.map((o) => <li key={o.code}><span className="font-mono text-[11px] text-muted">{o.code}</span> {o.statement}</li>)}</ul>)}
      {section(t('tpx.lessonsTitle'), topic.lessons.length === 0 ? <p className="text-[13px] text-muted">{t('tpx.none')}</p> : (
        <ul className="grid gap-1.5">{topic.lessons.map((l) => (
          <li key={l.id}><Link to={`/hq/programmes/${code}/lessons/${l.id}`} className="flex items-center gap-2 rounded-lg border border-line px-3 py-2 text-[13px] text-ink hover:border-brand">
            <BookOpen className="size-4 shrink-0 text-brand" /><span className="min-w-0 flex-1 truncate">{l.title}</span>
            {l.video ? <Video className="size-4 text-[#0B7A5C]" aria-label={t('tpx.hasVideo')} /> : <span className="text-[11px] text-muted">{t('tpx.noVideo')}</span>}
            <span className="text-[11px] text-muted">{t('tpx.questions', { n: l.questions })}</span><Badge tone={l.status === 'published' ? 'success' : 'neutral'}>{l.status}</Badge>
          </Link></li>
        ))}</ul>
      ))}
      {section(t('tpx.simsTitle'), topic.simulators.length === 0 ? <p className="text-[13px] text-muted">{t('tpx.none')}</p> : (
        <ul className="grid gap-1.5">{topic.simulators.map((s) => (
          <li key={s.id} className="flex items-center gap-2 rounded-lg border border-line px-3 py-2 text-[13px] text-ink">
            <Box className="size-4 shrink-0 text-brand" />
            <Link to={`/hq/programmes/${code}/scenarios/${s.id}`} className="min-w-0 flex-1 truncate hover:text-brand">{s.title}<span className="block text-[11px] text-muted">{s.family}{s.level ? ` · ${s.level}` : ''}</span></Link>
            <Link to={`/hq/simulators/${s.id}`} className="inline-flex items-center gap-1 text-[12px] font-semibold text-brand hover:underline"><Eye className="size-3.5" />{t('tpx.preview')}</Link>
            <Badge tone={s.status === 'published' ? 'success' : 'neutral'}>{s.status}</Badge>
          </li>
        ))}</ul>
      ))}
      {section(t('tpx.quiz'), <p className="text-[13px] text-ink">{topic.questions >= 5 ? t('tpx.quizOk', { n: topic.questions }) : t('tpx.quizShort', { n: topic.questions })}</p>)}
      {section(t('tpx.feedbackTitle'), topic.feedback.open === 0 ? <p className="text-[13px] text-muted">{t('tpx.noFeedback')}</p>
        : <Link to="/hq/feedback" className="text-[13px] font-semibold text-brand hover:underline">{t('tpx.feedbackOpen', { n: topic.feedback.open, wrong: topic.feedback.wrong })}</Link>)}
    </Drawer>
  );
}

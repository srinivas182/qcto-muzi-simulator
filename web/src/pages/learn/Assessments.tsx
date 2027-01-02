import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Briefcase, CircleCheck, ClipboardCheck, Hourglass, MessageSquare, PenLine } from 'lucide-react';
import { intlLocale, type AppealInfo, type AssessmentComponent, type CourseAssessmentStage, type LearnAssessmentItem, type Readiness } from '@simuwork/core';
import { Badge, Button, Card, cx, inputClass, Skeleton } from '../../components/ui';
import { API_BASE, api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

const COMPONENTS: AssessmentComponent[] = ['knowledge', 'practical', 'workplace'];

/** Learner: my summative assessments for this programme, by QCTO component. */
export default function Assessments() {
  const { eid = '' } = useParams();
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['learn-assessments', eid], queryFn: () => api<{ data: LearnAssessmentItem[] }>(`/learn/enrolments/${eid}/assessments`) });
  return (
    <div className="sw-in mx-auto max-w-2xl space-y-4">
      <Link to={`/learn/enrolments/${eid}`} className="inline-flex items-center gap-1 text-[14px] font-semibold text-brand hover:underline"><ArrowLeft className="size-4" />{t('lp.allLessons')}</Link>
      <div><h1 className="text-[24px] font-bold text-ink">{t('as.title')}</h1><p className="mt-1 text-[15px] text-muted">{t('as.lead')}</p></div>
      <ResultsCard eid={eid} />
      <CourseStages eid={eid} />
      {!q.data ? <Skeleton className="h-64 rounded-2xl" /> : q.data.data.length === 0 ? <Card className="p-6 text-center text-[14px] text-muted">{t('as.none')}</Card> : COMPONENTS.map((c) => {
        const items = q.data!.data.filter((x) => x.component === c);
        if (items.length === 0) return null;
        return (
          <section key={c}>
            <h2 className="mb-2 text-[13px] font-bold uppercase tracking-wide text-muted">{t(`as.component.${c}`)}</h2>
            <Card className="p-0"><ul className="divide-y divide-line">{items.map((x) => <Item key={x.id} eid={eid} x={x} />)}</ul></Card>
          </section>
        );
      })}
    </div>
  );
}

/**
 * Varad, 2 Jan 2027: the mid-course and final assessments of the course are listed here too; they were only in the
 * course contents, and a learner looking on this page did not find the mid-course one.
 */
function CourseStages({ eid }: { eid: string }) {
  const { t, locale } = useI18n();
  const q = useQuery({ queryKey: ['learn-course-assessments', eid], queryFn: async () => (await api<{ data: CourseAssessmentStage[] }>(`/learn/enrolments/${eid}/course-assessments`)).data });
  const stages = (q.data ?? []).filter((s) => s.available);
  if (stages.length === 0) return null;
  return (
    <section aria-labelledby="as-course">
      <h2 id="as-course" className="mb-1 text-[13px] font-bold uppercase tracking-wide text-muted">{t('as.courseStages')}</h2>
      <p className="mb-2 text-[13px] text-muted">{t('as.courseStagesLead')}</p>
      <Card className="p-0">
        <ul className="divide-y divide-line">
          {stages.map((s) => {
            const status = s.passed ? t('ca.passedBest', { n: s.best ?? 0 })
              : s.next_try_at ? t('ca.tryAgainOn', { date: new Date(s.next_try_at).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'long' }) })
              : `${t('ca.partA', { n: s.questions, min: s.minutes })} ${t('ca.partB', { n: s.jobs })}`;
            return (
              <li key={s.stage}>
                <Link to={`/learn/enrolments/${eid}/assess/${s.stage}`} className="flex items-center gap-3 px-4 py-3 hover:bg-surface-2">
                  <span className={cx('grid size-10 shrink-0 place-items-center rounded-xl', s.passed ? 'bg-[#E3F5EC] text-[#0B7A5C]' : 'bg-[#F1EAFE] text-[#7C3AED]')}>{s.passed ? <CircleCheck className="size-5" /> : <ClipboardCheck className="size-5" />}</span>
                  <span className="min-w-0 flex-1">
                    <span className="block font-semibold text-ink">{t(s.stage === 'mid' ? 'ca.mid' : 'ca.final')}</span>
                    <span className="block text-[12px] text-muted">{status}</span>
                  </span>
                </Link>
              </li>
            );
          })}
        </ul>
      </Card>
    </section>
  );
}

function Item({ eid, x }: { eid: string; x: LearnAssessmentItem }) {
  const { t } = useI18n();
  const left = (x.attempts_allowed ?? 0) - x.attempts_used;
  const status = x.result === 'competent' ? <Badge tone="success"><CircleCheck className="size-3" />{t('as.competent')}</Badge>
    : x.waiting_for_marking ? <Badge tone="warning"><Hourglass className="size-3" />{t('as.waiting')}</Badge>
    : x.result === 'not_yet' ? <Badge tone="neutral">{t('as.notYet')}</Badge> : null;
  const body = (
    <span className="flex items-center gap-3 px-4 py-3.5">
      <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-soft text-brand">{x.kind === 'test' ? <PenLine className="size-5" /> : x.kind === 'logbook' ? <Briefcase className="size-5" /> : <ClipboardCheck className="size-5" />}</span>
      <span className="min-w-0 flex-1">
        <span className="block font-semibold text-ink">{x.title}</span>
        <span className="block text-[12px] text-muted">{x.kind === 'test' ? t('as.testMeta', { n: x.questions ?? 0, min: x.minutes ?? 0, pass: x.pass_mark ?? 0, left: Math.max(0, left) }) : t(x.kind === 'logbook' ? 'as.lb.meta' : 'as.withAssessor')}</span>
      </span>
      {status}
    </span>
  );
  const canSit = x.kind === 'test' && x.result !== 'competent' && !x.waiting_for_marking && (x.open_sitting !== null || left > 0);
  const fb = x.feedback;
  if (x.kind === 'logbook') return <li><Link to={`/learn/enrolments/${eid}/logbook`} className="block hover:bg-surface-2" aria-label={`${x.title}: ${t('as.lb.open')}`}>{body}</Link></li>;
  return (
    <li>
      {canSit ? <Link to={`/learn/enrolments/${eid}/tests/${x.id}`} className="block hover:bg-surface-2" aria-label={`${x.title}: ${t(x.open_sitting ? 'as.resume' : 'as.start')}`}>{body}</Link> : body}
      {fb && (fb.text || fb.links.length > 0) && (
        <div className="mx-4 mb-3 rounded-xl bg-surface-2 p-3">
          <p className="flex items-center gap-1.5 text-[12px] font-bold text-muted"><MessageSquare className="size-3.5" />{t('as.fb.title')}</p>
          {fb.text && <p className="mt-1 text-[14px] text-ink">{fb.text}</p>}
          {fb.links.length > 0 && (
            <ul className="mt-2 space-y-1">
              {fb.links.map((l) => l.activity_id ? (
                <li key={`${l.type}${l.ref}`}><Link className="text-[14px] font-semibold text-brand hover:underline" to={`/learn/enrolments/${eid}/${l.type === 'lesson' ? 'lessons' : 'simulators'}/${l.activity_id}`}>
                  {t(l.type === 'lesson' ? 'as.fb.lesson' : 'as.fb.step', { what: l.label })}</Link></li>
              ) : null)}
            </ul>
          )}
          {x.result === 'not_yet' && (x.attempts_allowed ?? 0) > x.attempts_used && <p className="mt-2 text-[12px] text-muted">{t('as.fb.tries', { n: (x.attempts_allowed ?? 0) - x.attempts_used })}</p>}
        </div>
      )}
      {x.appeal && <Appeal a={x.appeal} eid={eid} />}
    </li>
  );
}

/** Appeal a not-yet-competent result (Sprint 5.4): once, within 14 days; a moderator answers. */
function Appeal({ a, eid }: { a: AppealInfo; eid: string }) {
  const { t } = useI18n();
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const [text, setText] = useState('');
  const send = useMutation({
    mutationFn: () => api('/learn/appeals', { method: 'POST', body: { subject_type: a.subject_type, subject_id: a.subject_id, text } }),
    onSuccess: () => { setOpen(false); void qc.invalidateQueries({ queryKey: ['learn-assessments', eid] }); },
  });
  if (a.status === 'open') return <p className="mx-4 mb-3 text-[13px] font-medium text-[#8A5A00]">{t('as.ap.open')}</p>;
  if (a.status) return <p className="mx-4 mb-3 text-[13px] text-ink">{t(a.status === 'agreed' ? 'as.ap.stands' : 'as.ap.again')}{a.note ? ` ${a.note}` : ''}</p>;
  if (!a.can) return null;
  return (
    <div className="mx-4 mb-3">
      {!open ? <button type="button" className="text-[13px] font-semibold text-brand hover:underline" onClick={() => setOpen(true)}>{t('as.ap.button')}</button> : (
        <div className="space-y-2 rounded-xl border border-line p-3">
          <label className="block text-[13px] font-semibold text-ink">{t('as.ap.why')}
            <textarea className={cx(inputClass, 'mt-1 min-h-20 py-2')} maxLength={1000} value={text} onChange={(e) => setText(e.target.value)} />
          </label>
          <p className="text-[12px] text-muted">{t('as.ap.lead')}</p>
          {send.isError && <p role="alert" className="text-[13px] text-[#C92A2F]">{send.error instanceof ApiError ? Object.values(send.error.errors)[0]?.[0] ?? send.error.message : t('common.error')}</p>}
          <div className="flex gap-2"><Button size="sm" disabled={text.trim().length < 10} loading={send.isPending} onClick={() => send.mutate()}>{t('as.ap.send')}</Button>
            <Button size="sm" variant="ghost" onClick={() => setOpen(false)}>{t('common.cancel')}</Button></div>
        </div>
      )}
    </div>
  );
}

/** Learner: my way to the Statement of Results, component by component (Sprint 5.5). */
function ResultsCard({ eid }: { eid: string }) {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['learn-readiness', eid], queryFn: () => api<{ data: Readiness }>(`/learn/enrolments/${eid}/readiness`) });
  const r = q.data?.data;
  if (!r || r.tasks.length === 0) return null;
  return (
    <Card className="p-4">
      <p className="font-semibold text-ink">{t(r.sor ? 'as.sr.issued' : 'as.sr.title')}</p>
      <div className="mt-3 grid grid-cols-3 gap-2">
        {COMPONENTS.map((c) => {
          const x = r.components[c];
          return (
            <div key={c} className={cx('rounded-xl p-2 text-center', x.done ? 'bg-[#E6F4F0]' : 'bg-surface-2')}>
              <p className="text-[12px] font-semibold text-muted">{t(`as.component.${c}`)}</p>
              <p className={cx('text-[16px] font-bold', x.done ? 'text-[#0E7C66]' : 'text-ink')}>{x.done ? '✓' : `${x.competent}/${x.tasks}`}</p>
            </div>
          );
        })}
      </div>
      {r.sor ? <a className="mt-3 block text-center text-[14px] font-semibold text-brand hover:underline" href={`${API_BASE}/enrolments/${eid}/statement-of-results`}>{t('as.sr.download', { number: r.sor.number })}</a>
        : r.qcto_missing.length > 0 ? <p className="mt-3 text-[13px] text-[#8A5A00]">{t('as.sr.details')}</p> : null}
    </Card>
  );
}

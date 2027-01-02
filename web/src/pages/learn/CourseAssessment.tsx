import { useEffect, useMemo, useRef, useState } from 'react';
import { Link, useParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Briefcase, CheckCircle2, ClipboardCheck, Clock, RefreshCw, Square, Target, Volume2, XCircle } from 'lucide-react';
import { readParts, stopReading } from '../../sim/audio';
import type { CourseAssessmentAttempt, CourseAssessmentPaper, CourseAssessmentStage, LearnPath, PathUnit } from '@simuwork/core';
import { Button, Card, cx, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';

const clock = (s: number) => `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;

/**
 * U2-2: the mid-course or final assessment. Before: what it covers and the rules. Part A: the questions (timed). Part B:
 * the unseen real jobs, each run full screen like any real job. After: the marks per part and per unit, the jobs, the
 * time, pass or not yet, the plan for weak units and when to try again.
 */
export default function CourseAssessment() {
  const { eid = '', stage: raw = 'mid' } = useParams();
  const stage = raw === 'final' ? 'final' : 'mid';
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const list = useQuery({ queryKey: ['learn-course-assessments', eid], queryFn: async () => (await api<{ data: CourseAssessmentStage[] }>(`/learn/enrolments/${eid}/course-assessments`)).data });
  const path = useQuery({ queryKey: ['learn-path', eid], queryFn: () => api<{ data: LearnPath }>(`/learn/enrolments/${eid}/path`) });
  const unitTitle = useMemo(() => new Map((path.data?.data.stops ?? []).filter((s): s is PathUnit => s.type === 'unit').map((u) => [u.number, u.title ?? ''] as [number, string])), [path.data]);
  const s = list.data?.find((x) => x.stage === stage);
  const [paperId, setPaperId] = useState<string | null>(null);
  const openId = paperId ?? s?.open ?? null;
  const paper = useQuery({ queryKey: ['learn-course-assessment', openId, locale], enabled: !!openId,
    queryFn: async () => (await api<{ data: CourseAssessmentPaper }>(`/learn/enrolments/${eid}/course-assessments/attempts/${openId}?locale=${locale}`)).data });
  const start = useMutation({
    mutationFn: async () => (await api<{ data: CourseAssessmentPaper }>(`/learn/enrolments/${eid}/course-assessments/${stage}?locale=${locale}`, { method: 'POST' })).data,
    onSuccess: (p) => { qc.setQueryData(['learn-course-assessment', p.id, locale], p); setPaperId(p.id); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const title = t(stage === 'mid' ? 'ca.mid' : 'ca.final');
  const back = <Link to={`/learn/enrolments/${eid}`} className="inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('ca.backToCourse')}</Link>;

  if (!s) return <div className="mx-auto max-w-3xl">{back}<Skeleton className="mt-4 h-64 rounded-2xl" /></div>;
  const p = paper.data;
  return (
    <div className="sw-in mx-auto max-w-3xl">
      {back}
      <h1 className="mt-2 text-[24px] font-bold text-ink">{title}</h1>
      {p && !p.finished ? (
        <Running eid={eid} stage={stage} p={p} unitTitle={unitTitle} onChange={() => { void qc.invalidateQueries({ queryKey: ['learn-course-assessment', p.id] }); void qc.invalidateQueries({ queryKey: ['learn-course-assessments', eid] }); }} />
      ) : (
        <>
          {(p?.finished ? p : s.attempts.at(-1)?.finished ? s.attempts.at(-1) : null) && <Result eid={eid} a={(p?.finished ? p : s.attempts.at(-1))!} unitTitle={unitTitle} />}
          <Intro s={s} unitTitle={unitTitle} starting={start.isPending} onStart={() => start.mutate()} />
        </>
      )}
    </div>
  );
}

function Intro({ s, unitTitle, starting, onStart }: { s: CourseAssessmentStage; unitTitle: Map<number, string>; starting: boolean; onStart: () => void }) {
  const { t, locale } = useI18n();
  const date = (d: string) => new Date(d).toLocaleDateString(intlLocale(locale), { weekday: 'long', day: 'numeric', month: 'long' });
  return (
    <>
      <Card className="mt-4 p-5">
        <p className="text-[14px] text-ink">{t('ca.covers', { n: s.units.length })} {s.units.map((u) => unitTitle.get(u) ?? t('pth.unit', { n: u })).join(' · ')}</p>
        <ul className="mt-3 grid gap-1.5 text-[14px] text-ink">
          <li className="flex gap-2"><ClipboardCheck className="mt-0.5 size-4 shrink-0 text-brand" />{t('ca.partA', { n: s.questions, min: s.minutes })}</li>
          {(s.extra_time ?? 0) > 0 && <li className="flex gap-2"><Clock className="mt-0.5 size-4 shrink-0 text-brand" />{t('as.acc.extra', { n: s.extra_time ?? 0 })}</li>}
          <li className="flex gap-2"><Briefcase className="mt-0.5 size-4 shrink-0 text-brand" />{t('ca.partB', { n: s.jobs })}</li>
          <li className="flex gap-2"><Target className="mt-0.5 size-4 shrink-0 text-brand" />{t('ca.rules')}</li>
        </ul>
        <p className="mt-3 text-[13px] text-muted">{t('ca.fresh')}</p>
        <div className="mt-4">
          {s.passed ? <p className="flex items-center gap-2 font-semibold text-[#0B7A5C]"><CheckCircle2 className="size-5" />{t('ca.passedBest', { n: s.best ?? 0 })}</p>
            : s.next_try_at ? <p className="text-[14px] font-semibold text-[#B45309]">{t('ca.tryAgainOn', { date: date(s.next_try_at) })}</p>
            : !s.available ? <p className="text-[14px] text-muted">{t('ca.notYet')}</p>
            : <Button onClick={onStart} loading={starting}>{s.attempts.length ? t('ca.startAgain') : t('ca.start')}</Button>}
        </div>
      </Card>
      {s.attempts.length > 0 && (
        <Card className="mt-4 overflow-hidden p-0">
          <h2 className="border-b border-line px-5 py-3 text-[15px] font-bold text-ink">{t('ca.attempts')}</h2>
          <table className="w-full text-left text-[13px]">
            <thead className="text-muted"><tr><th className="px-5 py-2">{t('ca.attempt')}</th><th className="px-2 py-2">{t('ca.colA')}</th><th className="px-2 py-2">{t('ca.colB')}</th><th className="px-2 py-2">{t('ca.colScore')}</th><th className="px-2 py-2">{t('ca.colTime')}</th></tr></thead>
            <tbody>{s.attempts.map((a) => (
              <tr key={a.id} className="border-t border-line text-ink">
                <td className="px-5 py-2">{a.attempt} · {new Date(a.started_at).toLocaleDateString(intlLocale(locale))}</td>
                <td className="px-2 py-2">{a.part_a.score ?? '–'}%</td><td className="px-2 py-2">{a.part_b.score ?? '–'}%</td>
                <td className="px-2 py-2 font-semibold">{a.score ?? '–'}% {a.passed === true ? <CheckCircle2 className="inline size-4 text-[#0B7A5C]" aria-label={t('ca.passed')} /> : a.passed === false ? <XCircle className="inline size-4 text-[#B42318]" aria-label={t('ca.notPassed')} /> : null}</td>
                <td className="px-2 py-2">{a.minutes_taken ? t('lp.minutes', { n: a.minutes_taken }) : '–'}</td>
              </tr>
            ))}</tbody>
          </table>
        </Card>
      )}
    </>
  );
}

function Running({ eid, stage, p, unitTitle, onChange }: { eid: string; stage: 'mid' | 'final'; p: CourseAssessmentPaper; unitTitle: Map<number, string>; onChange: () => void }) {
  const { t, locale } = useI18n();
  const toast = useToast();
  const [left, setLeft] = useState(p.seconds_left);
  const [answers, setAnswers] = useState<Record<string, number>>({});
  // Varad, 2 Jan 2027: Read aloud reads the question and its choices once; tapping again (Stop reading) stops it.
  const [reading, setReading] = useState<number | null>(null);
  const stopRef = useRef<(() => void) | null>(null);
  const read = (i: number, q: CourseAssessmentPaper['questions'][number]) => {
    stopRef.current?.();
    if (reading === i) { setReading(null); return; }
    setReading(i);
    stopRef.current = readParts([{ clips: [], text: `${i + 1}. ${q.prompt}` }, ...q.options.map((o, k) => ({ clips: [], text: `${k + 1}. ${o}` }))], locale, (part) => { if (part === -1) setReading((r) => (r === i ? null : r)); });
  };
  useEffect(() => () => stopReading(), []);
  useEffect(() => { setLeft(p.seconds_left); }, [p.seconds_left]);
  useEffect(() => { const id = window.setInterval(() => setLeft((x) => Math.max(0, x - 1)), 1000); return () => window.clearInterval(id); }, []);
  const submit = useMutation({
    mutationFn: () => api(`/learn/enrolments/${eid}/course-assessments/attempts/${p.id}/part-a?locale=${locale}`, { method: 'POST', body: { answers: Object.entries(answers).map(([key, choice]) => ({ key, choice })) } }),
    onSuccess: onChange,
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const ended = useRef(false);
  useEffect(() => { if (left === 0 && !ended.current) { ended.current = true; onChange(); } }, [left, onChange]);
  const answered = Object.keys(answers).length;
  return (
    <>
      <div className="sticky top-0 z-10 mt-3 flex items-center justify-between gap-3 rounded-2xl border border-line bg-surface/95 px-4 py-2.5 backdrop-blur">
        <span className="text-[14px] font-semibold text-ink">{p.a_submitted ? t('ca.partBNow') : t('ca.answered', { n: answered, total: p.questions.length })}{(p.extra_time ?? 0) > 0 && !p.a_submitted && <span className="ml-2 text-[12px] font-normal text-muted">{t('as.acc.extra', { n: p.extra_time ?? 0 })}</span>}</span>
        <span role="timer" className={cx('inline-flex items-center gap-1.5 font-mono text-[15px] font-bold', left < 120 ? 'text-[#B42318]' : 'text-ink')}><Clock className="size-4" />{clock(left)}</span>
      </div>
      {!p.a_submitted ? (
        <form className="mt-4 grid gap-4" onSubmit={(e) => { e.preventDefault(); submit.mutate(); }}>
          {p.questions.map((q, i) => (
            <fieldset key={q.key} className="rounded-2xl border border-line bg-surface p-4">
              <legend className="sr-only">{t('ca.question', { n: i + 1 })}</legend>
              <p className="text-[12px] font-semibold text-muted">{t('ca.question', { n: i + 1 })} · {unitTitle.get(q.unit) ?? t('pth.unit', { n: q.unit })}</p>
              <p className="mt-1 text-[15px] font-semibold text-ink">{q.prompt}</p>
              {p.read_aloud && (
                <button type="button" onClick={() => read(i, q)} aria-pressed={reading === i}
                  className={cx('mt-2 inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[13px] font-semibold', reading === i ? 'bg-brand text-white' : 'bg-brand-soft text-brand')}
                  aria-label={reading === i ? t('as.acc.stopQ', { n: i + 1 }) : t('as.acc.readQ', { n: i + 1 })}>
                  {reading === i ? <Square className="size-3.5" /> : <Volume2 className="size-4" />}{reading === i ? t('as.acc.stop') : t('as.acc.read')}
                </button>
              )}
              <div className="mt-2 grid gap-1.5">
                {q.options.map((o, k) => (
                  <label key={k} className={cx('flex cursor-pointer items-start gap-2 rounded-xl border-[1.5px] px-3 py-2 text-[14px] text-ink', answers[q.key] === k ? 'border-brand bg-brand-soft' : 'border-line hover:border-brand')}>
                    <input type="radio" name={q.key} checked={answers[q.key] === k} onChange={() => setAnswers((x) => ({ ...x, [q.key]: k }))} className="mt-1" />{o}
                  </label>
                ))}
              </div>
            </fieldset>
          ))}
          <Button type="submit" loading={submit.isPending}>{answered < p.questions.length ? t('ca.handInMissing', { n: p.questions.length - answered }) : t('ca.handIn')}</Button>
        </form>
      ) : (
        <Card className="mt-4 p-5">
          <h2 className="text-[16px] font-bold text-ink">{t('ca.partBTitle')}</h2>
          <p className="mt-1 text-[13px] text-muted">{t('ca.partBLead')}</p>
          <ul className="mt-3 grid gap-2">
            {p.part_b.jobs.map((j) => (
              <li key={j.id} className="flex flex-wrap items-center gap-3 rounded-xl border border-line px-3 py-2.5">
                <Briefcase className="size-5 shrink-0 text-brand" />
                <span className="min-w-0 flex-1"><span className="block font-semibold text-ink">{j.title}</span><span className="block text-[12px] text-muted">{unitTitle.get(j.unit) ?? t('pth.unit', { n: j.unit })}</span></span>
                {j.score !== null ? <span className="font-semibold text-ink">{j.score}%</span>
                  : <Link to={`/learn/enrolments/${eid}/simulators/${j.id}?run=job&assess=${stage}`} className="rounded-xl bg-brand px-4 py-2 text-[14px] font-bold text-white hover:brightness-110">{t('ca.startJob')}</Link>}
              </li>
            ))}
          </ul>
          {/* Varad, 2 Jan 2027: Check my marks says what it found, so it never looks like nothing happened. */}
          <Button variant="ghost" className="mt-3" icon={<RefreshCw className="size-4" />}
            onClick={() => { onChange(); const left = p.part_b.jobs.filter((j) => j.score === null).length; toast(left > 0 ? t('ca.jobsLeft', { n: left }) : t('ca.marksUpdated')); }}>{t('ca.checkMarks')}</Button>
        </Card>
      )}
    </>
  );
}

function Result({ eid, a, unitTitle }: { eid: string; a: CourseAssessmentAttempt; unitTitle: Map<number, string> }) {
  const { t } = useI18n();
  return (
    <Card className="mt-4 p-5" aria-label={t('ca.result')}>
      <div className="flex flex-wrap items-center gap-3">
        {a.passed ? <CheckCircle2 className="size-8 text-[#0B7A5C]" /> : <XCircle className="size-8 text-[#B42318]" />}
        <div><p className="text-[20px] font-bold text-ink">{a.score ?? 0}% · {t(a.passed ? 'ca.passed' : 'ca.notPassed')}</p>
          <p className="text-[13px] text-muted">{t('ca.parts', { a: a.part_a.score ?? 0, b: a.part_b.score ?? 0 })}{a.minutes_taken ? ` · ${t('lp.minutes', { n: a.minutes_taken })}` : ''}</p></div>
      </div>
      <h2 className="mt-4 text-[14px] font-bold text-ink">{t('ca.byUnit')}</h2>
      <ul className="mt-2 grid gap-2">
        {a.part_a.units.map((u) => (
          <li key={u.unit} className="text-[13px] text-ink">
            <span className="flex justify-between gap-2"><span>{unitTitle.get(u.unit) ?? t('pth.unit', { n: u.unit })}</span><span className="font-semibold">{u.right}/{u.asked}</span></span>
            <span className="mt-1 block h-2 rounded-full bg-surface-2"><span className={cx('block h-2 rounded-full', (u.percent ?? 0) >= 70 ? 'bg-[#0B7A5C]' : (u.percent ?? 0) >= 50 ? 'bg-[#E5A100]' : 'bg-[#B42318]')} style={{ width: `${u.percent ?? 0}%` }} /></span>
          </li>
        ))}
      </ul>
      {a.part_b.jobs.length > 0 && <p className="mt-3 text-[13px] text-ink">{a.part_b.jobs.map((j) => `${j.title}: ${j.score ?? 0}%`).join(' · ')}</p>}
      {a.weak_units.length > 0 && (
        <div className="mt-4 rounded-xl bg-[#FFF8E6] p-3">
          <p className="text-[14px] font-bold text-ink">{t('ca.plan')}</p>
          <ul className="mt-1 list-disc pl-5 text-[13px] text-ink">{a.weak_units.map((u) => <li key={u}>{unitTitle.get(u) ?? t('pth.unit', { n: u })}</li>)}</ul>
          <Link to={`/learn/enrolments/${eid}`} className="mt-2 inline-block text-[13px] font-semibold text-brand hover:underline">{t('ca.revise')}</Link>
        </div>
      )}
    </Card>
  );
}

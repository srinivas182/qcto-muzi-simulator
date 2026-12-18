import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Link, useParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Check, Lightbulb, PartyPopper, RotateCcw, Share2, X } from 'lucide-react';
import { NextStep, StepBar } from '../../components/course/StepNav';
import { classWhere } from '../../components/lesson/LessonView';
import { PASS_MOCK, PASS_PRACTICE, PASS_RECAP, type LearnPath, type PracticeQuestion, type PracticeResult } from '@simuwork/core';
import { AskCoach } from '../../components/course/AskCoach';
import { shareBadge } from '../../lib/share';
import { Button, Card, Skeleton, cx } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/**
 * J1: a unit's unlimited practice test, or a recap checkpoint (the learner's own mistakes first). Instant feedback
 * with the explanation after each answer, the coach on hand, and the score graded on the server. Practice never
 * counts towards competence. Completing a unit ends with a celebration and a WhatsApp share.
 */
export default function Practice() {
  const { eid = '', kind = 'practice', n = '1' } = useParams();
  const number = Number(n);
  const isRecap = kind === 'recap';
  // P3-3: the mock summative, timed like the real one.
  const isMock = kind === 'mock';
  // P5-1: an outcome's mastery quiz (n is the outcome code): 80% to master it, no hints.
  const isMastery = kind === 'mastery';
  const base = isMastery ? `/learn/enrolments/${eid}/mastery/${encodeURIComponent(n)}` : `/learn/enrolments/${eid}/practice/${kind}/${number}`;
  const { t, locale } = useI18n();
  const qc = useQueryClient();
  const [round, setRound] = useState(0);
  const q = useQuery({
    queryKey: ['practice', eid, kind, n, round, locale], staleTime: Infinity, retry: false,
    queryFn: async () => (await api<{ data: { questions: PracticeQuestion[] } }>(`${base}?locale=${locale}`)).data.questions,
  });
  const path = useQuery({ queryKey: ['learn-path', eid], queryFn: () => api<{ data: LearnPath }>(`/learn/enrolments/${eid}/path`) });
  const unitTitle = useMemo(() => {
    const s = path.data?.data.stops.find((x) => x.type === 'unit' && x.number === number);
    return s && s.type === 'unit' ? s.title : null;
  }, [path.data, number]);
  const [i, setI] = useState(0);
  const [chosen, setChosen] = useState<Record<string, number>>({});
  const [hint, setHint] = useState(false);
  const submit = useMutation({
    mutationFn: (qs: PracticeQuestion[]) => api<{ data: PracticeResult }>(base, { method: 'POST', body: { answers: qs.map((x) => ({ key: x.key, choice: chosen[x.key] ?? -1 })).filter((a) => a.choice >= 0) } }),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ['learn-mastery', eid] }); void qc.invalidateQueries({ queryKey: ['learn-path', eid] }); void qc.invalidateQueries({ queryKey: ['learn-today'] }); void qc.invalidateQueries({ queryKey: ['badges', eid] }); },
  });
  const again = () => { setRound((r) => r + 1); setI(0); setChosen({}); setHint(false); submit.reset(); };
  const back = isMastery ? `/learn/enrolments/${eid}/mastery` : `/learn/enrolments/${eid}`;
  const title = isMastery ? t('pth.masteryQuiz', { code: n }) : isMock ? t('pth.mock') : isRecap ? t('pth.recap', { n: number }) : unitTitle ?? t('pth.unit', { n: number });

  return (
    <div className="sw-in mx-auto max-w-2xl">
      {/* U1-1: the topic quiz is the last step of its topic: Previous / Next like every other step. */}
      {kind === 'practice' ? <StepBar eid={eid} stepKey={`quiz:${number}`} className="mb-4" />
        : <Link to={back} className="mb-3 inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('pth.back')}</Link>}
      <div className="flex flex-wrap items-start gap-3">
        <div className="min-w-0 flex-1">
          <p className="text-[13px] font-semibold text-muted">{isMastery ? t('pth.masteryDo') : isMock ? t('pth.mockDo') : isRecap ? t('pth.recapDo') : t('pth.check')}</p>
          <h1 className="text-[22px] font-bold leading-tight tracking-tight text-ink">{title}</h1>
        </div>
        {isMastery ? null : isMock ? (q.data && !submit.data && <Countdown minutes={MOCK_MINUTES} onEnd={() => submit.mutate(q.data)} />) : <AskCoach eid={eid} unit={isRecap ? undefined : number} />}
      </div>
      <p className="mt-1 text-[12px] text-muted">{t('pth.practiceNote')}</p>
      {q.isError ? (
        <Card className="mt-5 p-6 text-[15px] text-muted">{q.error instanceof ApiError ? q.error.message : t('common.error')}</Card>
      ) : !q.data ? <Skeleton className="mt-5 h-72 rounded-2xl" /> : submit.data ? (
        <Result r={submit.data.data} pass={isMastery ? 80 : isMock ? PASS_MOCK : isRecap ? PASS_RECAP : PASS_PRACTICE} unit={title} back={back} onAgain={again} next={kind === 'practice' ? <NextStep eid={eid} stepKey={`quiz:${number}`} /> : null} />
      ) : (
        <Question q={q.data[i]!} n={i + 1} total={q.data.length} chosen={chosen[q.data[i]!.key]} hint={hint} exam={isMock || isMastery}
          onHint={() => setHint(true)} onChoose={(c) => setChosen((x) => (q.data[i]!.key in x ? x : { ...x, [q.data[i]!.key]: c }))}
          last={i === q.data.length - 1} busy={submit.isPending}
          onNext={() => { if (i === q.data.length - 1) submit.mutate(q.data); else { setI(i + 1); setHint(false); } }} />
      )}
      {submit.isError && <p className="mt-3 text-[14px] text-[#B42328]">{submit.error instanceof ApiError ? submit.error.message : t('common.error')}</p>}
    </div>
  );
}

function Question({ q, n, total, chosen, hint, onHint, onChoose, onNext, last, busy, exam = false }: {
  q: PracticeQuestion; n: number; total: number; chosen: number | undefined; hint: boolean; onHint: () => void; onChoose: (c: number) => void; onNext: () => void; last: boolean; busy: boolean;
  /** P3-3: the mock summative gives no hints, like the real one. */ exam?: boolean;
}) {
  const { t } = useI18n();
  const answered = chosen !== undefined;
  const right = answered && chosen === q.answer;
  return (
    <Card className="mt-5 p-5">
      <div className="mb-3 flex items-center justify-between text-[12px] font-semibold text-muted">
        <span>{t('pth.q', { n, total })}</span>
        <span className="flex gap-1" aria-hidden="true">{Array.from({ length: total }, (_, k) => <span key={k} className={cx('h-1.5 w-4 rounded-full', k < n - 1 ? 'bg-brand' : k === n - 1 ? 'bg-brand/50' : 'bg-line')} />)}</span>
      </div>
      <p className="text-[17px] font-semibold leading-snug text-ink">{q.prompt}</p>
      <p className="mt-1 text-[12px] text-muted">{q.lesson}</p>
      <ul className="mt-4 grid gap-2">
        {q.options.map((o, k) => {
          const isAnswer = answered && k === q.answer;
          const isWrongPick = answered && k === chosen && k !== q.answer;
          return (
            <li key={k}>
              <button type="button" disabled={answered} onClick={() => onChoose(k)} aria-pressed={chosen === k}
                className={cx('flex w-full items-center gap-3 rounded-xl border-[1.5px] px-4 py-3 text-left text-[15px] transition',
                  isAnswer ? 'border-[#1E7A46] bg-[#E6F4EC] text-ink' : isWrongPick ? 'border-[#B42328] bg-[#FDECEC] text-ink' : answered ? 'border-line text-muted' : 'border-line text-ink hover:border-brand')}>
                <span className={cx('grid size-6 shrink-0 place-items-center rounded-full border text-[12px] font-bold', isAnswer ? 'border-[#1E7A46] bg-[#1E7A46] text-white' : isWrongPick ? 'border-[#B42328] bg-[#B42328] text-white' : 'border-line')}>
                  {isAnswer ? <Check className="size-3.5" /> : isWrongPick ? <X className="size-3.5" /> : String.fromCharCode(65 + k)}
                </span>
                {o}
              </button>
            </li>
          );
        })}
      </ul>
      {!answered && !exam && q.hint && (hint
        ? <p className="mt-3 flex gap-2 rounded-lg bg-[#FFF8E6] px-3 py-2 text-[14px] text-ink"><Lightbulb className="mt-0.5 size-4 shrink-0 text-[#B25E00]" />{q.hint}</p>
        : <button type="button" onClick={onHint} className="mt-3 inline-flex items-center gap-1.5 text-[13px] font-semibold text-brand hover:underline"><Lightbulb className="size-4" />{t('pth.hint')}</button>)}
      {answered && (
        <div className={cx('mt-4 rounded-xl p-3.5 text-[14px]', right ? 'bg-[#E6F4EC]' : 'bg-[#FDECEC]')} aria-live="polite">
          <p className="font-bold text-ink">{t(right ? 'pth.right' : 'pth.wrong')}</p>
          {!right && <p className="text-ink">{t('pth.answerWas', { answer: q.options[q.answer] ?? '' })}</p>}
          {q.explain && <p className="mt-1 text-ink">{q.explain}</p>}
          {q.source && <p className="mt-1 text-[12px] font-semibold text-brand">{t('sim.fromClass', { where: classWhere(q.source) })}</p>}
        </div>
      )}
      {answered && <Button className="mt-4 w-full sm:w-auto" onClick={onNext} loading={busy}>{t(last ? 'pth.finish' : 'pth.next')}</Button>}
    </Card>
  );
}

function Result({ r, pass, unit, back, onAgain, next }: { r: PracticeResult; pass: number; unit: string; back: string; onAgain: () => void; next: ReactNode }) {
  const { t } = useI18n();
  const share = () => shareBadge(t('pth.shareText', { unit }), r.badge?.url ?? null);
  if (r.unit_done) {
    return (
      <Card className="sw-pop mt-5 overflow-hidden p-0 text-center">
        <div className="bg-gradient-to-b from-brand to-nav px-6 py-8 text-white">
          <PartyPopper className="mx-auto size-12" />
          <p className="mt-3 text-[24px] font-bold">{t('pth.unitDone')}</p>
          <p className="mt-1 text-[15px] text-white/85">{unit}</p>
        </div>
        <div className="p-5">
          <p className="text-[15px] text-ink">{t('pth.passed', { n: r.score })} · {t('pth.unitDoneLead')}</p>
          <div className="mt-4 flex flex-wrap justify-center gap-2">
            <Button icon={<Share2 className="size-4" />} onClick={() => void share()}>{t('pth.share')}</Button>
            <Link to={back} className="inline-flex h-10 items-center rounded-lg border-[1.5px] border-line px-4 text-[14px] font-semibold text-ink hover:border-brand">{t('pth.back')}</Link>
          </div>
          {next && <div className="mt-3 flex justify-center">{next}</div>}
        </div>
      </Card>
    );
  }
  return (
    <Card className="mt-5 p-6 text-center">
      <p className={cx('text-[44px] font-bold', r.passed ? 'text-[#1E7A46]' : 'text-ink')}>{r.score}%</p>
      <p className="text-[15px] text-muted">{t('pth.score', { correct: r.correct, total: r.total })}</p>
      <p className="mt-3 text-[15px] text-ink">{r.passed ? t('pth.passed', { n: r.score }) : t('pth.needed', { n: pass })}</p>
      <div className="mt-5 flex flex-wrap justify-center gap-2">
        <Button variant={r.passed ? 'secondary' : 'primary'} icon={<RotateCcw className="size-4" />} onClick={onAgain}>{t('pth.tryAgain')}</Button>
        <Link to={back} className={cx('inline-flex h-10 items-center rounded-lg px-4 text-[14px] font-semibold', r.passed && !next ? 'bg-brand text-white' : 'border-[1.5px] border-line text-ink hover:border-brand')}>{t('pth.back')}</Link>
      </div>
      {next && <div className="mt-3 flex justify-center">{next}</div>}
    </Card>
  );
}

const MOCK_MINUTES = 45;

/** P3-3: time left in the mock summative; at zero the answers given so far are marked. */
function Countdown({ minutes, onEnd }: { minutes: number; onEnd: () => void }) {
  const { t } = useI18n();
  const [left, setLeft] = useState(minutes * 60);
  const end = useRef(onEnd);
  end.current = onEnd;
  useEffect(() => {
    const id = window.setInterval(() => setLeft((x) => {
      if (x <= 1) { window.clearInterval(id); end.current(); return 0; }
      return x - 1;
    }), 1000);
    return () => window.clearInterval(id);
  }, []);
  const mm = String(Math.floor(left / 60)).padStart(2, '0');
  const ss = String(left % 60).padStart(2, '0');
  return <span role="timer" aria-label={t('pth.timeLeft')} className={cx('rounded-full px-3 py-1.5 font-mono text-[14px] font-bold tabular-nums', left < 300 ? 'bg-[#FDECEA] text-[#B42318]' : 'bg-surface-2 text-ink')}>{mm}:{ss}</span>;
}

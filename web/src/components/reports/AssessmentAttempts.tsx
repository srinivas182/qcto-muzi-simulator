import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Check, Minus, X } from 'lucide-react';
import type { AttemptsReport, CourseAssessmentAttempt, StaffPaper } from '@simuwork/core';
import { cx, Skeleton } from '../ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';

const PASS = 70;
const AREA_MIN = 50;

/**
 * U5-4a (approved preview T3): the mid-course and final assessments for the provider. Every try with its paper, questions
 * right, the real job and its mark, the time and the score; open a try to see each question, the answer and whether
 * it was right, the score by topic, and the consolidated verdict.
 */
export function AssessmentAttempts({ eid, r, consolidated }: { eid: string; r: AttemptsReport | undefined; consolidated: number | null }) {
  const { t } = useI18n();
  const list = r?.assessments ?? [];
  const [open, setOpen] = useState<string | null>(null);
  if (!r) return <Skeleton className="h-72 rounded-2xl" />;
  const current = list.find((a) => a.id === open) ?? [...list].reverse().find((a) => a.finished) ?? null;
  return (
    <div className="space-y-5">
      <p className="text-[14px] text-muted">{t('lr.rule', { pass: PASS, area: AREA_MIN })}</p>
      <div className="grid gap-5 xl:grid-cols-2">
        {(['mid', 'final'] as const).map((stage) => <Stage key={stage} stage={stage} tries={list.filter((a) => a.stage === stage)} best={r[stage]} selected={current?.id ?? null} onOpen={setOpen} />)}
      </div>
      {current ? <Paper eid={eid} a={current} consolidated={consolidated} r={r} /> : <p className="rounded-2xl border border-line bg-surface p-5 text-[14px] text-muted">{t(list.length > 0 ? 'lr.pickTry' : 'lr.noAssessments')}</p>}
    </div>
  );
}

function Stage({ stage, tries, best, selected, onOpen }: { stage: 'mid' | 'final'; tries: CourseAssessmentAttempt[]; best: AttemptsReport['mid']; selected: string | null; onOpen: (id: string) => void }) {
  const { t, locale } = useI18n();
  const passedOn = tries.find((a) => a.passed)?.attempt;
  const next = [...tries].reverse().find((a) => a.next_try_at)?.next_try_at ?? null;
  const day = (d: string) => new Date(d).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'short' });
  const last = tries.at(-1);
  return (
    <section aria-label={t(stage === 'mid' ? 'ca.mid' : 'ca.final')} className="overflow-x-auto rounded-2xl border border-line bg-surface">
      <div className="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
        <h3 className="text-[15px] font-bold text-ink">{t(stage === 'mid' ? 'ca.mid' : 'ca.final')}</h3>
        {tries.length === 0 ? <span className="text-[12px] text-muted">{t('mb.none')}</span>
          : best.passed ? <span className="rounded-full bg-[#E7F6F0] px-2.5 py-0.5 text-[12px] font-bold text-[#0B7A5C]">{t('lr.bestPassed', { n: best.best ?? 0, try: passedOn ?? 1 })}</span>
            : <span className="rounded-full bg-[#FFF1DB] px-2.5 py-0.5 text-[12px] font-bold text-[#B45309]">{next ? t('lr.notYetNext', { day: day(next) }) : t('lr.notYet')}</span>}
      </div>
      {tries.length > 0 && (
        <table className="w-full min-w-[560px] text-left text-[13px]">
          <thead className="bg-surface-2 text-[12px] text-muted"><tr>{[t('lr.try'), t('lr.date'), t('lr.paper'), t('lr.questions'), t('lr.realJob'), t('lr.timeCol'), t('lr.score')].map((h) => <th key={h} className="whitespace-nowrap px-3 py-2 font-semibold">{h}</th>)}</tr></thead>
          <tbody className="divide-y divide-line">
            {tries.map((a) => {
              const right = a.part_a.units.reduce((n, u) => n + u.right, 0);
              const asked = a.question_count ?? a.part_a.units.reduce((n, u) => n + u.asked, 0);
              const limit = Math.round((Date.parse(a.deadline_at) - Date.parse(a.started_at)) / 60000);
              return (
                <tr key={a.id} aria-selected={selected === a.id} onClick={() => onOpen(a.id)} className={cx('cursor-pointer text-ink hover:bg-surface-2/60', selected === a.id && 'bg-brand-soft/40 font-semibold')}>
                  <td className="px-3 py-2"><button type="button" className="underline-offset-2 hover:underline" onClick={() => onOpen(a.id)}>{a.attempt}</button></td>
                  <td className="whitespace-nowrap px-3 py-2">{day(a.started_at)}</td>
                  <td className="px-3 py-2 font-mono text-[12px]">{a.paper ?? '–'}</td>
                  <td className="px-3 py-2 tabular-nums">{a.a_submitted ? `${right} / ${asked}` : '–'}</td>
                  <td className="px-3 py-2">{a.part_b.jobs.map((j) => `${j.title} · ${j.score ?? 0}`).join(', ') || '–'}</td>
                  <td className="whitespace-nowrap px-3 py-2 tabular-nums">{a.minutes_taken ?? '–'} / {limit} min</td>
                  <td className={cx('whitespace-nowrap px-3 py-2 font-bold tabular-nums', a.passed ? 'text-[#0B7A5C]' : a.finished ? 'text-[#B42318]' : 'text-muted')}>{a.score === null ? '–' : `${a.score}%`} {a.passed ? '✓' : a.finished ? '✗' : ''}</td>
                </tr>
              );
            })}
          </tbody>
        </table>
      )}
      {last && last.finished && !last.passed && <p className="border-t border-line px-4 py-2.5 text-[12px] text-muted">{t('lr.failedRule', { score: last.score ?? 0, units: last.weak_units.map((u) => `T${u}`).join(', ') || '–' })}</p>}
    </section>
  );
}

function Paper({ eid, a, consolidated, r }: { eid: string; a: CourseAssessmentAttempt; consolidated: number | null; r: AttemptsReport }) {
  const { t, locale } = useI18n();
  const [all, setAll] = useState(false);
  const q = useQuery({ queryKey: ['staff-paper', eid, a.id], queryFn: async () => (await api<{ data: StaffPaper }>(`/enrolments/${eid}/course-assessments/${a.id}`)).data });
  const p = q.data;
  const when = `${new Date(a.started_at).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'short' })} ${new Date(a.started_at).toLocaleTimeString(intlLocale(locale), { hour: '2-digit', minute: '2-digit' })}`;
  const items = p ? (all ? p.items : p.items.slice(0, 8)) : [];
  const ready = (r.final.passed || (r.mid.passed && (consolidated ?? 0) >= PASS));
  return (
    <section aria-label={t('lr.paperTitle')} className="rounded-2xl border border-line bg-surface p-5">
      <p className="text-[12px] font-bold uppercase tracking-wide text-muted">{t(a.stage === 'mid' ? 'ca.mid' : 'ca.final')} · {t('lr.try')} {a.attempt} · {a.paper ?? ''} · {when}</p>
      <h3 className="mt-1 text-[18px] font-bold text-ink">{t('lr.paperTitle')}</h3>
      {!p ? <Skeleton className="mt-4 h-48 rounded-xl" /> : (
        <div className="mt-4 grid gap-5 xl:grid-cols-[3fr_2fr]">
          <div className="overflow-x-auto">
            {!p.answers_kept && <p className="mb-2 text-[12px] text-muted">{t('lr.noAnswers')}</p>}
            <table className="w-full min-w-[520px] text-left text-[13px]">
              <thead className="bg-surface-2 text-[12px] text-muted"><tr>{['Q', t('lr.topic'), t('lr.question'), t('lr.answer')].map((h) => <th key={h} className="px-2.5 py-2 font-semibold">{h}</th>)}<th className="px-2.5 py-2"><span className="sr-only">{t('lr.right')}</span></th></tr></thead>
              <tbody className="divide-y divide-line">
                {items.map((x) => (
                  <tr key={x.n} className="align-top text-ink">
                    <td className="px-2.5 py-2 tabular-nums">{x.n}</td>
                    <td className="whitespace-nowrap px-2.5 py-2">{x.outcome ?? `T${x.unit}`}</td>
                    <td className="px-2.5 py-2">{x.prompt}</td>
                    <td className="px-2.5 py-2">{x.answer ?? <span className="text-muted">{t('lr.unanswered')}</span>}{x.right === false && x.right_answer && <span className="block text-[11px] text-muted">{t('lr.rightAnswer', { a: x.right_answer })}</span>}</td>
                    <td className="px-2.5 py-2">{x.right === true ? <Check className="size-4 text-[#0B7A5C]" aria-label={t('lr.right')} /> : x.right === false ? <X className="size-4 text-[#B42318]" aria-label={t('lr.wrong')} /> : <Minus className="size-4 text-muted" aria-label={t('lr.notMarked')} />}</td>
                  </tr>
                ))}
              </tbody>
            </table>
            {p.items.length > 8 && <button type="button" onClick={() => setAll((v) => !v)} className="mt-2 text-[12px] font-semibold text-brand hover:underline">{all ? t('lr.fewer') : t('lr.allQuestions', { n: p.items.length })}</button>}
            {p.part_b.jobs.length > 0 && <p className="mt-2 text-[12px] text-muted">{t('lr.partB')}: {p.part_b.jobs.map((j) => `“${j.title}” ${j.score ?? 0}${j.seconds ? ` (${Math.round(j.seconds / 60)} min)` : ''}`).join(' · ')}</p>}
          </div>
          <div>
            <h4 className="text-[12px] font-bold uppercase tracking-wide text-muted">{t('lr.byArea')}</h4>
            <ul className="mt-2 grid gap-2">
              {p.part_a.units.map((u) => (
                <li key={u.unit} className="grid grid-cols-[1fr_120px_44px] items-center gap-3 text-[13px] text-ink">
                  <span className="truncate">T{u.unit} {p.unit_titles[String(u.unit)] ?? ''}</span>
                  <span className="h-2 overflow-hidden rounded-full bg-surface-2"><span className={cx('block h-full rounded-full', (u.percent ?? 0) >= PASS ? 'bg-[#0B7A5C]' : (u.percent ?? 0) >= AREA_MIN ? 'bg-[#B45309]' : 'bg-[#B42318]')} style={{ width: `${u.percent ?? 0}%` }} /></span>
                  <span className={cx('text-right font-bold tabular-nums', (u.percent ?? 0) < AREA_MIN && 'text-[#B42318]')}>{u.percent ?? 0}%</span>
                </li>
              ))}
            </ul>
            <div className="mt-4 rounded-xl border border-line bg-surface-2/60 p-4">
              <p className="text-[14px] font-bold text-ink">{t('mb.consolidated')}</p>
              <p className="mt-1 text-[13px] text-muted">{t('lr.verdict', { mid: r.mid.best ?? '–', final: r.final.best ?? '–', jobs: consolidated ?? '–' })} <b className={ready ? 'text-[#0B7A5C]' : 'text-[#B45309]'}>{t(ready ? 'lr.ready' : 'lr.notReady')}</b></p>
            </div>
          </div>
        </div>
      )}
    </section>
  );
}

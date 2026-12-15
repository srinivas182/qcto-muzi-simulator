import { Link } from 'react-router';
import { ArrowLeft, ArrowRight, Lock } from 'lucide-react';
import { stepNeighbours, type TopicStep } from '@simuwork/core';
import { cx } from '../ui';
import { FeedbackButton } from './FeedbackButton';
import { useI18n } from '../../lib/i18n';
import { STEP_ICON, stepHref, useStepLabel, useSteps } from '../../lib/steps';

/**
 * U1-1: "Topic 4 · step 3 of 6" with Previous and Next, on every lesson, simulator and quiz, so a learner walks the
 * course in order without hunting through tabs. Next always shows what comes next.
 */
export function StepBar({ eid, stepKey, className }: { eid: string; stepKey: string; className?: string }) {
  const { t } = useI18n();
  const steps = useSteps(eid);
  const label = useStepLabel();
  const { at, prev, next } = steps ? stepNeighbours(steps, stepKey) : { at: null, prev: null, next: null };
  if (!at) {
    return (
      <Link to={`/learn/enrolments/${eid}`} className={cx('inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink', className)}>
        <ArrowLeft className="size-4" />{t('cp.step.course')}
      </Link>
    );
  }
  const inTopic = (steps ?? []).filter((s) => s.unit === at.unit).length;
  return (
    <nav aria-label={t('cp.step.nav')} className={cx('flex flex-wrap items-center gap-2 rounded-2xl border border-line bg-surface px-3 py-2', className)}>
      {prev ? (
        <Link to={stepHref(eid, prev)} className="inline-flex items-center gap-1 rounded-xl px-2.5 py-1.5 text-[13px] font-semibold text-muted hover:bg-surface-2 hover:text-ink" aria-label={`${t('cp.step.prev')}: ${label(prev)}`}>
          <ArrowLeft className="size-4" />{t('cp.step.prev')}
        </Link>
      ) : (
        <Link to={`/learn/enrolments/${eid}`} className="inline-flex items-center gap-1 rounded-xl px-2.5 py-1.5 text-[13px] font-semibold text-muted hover:bg-surface-2 hover:text-ink">
          <ArrowLeft className="size-4" />{t('cp.step.course')}
        </Link>
      )}
      <span className="flex-1 text-center text-[12px] font-semibold text-muted">
        {at.unit > 0 ? t('cp.step.where', { unit: at.unit, n: at.index, total: inTopic }) : t('cp.step.whereMore', { n: at.index, total: inTopic })}
      </span>
      <FeedbackButton eid={eid} stepKey={at.key} activityId={at.activity} />
      {next ? <NextLink eid={eid} s={next} /> : <Link to={`/learn/enrolments/${eid}`} className="rounded-xl bg-brand px-3 py-1.5 text-[13px] font-bold text-white">{t('cp.step.done')}</Link>}
    </nav>
  );
}

/** "Next: Practice" — a locked real job says why instead. */
export function NextLink({ eid, s, big }: { eid: string; s: TopicStep; big?: boolean }) {
  const { t } = useI18n();
  const label = useStepLabel();
  const Icon = s.locked ? Lock : STEP_ICON[s.kind];
  return (
    <Link to={stepHref(eid, s)} aria-label={`${t('cp.step.next')}: ${label(s)}`}
      className={cx('inline-flex min-w-0 items-center gap-1.5 rounded-xl bg-brand font-bold text-white hover:brightness-110', big ? 'px-5 py-3 text-[15px]' : 'px-3 py-1.5 text-[13px]')}>
      <Icon className="size-4 shrink-0" />
      <span className="truncate">{t('cp.step.next')}: {t(`cp.step.${s.kind}`)}</span>
      <ArrowRight className="size-4 shrink-0" />
    </Link>
  );
}

/** The Next button for the end of a step (a finished lesson, run or quiz). */
export function NextStep({ eid, stepKey }: { eid: string; stepKey: string }) {
  const steps = useSteps(eid);
  if (!steps) return null;
  const { next } = stepNeighbours(steps, stepKey);
  return next ? <NextLink eid={eid} s={next} big /> : null;
}

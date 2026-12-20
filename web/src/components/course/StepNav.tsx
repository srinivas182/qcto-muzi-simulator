import { Link } from 'react-router';
import { ArrowLeft, ArrowRight, Lock } from 'lucide-react';
import { stepNeighbours, type TopicStep } from '@simuwork/core';
import { cx } from '../ui';
import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { ListTree, MessageSquareText, X } from 'lucide-react';
import { ContentsDrawer } from './ContentsDrawer';
import { FeedbackButton } from './FeedbackButton';
import { ReviewBanner, ReviewPanel, reviewMode } from './ReviewPanel';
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
  const [review] = useState(reviewMode.get);
  const [contents, setContents] = useState(false); // OB-6: the whole course, one tap away
  // Open beside the step when the screen has room; otherwise one tap on "Give feedback on this step".
  const [panel, setPanel] = useState(() => typeof window !== 'undefined' && window.innerWidth >= 1280);
  // While the panel is open on a wide screen the page makes room for it, so it never covers the step.
  useEffect(() => {
    if (!review || !panel || window.innerWidth < 1024) return;
    const root = document.documentElement;
    root.style.paddingRight = '384px';
    return () => { root.style.paddingRight = ''; };
  }, [review, panel]);
  const { at, prev, next } = steps ? stepNeighbours(steps, stepKey) : { at: null, prev: null, next: null };
  if (!at) {
    return (
      <Link to={`/learn/enrolments/${eid}`} className={cx('inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink', className)}>
        <ArrowLeft className="size-4" />{t('cp.step.course')}
      </Link>
    );
  }
  const topic = (steps ?? []).filter((s) => s.unit === at.unit);
  const inTopic = topic.length;
  const topics = new Set((steps ?? []).filter((s) => s.unit > 0).map((s) => s.unit)).size;
  return (
    <>
    {/* U5-4c (preview R1): in review mode, a banner, and the feedback panel beside the step. */}
    {review && <ReviewBanner eid={eid} topics={topics} />}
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
      <button type="button" onClick={() => setContents(true)} aria-haspopup="dialog" title={t('ob6.contents')}
        className="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl px-2 py-1.5 text-[12px] font-semibold text-muted hover:bg-surface-2 hover:text-ink">
        <ListTree className="size-4 shrink-0" aria-hidden />
        <span>{at.unit > 0 ? t('cp.step.where', { unit: at.unit, n: at.index, total: inTopic }) : t('cp.step.whereMore', { n: at.index, total: inTopic })}</span>
      </button>
      {!review && <FeedbackButton eid={eid} stepKey={at.key} activityId={at.activity} />}
      {next ? <NextLink eid={eid} s={next} /> : <Link to={`/learn/enrolments/${eid}`} className="rounded-xl bg-brand px-3 py-1.5 text-[13px] font-bold text-white">{t('cp.step.done')}</Link>}
    </nav>
    <ContentsDrawer eid={eid} at={at.key} open={contents} onClose={() => setContents(false)} />
    {/* A portal: the page's entrance animation would otherwise pin the "fixed" panel inside the step. */}
    {review && typeof document !== 'undefined' && createPortal((panel ? (
      <div className="fixed inset-x-2 bottom-2 z-40 max-h-[75dvh] overflow-y-auto rounded-2xl shadow-2xl lg:inset-x-auto lg:bottom-auto lg:right-4 lg:top-20 lg:max-h-[calc(100dvh-6rem)] lg:w-[360px]">
        <button type="button" onClick={() => setPanel(false)} aria-label={t('rv2.hide')} className="absolute right-3 top-3 z-10 rounded-lg p-1 text-muted hover:bg-surface-2"><X className="size-4" /></button>
        <ReviewPanel eid={eid} step={at} topic={topic} />
      </div>
    ) : (
      <button type="button" onClick={() => setPanel(true)} className="fixed bottom-24 right-4 z-30 inline-flex items-center gap-2 rounded-full bg-[#3730A3] px-4 py-2.5 text-[14px] font-semibold text-white shadow-xl"><MessageSquareText className="size-4" />{t('rv2.title')}</button>
    )), document.body)}
    </>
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

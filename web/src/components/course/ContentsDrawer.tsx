import { Link } from 'react-router';
import { Check, Lock } from 'lucide-react';
import type { TopicStep } from '@simuwork/core';
import { Drawer, cx } from '../ui';
import { useI18n } from '../../lib/i18n';
import { STEP_ICON, STEP_TONE, stepHref, useSteps, useTopicTitles } from '../../lib/steps';

/**
 * OB-6 (Srini: "learners are lost when a simulator opens on its own page"): the whole course, one tap away from any
 * lesson, simulator or quiz. Topics in order, each step with what it is and whether it is done; "you are here" marked.
 */
export function ContentsDrawer({ eid, at, open, onClose, onGo }: { eid: string; at: string | null; open: boolean; onClose: () => void; /** May stop the move (a real job asks first). */ onGo?: () => boolean }) {
  const { t } = useI18n();
  const steps = useSteps(eid) ?? [];
  const titles = useTopicTitles(eid);
  const units = [...new Set(steps.map((s) => s.unit))];
  const done = steps.filter((s) => s.done).length;
  return (
    <Drawer open={open} onClose={onClose} title={t('ob6.contents')} subtitle={t('ob6.contentsLead', { done, n: steps.length })}>
      <ol className="space-y-4">
        {units.map((u) => {
          const list = steps.filter((s) => s.unit === u);
          const here = list.some((s) => s.key === at);
          return (
            <li key={u}>
              <p className={cx('mb-1 text-[13px] font-bold', here ? 'text-brand' : 'text-ink')}>{u > 0 ? `${u}. ${titles.get(u) ?? t('pth.unit', { n: u })}` : t('pth.more')}
                <span className="ml-2 font-normal text-muted">{t('cp.step.count', { done: list.filter((s) => s.done).length, n: list.length })}</span></p>
              <ol className="overflow-hidden rounded-xl border border-line">
                {list.map((s) => <Row key={s.key} eid={eid} s={s} current={s.key === at} onGo={(e) => { if (onGo && !onGo()) { e.preventDefault(); return; } onClose(); }} />)}
              </ol>
            </li>
          );
        })}
      </ol>
    </Drawer>
  );
}

function Row({ eid, s, current, onGo }: { eid: string; s: TopicStep; current: boolean; onGo: (e: { preventDefault: () => void }) => void }) {
  const { t } = useI18n();
  const Icon = s.locked ? Lock : STEP_ICON[s.kind];
  return (
    <li className="border-b border-line last:border-0">
      <Link to={stepHref(eid, s)} onClick={onGo} aria-current={current ? 'step' : undefined}
        className={cx('flex items-center gap-2.5 px-3 py-2 text-[13px] hover:bg-surface-2', current && 'bg-brand-soft font-bold text-brand', s.locked && 'text-muted')}>
        <span className={cx('grid size-6 shrink-0 place-items-center rounded-md', STEP_TONE[s.kind])} aria-hidden><Icon className="size-3.5" /></span>
        <span className="min-w-0 flex-1">
          <span className="block text-[11px] font-semibold text-muted">{t(`cp.step.${s.kind}`)}{current ? ` · ${t('ob6.youAreHere')}` : ''}</span>
          <span className="block truncate">{s.kind === 'quiz' ? t('cp.step.quiz') : s.title}</span>
        </span>
        {s.done ? <Check className="size-4 shrink-0 text-[#0B7A5C]" aria-label={t('lp.status.done')} /> : <span className="shrink-0 text-[11px] text-muted">{s.minutes}m</span>}
      </Link>
    </li>
  );
}

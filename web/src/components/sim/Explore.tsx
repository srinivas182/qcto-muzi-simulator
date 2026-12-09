import { lazy, Suspense, useMemo, useState } from 'react';
import { Info, MousePointerClick, Rows3, X } from 'lucide-react';
import { objectLabel, SCENE_INFO, startRun, touchable, type ScenarioContent } from '@simuwork/core';
import { Button, cx } from '../ui';
import { useI18n } from '../../lib/i18n';
import { canWebGL } from '../../lib/webgl';
import { partInfo } from '../../sim/partInfo';

const Scene3D = lazy(() => import('./Scene3D'));

/** Whether a scenario has a workbench to explore (desk and conversation kits don't). */
export const canExplore = (content: ScenarioContent): boolean => (SCENE_INFO[content.scene]?.kit ?? 'bench') === 'bench';

/**
 * W10 "Explore the bench": free play before the guided run. Turn the 3D bench and tap anything: it lights up with
 * its name and what it is for. No steps, no score, nothing saved. Without 3D, the same parts as a list.
 */
export function Explore({ content, onGuided, onClose }: { content: ScenarioContent; onGuided: () => void; onClose: () => void }) {
  const { t, locale } = useI18n();
  const scene = useMemo(() => startRun(content, 'practice').scene, [content]);
  const [picked, setPicked] = useState<string | null>(null);
  const [seen, setSeen] = useState<Set<string>>(new Set());
  const three = canWebGL();
  const [list, setList] = useState(!three);
  const all = touchable(content);
  const pick = (id: string) => { setPicked(id); setSeen((s) => new Set(s).add(id)); };
  const name = (id: string) => objectLabel(content.scene, id, locale);
  const info = picked ? partInfo(content.scene, picked) : null;

  return (
    <div className="flex flex-col gap-3">
      <div className="flex flex-wrap items-center gap-2 text-[13px] text-muted">
        <span className="font-semibold text-ink">{t('sim.explore.count', { n: seen.size, total: all.length })}</span>
        <span className="h-1.5 flex-1 overflow-hidden rounded-full bg-line"><span className="block h-full bg-brand transition-[width]" style={{ width: `${(100 * seen.size) / Math.max(1, all.length)}%` }} /></span>
        <Button size="sm" variant="ghost" icon={<X className="size-4" />} onClick={onClose}>{t('sim.quit')}</Button>
      </div>
      <div className="rounded-2xl bg-nav p-4 text-white">
        <p className="text-[17px] font-semibold leading-snug">{t('sim.explore.lead')}</p>
      </div>
      {three && (
        <div className="relative h-[min(58vh,100vw)] max-h-[640px] min-h-[320px] overflow-hidden rounded-2xl border border-line sm:h-[52vh]">
          <Suspense fallback={<div className="grid h-full place-items-center text-[14px] text-muted">{t('sim.loading3d')}</div>}>
            <Scene3D sceneId={content.scene} scene={scene} holding={null} effect={null} onTap={pick} label={t('sim.explore.lead')} guide={picked} />
          </Suspense>
        </div>
      )}
      <div aria-live="polite" className={cx('rounded-xl border px-4 py-3', picked ? 'border-[#F59E0B] bg-[#FFF8E6]' : 'border-line bg-surface')}>
        {picked ? (
          <>
            <p className="flex items-center gap-2 text-[16px] font-bold text-ink"><Info className="size-4 text-[#B45309]" />{name(picked)}</p>
            {info && <p className="mt-1 text-[14px] leading-relaxed text-ink/85">{info}</p>}
          </>
        ) : <p className="flex items-center gap-2 text-[14px] text-muted"><MousePointerClick className="size-4" />{t(three ? 'sim.explore.tap3d' : 'sim.explore.tapList')}</p>}
      </div>
      {three && <button type="button" aria-expanded={list} onClick={() => setList((v) => !v)} className="inline-flex h-9 items-center gap-1.5 self-start rounded-lg border border-line px-3 text-[13px] font-semibold text-ink"><Rows3 className="size-4" />{t(list ? 'sim.partsHide' : 'sim.partsShow')}</button>}
      {list && <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
        {all.map((id) => (
          <button key={id} type="button" onClick={() => pick(id)} aria-pressed={picked === id}
            className={cx('flex min-h-[48px] items-center rounded-xl border-[1.5px] px-3 py-2 text-left text-[13px] font-semibold text-ink', picked === id ? 'border-[#F59E0B] bg-[#FFF8E6]' : seen.has(id) ? 'border-line bg-surface-2' : 'border-line bg-surface hover:border-brand')}>
            {name(id)}
          </button>
        ))}
      </div>}
      <div className="flex flex-wrap items-center gap-2 rounded-xl bg-surface-2 px-4 py-3">
        <p className="min-w-0 flex-1 text-[14px] text-ink">{t('sim.explore.next')}</p>
        <Button onClick={onGuided}>{t('sim.showMe')}</Button>
      </div>
    </div>
  );
}

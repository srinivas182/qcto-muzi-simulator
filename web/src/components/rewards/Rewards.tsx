import { useEffect, useState } from 'react';
import { Link } from 'react-router';
import { Award, BadgeCheck, Briefcase, CalendarCheck, Flame, HeartHandshake, Rocket, ShieldCheck, Sparkles, Star, Target, Trophy, Wrench } from 'lucide-react';
import { levelProgress, type BadgeId, type RewardLevel, type RewardSummary } from '@simuwork/core';
import { cx } from '../ui';
import { useI18n } from '../../lib/i18n';
import { prefersReducedMotion } from '../../sim/motion';
import { play } from '../../sim/audio';

/**
 * Rewards on screen (Sprint W3.3): stars, the level ring, the streak flame, the weekly goal, badges and the finish
 * celebration. Pure presentation over the server's numbers; motion is skipped for people who ask for less.
 */

/** Three stars, filled up to `n`; with `pop` they appear one after another with a chime. */
export function Stars({ n, size = 'md', pop = false, label }: { n: number; size?: 'sm' | 'md' | 'lg'; pop?: boolean; label?: string }) {
  const { t } = useI18n();
  const [shown, setShown] = useState(pop && !prefersReducedMotion() ? 0 : n);
  useEffect(() => {
    if (!pop || prefersReducedMotion() || n === 0) return;
    const timers = Array.from({ length: n }, (_, i) => setTimeout(() => { setShown(i + 1); if (sounds()) play(['chime']); }, 350 + i * 380));
    return () => timers.forEach(clearTimeout);
  }, [n, pop]);
  const px = size === 'lg' ? 'size-12' : size === 'md' ? 'size-6' : 'size-4';
  return (
    <span role="img" aria-label={label ?? t('rw.starsOf', { n })} className="inline-flex items-center gap-1">
      {[1, 2, 3].map((i) => (
        <Star key={i} aria-hidden className={cx(px, 'transition-all duration-300', i <= shown ? 'scale-100 fill-[#F5B301] text-[#F5B301] drop-shadow' : 'scale-90 fill-transparent text-line', pop && i === shown && 'animate-[sw-pop_.4s_ease-out]')} />
      ))}
    </span>
  );
}

/** A ring that fills with progress through the level, the level number inside. */
export function LevelRing({ xp, level, size = 64 }: { xp: number; level: RewardLevel; size?: number }) {
  const r = size / 2 - 5;
  const c = 2 * Math.PI * r;
  const p = levelProgress(xp, level);
  return (
    <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`} aria-hidden className="shrink-0">
      <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke="currentColor" strokeOpacity={0.15} strokeWidth={6} />
      <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke="#F5B301" strokeWidth={6} strokeLinecap="round"
        strokeDasharray={c} strokeDashoffset={c * (1 - p)} transform={`rotate(-90 ${size / 2} ${size / 2})`} style={{ transition: 'stroke-dashoffset .8s ease' }} />
      <text x="50%" y="54%" textAnchor="middle" dominantBaseline="middle" fontSize={size / 3} fontWeight={800} fill="currentColor">{level.number}</text>
    </svg>
  );
}

/** The strip on a programme card: level, XP, streak, weekly goal and stars, linking to the full rewards page. */
export function RewardStrip({ r, eid }: { r: RewardSummary; eid: string }) {
  const { t } = useI18n();
  return (
    <Link to={`/learn/enrolments/${eid}/rewards`} className="mt-5 flex flex-wrap items-center gap-x-5 gap-y-3 rounded-2xl border border-line bg-surface-2 px-4 py-3 text-ink hover:border-brand">
      <span className="flex items-center gap-3">
        <LevelRing xp={r.xp} level={r.level} size={52} />
        <span>
          <span className="block text-[15px] font-bold">{t(`rw.level.${r.level.id}`)}</span>
          <span className="block text-[12px] text-muted">{r.level.next === null ? t('rw.xpTop', { xp: r.xp }) : t('rw.xpOf', { xp: r.xp, next: r.level.next })}</span>
        </span>
      </span>
      <span className="flex items-center gap-1.5 text-[14px] font-semibold" title={t('rw.streakHelp')}>
        <Flame aria-hidden className={cx('size-5', r.streak.days > 0 ? 'fill-[#FF7A1A] text-[#FF7A1A]' : 'text-muted')} />
        {t('rw.streak', { n: r.streak.days })}
      </span>
      <span className="flex min-w-32 flex-1 items-center gap-2 text-[13px]">
        <Target aria-hidden className="size-4 text-brand" />
        <span className="flex-1">
          <span className="block font-semibold">{t('rw.week', { done: Math.min(r.week.done, r.week.goal), goal: r.week.goal })}</span>
          <span className="mt-1 block h-1.5 overflow-hidden rounded-full bg-line"><span className="block h-full rounded-full bg-brand transition-all" style={{ width: `${Math.min(100, (100 * r.week.done) / Math.max(1, r.week.goal))}%` }} /></span>
        </span>
      </span>
      <span className="flex items-center gap-1.5 text-[14px] font-semibold"><Star aria-hidden className="size-5 fill-[#F5B301] text-[#F5B301]" />{t('rw.starsCount', { n: r.stars.earned, max: r.stars.max })}</span>
    </Link>
  );
}

export const BADGE_ICON: Record<BadgeId, typeof Award> = {
  first_run: Rocket, three_stars: Star, first_time_fix: Wrench, real_job: Briefcase, safety_first: ShieldCheck,
  customer_champion: HeartHandshake, streak_7: Flame, job_ready: BadgeCheck, always_there: CalendarCheck,
};

export function BadgeTile({ id, earned }: { id: BadgeId; earned: boolean }) {
  const { t } = useI18n();
  const Icon = BADGE_ICON[id];
  return (
    <div className={cx('flex flex-col items-center rounded-2xl border p-4 text-center', earned ? 'border-[#F5B301]/50 bg-[#FFF8E1]' : 'border-line bg-surface opacity-70')}>
      <span className={cx('grid size-14 place-items-center rounded-full', earned ? 'bg-[#F5B301] text-white shadow-md' : 'bg-surface-2 text-muted')}><Icon className="size-7" aria-hidden /></span>
      <span className="mt-2 text-[14px] font-bold text-ink">{t(`rw.badge.${id}`)}</span>
      <span className="mt-0.5 text-[12px] text-muted">{t(`rw.badgeHow.${id}`)}</span>
      <span className="sr-only">{t(earned ? 'rw.earned' : 'rw.notYet')}</span>
    </div>
  );
}

/** Confetti: a burst of coloured pieces that fall once, drawn with CSS. Skipped with reduced motion. */
export function Confetti() {
  const [pieces] = useState(() => Array.from({ length: 36 }, (_, i) => ({
    left: Math.random() * 100, delay: Math.random() * 0.4, dur: 1.4 + Math.random() * 0.9, rot: Math.random() * 360,
    c: ['#F5B301', '#2563EB', '#16A34A', '#DC2626', '#9333EA', '#F97316'][i % 6]!,
  })));
  if (prefersReducedMotion()) return null;
  return (
    <div aria-hidden className="pointer-events-none fixed inset-x-0 top-0 z-50 h-0">
      {pieces.map((p, i) => <span key={i} className="absolute top-0 block h-3 w-2 rounded-sm" style={{ left: `${p.left}%`, background: p.c, transform: `rotate(${p.rot}deg)`, animation: `sw-fall ${p.dur}s ${p.delay}s ease-in forwards` }} />)}
    </div>
  );
}

/** The XP gained, counting up. */
export function XpGain({ from, to }: { from: number; to: number }) {
  const { t } = useI18n();
  const [v, setV] = useState(prefersReducedMotion() ? to : from);
  useEffect(() => {
    if (prefersReducedMotion() || to <= from) { setV(to); return; }
    const start = performance.now();
    let raf = 0;
    const tick = (now: number) => { const k = Math.min(1, (now - start) / 900); setV(Math.round(from + (to - from) * k)); if (k < 1) raf = requestAnimationFrame(tick); };
    raf = requestAnimationFrame(tick);
    return () => cancelAnimationFrame(raf);
  }, [from, to]);
  return <span className="inline-flex items-center gap-1 rounded-full bg-[#FFF8E1] px-3 py-1 text-[14px] font-bold text-[#8A5A00]"><Sparkles className="size-4" aria-hidden />{t('rw.xpGained', { n: Math.max(0, v - from) })}</span>;
}

export function LevelUp({ level }: { level: RewardLevel }) {
  const { t } = useI18n();
  return (
    <div role="status" className="flex items-center gap-3 rounded-2xl bg-gradient-to-r from-[#F5B301] to-[#F97316] px-4 py-3 text-white shadow-lg">
      <Trophy className="size-8 shrink-0" aria-hidden />
      <span><span className="block text-[12px] font-bold uppercase tracking-wide text-white/90">{t('rw.levelUp')}</span><span className="block text-[18px] font-extrabold">{t(`rw.level.${level.id}`)}</span></span>
    </div>
  );
}

/** Sounds follow the simulator's sound switch (on unless the learner turned it off). */
function sounds(): boolean {
  try { return localStorage.getItem('sw.sim.sound') !== 'off'; } catch { return true; }
}

import { useEffect, useRef } from 'react';
import { Headset, Store } from 'lucide-react';
import { moodOf, transcriptOf, type SimState } from '@simuwork/core';
import { useI18n } from '../../lib/i18n';
import { cx } from '../ui';

const MOODS = ['sim.talk.mood0', 'sim.talk.mood1', 'sim.talk.mood2', 'sim.talk.mood3', 'sim.talk.mood4'] as const;

/**
 * The conversation kit (Sprint 6.3): what has been said, what the customer says now, and how they feel.
 *
 * The replies themselves are the step's choices, shown by the runner below this panel. The face is drawn, not a
 * photo or a character: its mouth and brows follow the mood, and the mood is also written out for screen readers.
 */
export function Talk({ scene, state, line }: { scene: string; state: SimState; line: string | null }) {
  const { t } = useI18n();
  const mood = moodOf(state);
  const said = transcriptOf(state);
  const Icon = scene === 'phone-call' ? Headset : Store;
  // 20 Dec 2026 (Srini): after a reply, the newest lines show at once: the chat scrolls to its end, and the page
  // brings the chat's end (and the reply box under it) into view, without the learner scrolling.
  const list = useRef<HTMLOListElement>(null);
  const count = said.length + (line ? 1 : 0) + (said.at(-1)?.answer ? 1 : 0);
  useEffect(() => {
    const el = list.current;
    if (!el || count === 0) return;
    el.scrollTop = el.scrollHeight;
    el.lastElementChild?.scrollIntoView?.({ block: 'nearest', behavior: 'smooth' });
  }, [count, line]);
  return (
    <div className="rounded-2xl border border-line bg-surface p-3">
      {/* C5: the agent's desk during the call, headset on (a 10 KB photo of the 3D desk). */}
      {scene === 'phone-call' && <img src="/scenes/stills/agent-live.webp" alt={t('sim.talk.liveAlt')} width={960} height={400} loading="lazy" className="mb-3 h-24 w-full rounded-xl object-cover sm:h-32" />}
      <div className="mb-3 flex items-center gap-3">
        <Face mood={mood} />
        <div className="min-w-0 flex-1">
          <p className="flex items-center gap-1.5 text-[14px] font-bold text-ink"><Icon className="size-4 text-brand" />{t(scene === 'phone-call' ? 'sim.talk.call' : 'sim.talk.counter')}</p>
          <p className="text-[13px] text-muted" aria-live="polite">{t('sim.talk.feels', { mood: t(MOODS[mood + 2] ?? 'sim.talk.mood2') })}</p>
        </div>
      </div>
      <ol ref={list} className="flex max-h-[38vh] flex-col gap-2 overflow-y-auto scroll-smooth" aria-label={t('sim.talk.transcript')}>
        {said.map((x) => (
          <li key={x.step} className="contents">
            {x.customer && <Bubble who="customer" label={t('sim.talk.customer')}>{x.customer}</Bubble>}
            <Bubble who="you" label={t('sim.talk.you')}>{x.reply}</Bubble>
            {x.answer && <Bubble who="customer" label={t('sim.talk.customer')}>{x.answer}</Bubble>}
          </li>
        ))}
        {line && <li className="contents"><Bubble who="customer" label={t('sim.talk.customer')} now>{line}</Bubble></li>}
      </ol>
    </div>
  );
}

function Bubble({ who, label, now, children }: { who: 'customer' | 'you'; label: string; now?: boolean; children: string }) {
  return (
    <p className={cx('max-w-[85%] rounded-2xl px-3 py-2 text-[15px] leading-snug', who === 'you' ? 'self-end rounded-br-md bg-brand text-white' : 'self-start rounded-bl-md bg-surface-2 text-ink', now && 'ring-2 ring-brand/40')}>
      <span className="sr-only">{label}: </span>{children}
    </p>
  );
}

/** A simple drawn face: mood -2 (angry) to 2 (happy). */
export function Face({ mood }: { mood: number }) {
  const curve = mood * 4; // mouth: up for happy, down for angry
  const brow = mood < 0 ? -mood * 2 : 0;
  const fill = ['#FCA5A5', '#FCD34D', '#E5E7EB', '#A7F3D0', '#6EE7B7'][mood + 2];
  return (
    <svg viewBox="0 0 48 48" className="size-12 shrink-0" aria-hidden="true">
      <circle cx="24" cy="24" r="22" fill={fill} />
      <circle cx="17" cy="20" r="2.6" fill="#1F2937" />
      <circle cx="31" cy="20" r="2.6" fill="#1F2937" />
      <path d={`M12 ${13 - brow} L21 ${13 + brow}`} stroke="#1F2937" strokeWidth="2" strokeLinecap="round" />
      <path d={`M36 ${13 - brow} L27 ${13 + brow}`} stroke="#1F2937" strokeWidth="2" strokeLinecap="round" />
      <path d={`M15 32 Q24 ${32 + curve} 33 32`} stroke="#1F2937" strokeWidth="2.4" fill="none" strokeLinecap="round" />
    </svg>
  );
}

import { useEffect, useMemo, useRef, useState } from 'react';
import { Box, CheckCircle2, Headphones, Layers, Lightbulb, Sparkles, Square, Volume2, XCircle } from 'lucide-react';
import { Explainer } from '../course/Explainer';
import { AvatarIntro } from '../course/Narrator';
import { FlipCard } from '../course/FlipCard';
import { lessonReading, shuffledOrder, withoutSpareIntro, type ContentAssetItem, type LessonBlock } from '@simuwork/core';
import { hasDeviceVoice, readParts } from '../../sim/audio';
import { prefersReducedMotion } from '../../sim/motion';
import { Markdown } from '../Markdown';
import { cx } from '../ui';
import { useI18n } from '../../lib/i18n';

/**
 * Renders a lesson's blocks. Used by Course Studio's live preview and by the learner's course player.
 * Built for small screens and little data: on data saver, video becomes its text and narration stays text.
 */
export function LessonView({ blocks: given, assets, scenarios, dataSaver = false, onAnswer, onTry, audio, locale, readAloud = false, paged = false, minutes }: {
  blocks: LessonBlock[];
  assets: Record<string, ContentAssetItem>;
  scenarios?: Record<string, string>;
  dataSaver?: boolean;
  onAnswer?: (blockId: string, correct: boolean) => void;
  onTry?: (code: string) => void;
  /** Natural voice clips per block (W2.4); blocks without clips are read by the device voice. */
  audio?: Record<string, string[]>;
  locale?: string;
  /** Show "Read to me" (the learner's player; not the studio preview). */
  readAloud?: boolean;
  /** SL-3: the learner's player shows the plan first, then one part at a time with Back and Next. */
  paged?: boolean;
  minutes?: number;
}) {
  const blocks = useMemo(() => withoutSpareIntro(given), [given]);
  const { t, locale: appLocale } = useI18n();
  // On data saver the device's own voice reads (costs no data), unless the device has no voice for the language:
  // then the natural clips are worth their few kilobytes, or the learner would hear nothing.
  const lang = locale ?? appLocale;
  const parts = useMemo(() => lessonReading(blocks, dataSaver && hasDeviceVoice(lang) ? {} : audio), [blocks, audio, dataSaver, lang]);
  const [current, setCurrent] = useState<string | null>(null);
  const stop = useRef<(() => void) | null>(null);
  const refs = useRef<Record<string, HTMLDivElement | null>>({});
  useEffect(() => () => stop.current?.(), []);

  const readFrom = (blockId: string) => {
    stop.current?.();
    const from = Math.max(0, parts.findIndex((p) => p.blockId === blockId));
    const list = parts.slice(from);
    stop.current = readParts(list, lang, (i) => {
      const id = i < 0 ? null : list[i]!.blockId;
      setCurrent(id);
      if (id) refs.current[id]?.scrollIntoView?.({ block: 'center', behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
    });
  };
  const readable = new Set(parts.map((p) => p.blockId));
  const shown = blocks.filter((b) => !(b.type === 'check' && b.bank));
  const [page, setPage] = useState(0);
  const at = Math.min(page, Math.max(0, shown.length - 1));
  // Reading aloud turns the pages with it, so the learner sees what is being read.
  const [followed, setFollowed] = useState<string | null>(null);
  if (current !== followed) {
    setFollowed(current);
    const i = paged && current ? shown.findIndex((b) => b.id === current) : -1;
    if (i >= 0) setPage(i);
  }
  const visible = paged ? shown.slice(at, at + 1) : shown;
  const top = useRef<HTMLDivElement | null>(null);
  const turn = (to: number) => { stop.current?.(); setPage(to); top.current?.scrollIntoView?.({ block: 'start', behavior: prefersReducedMotion() ? 'auto' : 'smooth' }); };
  // "You learned" (W4): the lesson's key points again at the end, so something stays behind.
  const learned = readAloud ? blocks.flatMap((b) => (b.type === 'keypoints' ? b.items : [])).slice(0, 6) : [];

  return (
    <div className="space-y-4" ref={top}>
      {paged && at === 0 && <LessonPlan blocks={shown} minutes={minutes} />}
      {paged && shown.length > 1 && (
        <div className="flex items-center gap-3 text-[13px] text-muted">
          <span className="font-semibold text-ink">{t('sl.part', { n: at + 1, total: shown.length })}</span>
          <span className="h-1.5 flex-1 overflow-hidden rounded-full bg-line"><span className="block h-full rounded-full bg-brand transition-[width]" style={{ width: `${(100 * (at + 1)) / shown.length}%` }} /></span>
        </div>
      )}
      {readAloud && parts.length > 0 && (
        <div className="flex items-center gap-3 rounded-2xl bg-surface-2 px-4 py-2.5">
          <Headphones className="size-5 shrink-0 text-brand" />
          <span className="flex-1 text-[14px] text-ink">{t(current ? 'lv.reading' : 'lv.readHint')}</span>
          {current
            ? <button type="button" onClick={() => stop.current?.()} className="inline-flex items-center gap-1.5 rounded-full bg-ink px-3.5 py-1.5 text-[13px] font-semibold text-surface"><Square className="size-3.5" />{t('lv.stopReading')}</button>
            : <button type="button" onClick={() => readFrom(parts[0]!.blockId)} className="inline-flex items-center gap-1.5 rounded-full bg-brand px-3.5 py-1.5 text-[13px] font-semibold text-white"><Volume2 className="size-4" />{t('lv.readToMe')}</button>}
        </div>
      )}
      {visible.map((b) => (
        <div key={b.id} ref={(el) => { refs.current[b.id] = el; }} data-reading={current === b.id || undefined}
          className={cx('relative rounded-2xl transition', current === b.id && 'bg-brand/5 ring-2 ring-brand/40 ring-offset-4 ring-offset-surface')}>
          {readAloud && readable.has(b.id) && current !== b.id && (
            <button type="button" onClick={() => readFrom(b.id)} aria-label={t('lv.readFromHere')} title={t('lv.readFromHere')}
              className="absolute -right-1 -top-1 z-10 flex size-8 items-center justify-center rounded-full bg-surface text-muted shadow-sm ring-1 ring-line hover:text-brand">
              <Volume2 className="size-4" />
            </button>
          )}
          <Block b={b} assets={assets} scenarios={scenarios ?? {}} dataSaver={dataSaver} onAnswer={onAnswer} onTry={onTry} clips={dataSaver && hasDeviceVoice(lang) ? [] : audio?.[b.id] ?? []} lang={lang} silent={!readAloud} />
        </div>
      ))}
      {paged && shown.length > 1 && (
        <div className="flex gap-2">
          {at > 0 && <button type="button" onClick={() => turn(at - 1)} className="h-12 rounded-xl border border-line px-4 text-[15px] font-semibold text-ink hover:bg-surface-2">{t('sl.back')}</button>}
          {at < shown.length - 1 && (
            <button type="button" onClick={() => turn(at + 1)} className="h-12 flex-1 rounded-xl bg-brand px-4 text-[16px] font-bold text-white hover:brightness-110">
              {t('sl.next', { what: t(partName(shown[at + 1]!)) })}
            </button>
          )}
        </div>
      )}
      {learned.length > 0 && (!paged || at === shown.length - 1) && (
        <section aria-labelledby="you-learned" className="rounded-2xl bg-nav p-5 text-white">
          <h2 id="you-learned" className="flex items-center gap-2 text-[16px] font-bold"><Sparkles className="size-5 text-[#FFD45C]" />{t('lv.youLearned')}</h2>
          <ul className="mt-3 space-y-2">{learned.map((x, k) => <li key={k} className="flex gap-2 text-[15px] text-white/90"><CheckCircle2 className="mt-0.5 size-4 shrink-0 text-[#6FD49A]" />{x}</li>)}</ul>
        </section>
      )}
    </div>
  );
}

/** SL-3: what kind of part comes next, for the Next button ("Next: a question"). */
function partName(b: LessonBlock): 'sl.kind.watch' | 'sl.kind.question' | 'sl.kind.steps' | 'sl.kind.mistakes' | 'sl.kind.cards' | 'sl.kind.try' | 'sl.kind.read' {
  switch (b.type) {
    case 'video': case 'classroom': case 'avatar': case 'explainer': case 'narration': return 'sl.kind.watch';
    case 'check': return 'sl.kind.question';
    case 'keypoints': return 'sl.kind.steps';
    case 'mistakes': return 'sl.kind.mistakes';
    case 'cards': return 'sl.kind.cards';
    case 'try': return 'sl.kind.try';
    default: return 'sl.kind.read';
  }
}

/**
 * SL-3 (Srini, 22 Dec 2026: "not sure what should i do with this lesson"): the lesson's plan before it starts, so the
 * learner knows what to do: watch or listen, learn the points, answer the questions, try it in a job.
 */
function LessonPlan({ blocks, minutes }: { blocks: LessonBlock[]; minutes?: number }) {
  const { t } = useI18n();
  const watch = blocks.some((b) => ['video', 'classroom', 'avatar', 'explainer', 'narration'].includes(b.type));
  const points = blocks.reduce((n, b) => n + (b.type === 'keypoints' ? b.items.length : b.type === 'mistakes' ? b.wrongs.length : 0), 0);
  const questions = blocks.filter((b) => b.type === 'check').length;
  const tryIt = blocks.some((b) => b.type === 'try');
  const rows = [
    watch && t('sl.plan.watch'),
    points > 0 && t('sl.plan.learn', { n: points }),
    blocks.some((b) => b.type === 'text') && points === 0 && t('sl.plan.read'),
    questions > 0 && t(questions === 1 ? 'sl.plan.question' : 'sl.plan.questions', { n: questions }),
    tryIt && t('sl.plan.try'),
  ].filter((x): x is string => !!x);
  if (rows.length === 0) return null;
  return (
    <section aria-labelledby="sl-plan" className="rounded-2xl border border-line bg-surface p-4">
      <h2 id="sl-plan" className="text-[15px] font-bold text-ink">{minutes ? t('sl.plan.titleMin', { n: minutes }) : t('sl.plan.title')}</h2>
      <ol className="mt-3 space-y-2">
        {rows.map((r, i) => (
          <li key={i} className="flex items-center gap-3 rounded-xl bg-surface-2 px-3 py-2.5 text-[15px] text-ink">
            <span className="grid size-7 shrink-0 place-items-center rounded-full bg-brand text-[13px] font-bold text-white">{i + 1}</span>{r}
          </li>
        ))}
      </ol>
    </section>
  );
}

function Block({ b, assets, scenarios, dataSaver, onAnswer, onTry, clips = [], lang = 'en', silent = false }: {
  b: LessonBlock; assets: Record<string, ContentAssetItem>; scenarios: Record<string, string>; dataSaver: boolean;
  onAnswer?: (blockId: string, correct: boolean) => void; onTry?: (code: string) => void; clips?: string[]; lang?: string; silent?: boolean;
}) {
  const { t } = useI18n();
  switch (b.type) {
    case 'text':
      return <div className="text-[15px] leading-relaxed text-ink"><Markdown source={b.body} /></div>;
    case 'keypoints':
      return (
        <ul className="space-y-2">
          {b.items.map((item, i) => (
            <li key={i} className="flex gap-3 rounded-xl bg-surface-2 px-4 py-3 text-[15px] text-ink"><Lightbulb className="mt-0.5 size-4 shrink-0 text-brand" />
              <span>{item}{b.examples?.[i] && <span className="mt-1 block font-semibold text-[#0B7A5C]">{b.examples[i]}</span>}</span>
            </li>
          ))}
        </ul>
      );
    case 'image': {
      const a = assets[b.asset_id];
      return (
        <figure>
          {a ? <img src={a.url} alt={b.alt} loading="lazy" className="w-full rounded-xl" /> : <div className="flex h-36 items-center justify-center rounded-xl bg-surface-2 text-[13px] text-muted">{t('lv.noPicture')}</div>}
          <figcaption className="mt-1.5 text-[13px] text-muted">{b.alt}</figcaption>
        </figure>
      );
    }
    case 'narration': {
      const audio = b.audio_asset_id ? assets[b.audio_asset_id] : undefined;
      return (
        <div className="rounded-2xl border border-brand/20 bg-brand/5 p-4">
          <p className="flex items-start gap-3 text-[15px] leading-relaxed text-ink"><Volume2 className="mt-0.5 size-5 shrink-0 text-brand" />{b.script}</p>
          {audio && !dataSaver && <audio controls preload="none" src={audio.url} className="mt-3 w-full" aria-label={t('lv.listen')} />}
        </div>
      );
    }
    case 'video': {
      const v = assets[(dataSaver ? b.low_asset_id : null) ?? b.asset_id];
      return dataSaver || !v
        ? <div className="rounded-xl bg-surface-2 p-4 text-[15px] text-ink"><Markdown source={b.text} /></div>
        : <video controls preload="none" src={v.url} className="w-full rounded-xl bg-black" aria-label={b.text.slice(0, 80)} />;
    }
    case 'classroom': {
      // V-1: the classroom video, once HQ made it. On data saver it waits for a tap (it is a big download).
      // V-2: on data saver the 360p copy (a fraction of the data), and captions when HeyGen gave subtitles.
      const v = b.video_asset_id ? assets[(dataSaver ? b.low_asset_id : null) ?? b.video_asset_id] : undefined;
      const cc = b.captions_asset_id ? assets[b.captions_asset_id] : undefined;
      return v ? (
        <video controls preload={dataSaver ? 'none' : 'metadata'} src={v.url} className="aspect-video w-full rounded-xl bg-black" aria-label={b.scenes[0]?.title ?? 'Classroom video'}>
          {cc && <track kind="captions" src={cc.url} srcLang="en" label="English" />}
        </video>
      ) : null;
    }
    case 'check':
      return <Check b={b} onAnswer={onAnswer} />;
    case 'explainer':
      return <Explainer b={b} clips={clips} lang={lang} silent={silent} />;
    case 'avatar':
      return <AvatarIntro b={b} assets={assets} clips={clips} lang={lang} dataSaver={dataSaver} />;
    case 'cards':
      return <CardsBlock b={b} />;
    case 'mistakes':
      return (
        <div className="space-y-2">
          <p className="text-[12px] font-semibold uppercase tracking-wide text-muted">{t('lv.mistakes')}</p>
          {b.wrongs.map((w, i) => (
            <div key={i} className="rounded-xl border border-line p-3 text-[14.5px]">
              <p className="flex gap-2 text-[#B42318]"><XCircle className="mt-0.5 size-4 shrink-0" aria-hidden />{w}</p>
              <p className="mt-1 flex gap-2 font-semibold text-[#0B7A5C]"><CheckCircle2 className="mt-0.5 size-4 shrink-0" aria-hidden />{b.rights[i]}</p>
              {b.whys[i] && <p className="mt-1 pl-6 text-[13px] text-muted">{b.whys[i]}</p>}
            </div>
          ))}
        </div>
      );
    case 'try':
      return (
        <button type="button" onClick={() => onTry?.(b.activity_code)} className="flex w-full items-center gap-4 rounded-2xl bg-nav p-4 text-left text-white transition hover:brightness-110">
          <span className="flex size-12 shrink-0 items-center justify-center rounded-xl bg-white/10"><Box className="size-6" /></span>
          <span><span className="block text-[12px] font-semibold uppercase tracking-wide text-white/70">{t('lv.tryIt')}</span><span className="block text-[16px] font-bold">{scenarios[b.activity_code] ?? b.activity_code}</span></span>
        </button>
      );
  }
}

/** Flashcards inside a lesson (W4): flip through them now; they also come back in the Daily review. */
function CardsBlock({ b }: { b: Extract<LessonBlock, { type: 'cards' }> }) {
  const { t } = useI18n();
  const [i, setI] = useState(0);
  const [flipped, setFlipped] = useState(false);
  const n = b.fronts.length;
  if (n === 0) return null;
  return (
    <div className="space-y-3">
      <p className="flex items-center gap-2 text-[12px] font-semibold uppercase tracking-wide text-muted"><Layers className="size-4 text-brand" />{t('fc.inLesson', { n: i + 1, of: n })}</p>
      <FlipCard front={b.fronts[i]!} back={b.backs[i] ?? ''} flipped={flipped} onFlip={() => setFlipped(!flipped)} />
      <div className="flex items-center justify-between">
        <button type="button" disabled={i === 0} onClick={() => { setI(i - 1); setFlipped(false); }} className="rounded-full px-3 py-1.5 text-[13px] font-semibold text-muted hover:bg-surface-2 disabled:opacity-40">{t('fc.prev')}</button>
        <span className="text-[12px] text-muted">{t('fc.comesBack')}</span>
        <button type="button" disabled={i === n - 1} onClick={() => { setI(i + 1); setFlipped(false); }} className="rounded-full px-3 py-1.5 text-[13px] font-semibold text-brand hover:bg-surface-2 disabled:opacity-40">{t('fc.next')}</button>
      </div>
    </div>
  );
}

function Check({ b, onAnswer }: { b: Extract<LessonBlock, { type: 'check' }>; onAnswer?: (blockId: string, correct: boolean) => void }) {
  const { t } = useI18n();
  // "Fix it": a wrong first answer gets a hint and one more try before the answer is shown.
  // Only the first answer counts towards the score.
  const [picks, setPicks] = useState<number[]>([]);
  // Options in a different order each visit, so the right answer isn't always in the same place (CW1).
  const [order] = useState(() => shuffledOrder(b.options.length, Math.random().toString(36).slice(2) + b.id));
  const picked = picks[picks.length - 1] ?? null;
  const done = picked === b.answer || picks.length >= 2;
  const right = picked === b.answer;
  const retrying = picks.length === 1 && !done;
  return (
    <fieldset className="rounded-2xl border border-line p-4">
      <legend className="px-1 text-[12px] font-semibold uppercase tracking-wide text-muted">{t('lv.quickCheck')}</legend>
      <p className="text-[16px] font-semibold text-ink">{b.prompt}</p>
      <div className="mt-3 space-y-2">
        {order.map((i) => [b.options[i]!, i] as const).map(([o, i]) => (
          <button key={i} type="button" disabled={done || picks.includes(i)} aria-pressed={picked === i}
            onClick={() => { if (picks.length === 0) onAnswer?.(b.id, i === b.answer); setPicks((p) => [...p, i]); }}
            className={cx('flex min-h-12 w-full items-center gap-3 rounded-xl border px-4 py-2.5 text-left text-[15px] transition',
              !done && !picks.includes(i) && 'border-line hover:border-brand hover:bg-surface-2',
              retrying && picks.includes(i) && 'border-[#C92A2F] bg-[#FDECEC] text-[#8A1C20] line-through opacity-70 dark:bg-[#B42328]/20 dark:text-[#FF9A9E]',
              done && i === b.answer && 'border-[#1E7A46] bg-[#E6F4EC] text-[#14532D] dark:bg-[#1E7A46]/20 dark:text-[#6FD49A]',
              done && picked === i && i !== b.answer && 'border-[#C92A2F] bg-[#FDECEC] text-[#8A1C20] dark:bg-[#B42328]/20 dark:text-[#FF9A9E]',
              done && picked !== i && i !== b.answer && 'border-line opacity-60')}>
            {done && i === b.answer ? <CheckCircle2 className="size-5 shrink-0" /> : picks.includes(i) ? <XCircle className="size-5 shrink-0" /> : <span className="size-5 shrink-0 rounded-full border-2 border-line" />}
            {o}
          </button>
        ))}
      </div>
      {retrying && <p role="status" className="mt-3 text-[14px] text-ink"><span className="font-semibold">{t('lv.notQuite')}</span> {b.hint || t('lv.tryOnce')}</p>}
      {done && <p role="status" className="mt-3 text-[14px] text-ink"><span className="font-semibold">{t(right ? (picks.length > 1 ? 'lv.fixedIt' : 'lv.right') : 'lv.notQuite')}</span> {b.explain}{b.source && <span className="mt-1 block text-[12px] font-semibold text-brand">{t('sim.fromClass', { where: classWhere(b.source) })}</span>}</p>}
    </fieldset>
  );
}

/** U6-3: "Workbook 3 · Activity 2", where a question comes from in the learner's own material. */
export function classWhere(source: { file: string; where: string }): string {
  return [source.file.replace(/\.(docx?|pdf|txt|md)$/i, ''), source.where].filter(Boolean).join(' · ');
}

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link, useParams } from 'react-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Flame, Layers, RotateCcw, ThumbsUp, WifiOff } from 'lucide-react';
import { newId, type Flashcard, type FlashcardReviewIn, type FlashcardSession } from '@simuwork/core';
import { FlipCard } from '../../components/course/FlipCard';
import { Confetti } from '../../components/rewards/Rewards';
import { Button, Card, cx, Skeleton } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

const KEY = 'sw.cards';
const waiting = (): (FlashcardReviewIn & { eid: string })[] => { try { return JSON.parse(localStorage.getItem(KEY) ?? '[]') as (FlashcardReviewIn & { eid: string })[]; } catch { return []; } };
const keep = (l: (FlashcardReviewIn & { eid: string })[]) => { try { localStorage.setItem(KEY, JSON.stringify(l)); } catch { /* full */ } };

/** Send reviews saved while offline (same ids, so sending twice is safe). */
async function flush(): Promise<void> {
  const all = waiting();
  for (const eid of [...new Set(all.map((r) => r.eid))]) {
    const mine = all.filter((r) => r.eid === eid);
    try {
      await api(`/learn/enrolments/${eid}/cards/reviews`, { method: 'POST', body: { reviews: mine.map(({ eid: _e, ...r }) => r) } });
      keep(waiting().filter((r) => !mine.some((m) => m.client_id === r.client_id)));
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) keep(waiting().filter((r) => !mine.some((m) => m.client_id === r.client_id)));
      return;
    }
  }
}

/**
 * Daily review (W4): cards due today, then a few new ones. Flip, then "Again" or "Got it". A card you miss comes
 * back at the end of the session. Swipe right for "Got it", left for "Again"; keys: space flips, 1 and 2 answer.
 */
export default function Cards() {
  const { eid = '' } = useParams();
  const { t, locale } = useI18n();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['cards', eid, locale], queryFn: () => api<{ data: FlashcardSession }>(`/learn/enrolments/${eid}/cards?locale=${locale}`), staleTime: Infinity });
  const start = useMemo(() => (q.data ? [...q.data.data.due, ...q.data.data.new] : []), [q.data]);
  const [queue, setQueue] = useState<Flashcard[] | null>(null);
  const [flipped, setFlipped] = useState(false);
  const [combo, setCombo] = useState(0);
  const [best, setBest] = useState(0);
  const [done, setDone] = useState(0);
  const [offline, setOffline] = useState(waiting().length);
  const [drag, setDrag] = useState(0);
  const from = useRef<number | null>(null);
  const missed = useRef(new Set<string>());
  useEffect(() => { if (q.data && queue === null) setQueue(start); }, [q.data, queue, start]);
  useEffect(() => {
    const go = () => void flush().then(() => setOffline(waiting().length));
    go();
    window.addEventListener('online', go);
    return () => window.removeEventListener('online', go);
  }, []);

  const card = queue?.[0];
  const grade = useCallback((g: 'again' | 'good') => {
    if (!card || !flipped) return;
    const review = { client_id: newId(), card: card.card, grade: g, at: new Date().toISOString(), eid };
    keep([...waiting(), review]);
    void flush().then(() => setOffline(waiting().length));
    setDone((d) => d + 1);
    if (g === 'good') { setCombo((c) => { setBest((b) => Math.max(b, c + 1)); return c + 1; }); } else setCombo(0);
    // A missed card comes back once more at the end of today's session.
    const again = g === 'again' && !missed.current.has(card.card);
    if (again) missed.current.add(card.card);
    setQueue((list) => (list ? [...list.slice(1), ...(again ? [card] : [])] : list));
    setFlipped(false);
    setDrag(0);
  }, [card, flipped, eid]);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if ((e.target as HTMLElement)?.tagName === 'INPUT') return;
      if (e.key === ' ') { e.preventDefault(); setFlipped((f) => !f); }
      if (e.key === '1') grade('again');
      if (e.key === '2') grade('good');
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [grade]);

  const stats = q.data?.data.stats;
  const finished = queue !== null && queue.length === 0;
  useEffect(() => { if (finished && done > 0) void qc.invalidateQueries({ queryKey: ['recap', eid] }); }, [finished, done, qc, eid]);

  return (
    <div className="sw-in mx-auto max-w-lg space-y-4">
      <Link to={`/learn/enrolments/${eid}`} className="inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('lp.allLessons')}</Link>
      <div className="flex items-end justify-between gap-3">
        <h1 className="text-[26px] font-bold tracking-tight text-ink">{t('fc.title')}</h1>
        {stats && <p className="text-[13px] text-muted">{t('fc.learned', { n: stats.learned, of: stats.total })}</p>}
      </div>
      {offline > 0 && <p role="status" className="flex items-center gap-2 rounded-xl bg-[#FFF4E5] px-3 py-2 text-[14px] text-[#7A4B00]"><WifiOff className="size-4" />{t('fc.waiting', { n: offline })}</p>}
      {queue === null ? <Skeleton className="h-72 rounded-3xl" /> : finished ? (
        <Card className="relative overflow-hidden p-8 text-center">
          {done > 0 && <Confetti />}
          <Layers className="mx-auto size-12 text-brand" />
          <p className="mt-3 text-[22px] font-extrabold text-ink">{t(done > 0 ? 'fc.allDone' : 'fc.nothingDue')}</p>
          {done > 0 && <p className="mt-1 text-[15px] text-muted">{t('fc.doneLine', { n: done, xp: Math.min(20, (stats?.xp_today ?? 0) + done) })}</p>}
          {best >= 3 && <p className="mt-2 inline-flex items-center gap-1.5 text-[15px] font-semibold text-[#C2410C]"><Flame className="size-5" />{t('fc.bestCombo', { n: best })}</p>}
          {done === 0 && <p className="mt-1 text-[14px] text-muted">{t('fc.nothingDueLead')}</p>}
          <Link to={`/learn/enrolments/${eid}`} className="mt-6 block"><Button size="lg" className="w-full">{t('ck.toClass')}</Button></Link>
        </Card>
      ) : card && (
        <>
          <div className="flex items-center justify-between text-[13px] text-muted">
            <span>{t('fc.left', { n: queue.length })} · {card.from === 'mistake' ? t('fc.fromMistake', { title: card.lesson }) : card.lesson}</span>
            <span aria-live="polite" className={cx('font-bold', combo >= 3 ? 'text-[#C2410C]' : 'text-muted')}>{combo >= 3 ? t('fc.combo', { n: combo }) : ''}</span>
          </div>
          <div
            onPointerDown={(e) => { if (flipped) from.current = e.clientX; }}
            onPointerMove={(e) => { if (from.current !== null) setDrag(e.clientX - from.current); }}
            onPointerUp={() => { if (from.current !== null) { if (drag > 90) grade('good'); else if (drag < -90) grade('again'); else setDrag(0); from.current = null; } }}
            style={{ transform: drag ? `translateX(${drag}px) rotate(${drag / 30}deg)` : undefined, transition: drag ? 'none' : 'transform 0.2s' }}
            className="touch-pan-y select-none">
            <FlipCard key={card.card + queue.length} front={card.front} back={card.back} flipped={flipped} onFlip={() => setFlipped(!flipped)} />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <Button variant="secondary" size="lg" disabled={!flipped} icon={<RotateCcw className="size-5" />} onClick={() => grade('again')}>{t('fc.again')}</Button>
            <Button size="lg" disabled={!flipped} icon={<ThumbsUp className="size-5" />} onClick={() => grade('good')}>{t('fc.gotIt')}</Button>
          </div>
          <p className="text-center text-[12px] text-muted">{t(flipped ? 'fc.swipeHint' : 'fc.thinkFirst')}</p>
        </>
      )}
    </div>
  );
}

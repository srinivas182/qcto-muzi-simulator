import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { PanResponder, StyleSheet, View } from 'react-native';
import AsyncStorage from '@react-native-async-storage/async-storage';
import NetInfo from '@react-native-community/netinfo';
import { router, useLocalSearchParams } from 'expo-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import type { Flashcard, FlashcardReviewIn, FlashcardSession } from '@simuwork/core';
import { FlipCard } from '../../../src/course/Course';
import { api, ApiError } from '../../../src/lib/api';
import { useI18n } from '../../../src/lib/i18n';
import { Flame, Layers, RotateCcw, ThumbsUp, WifiOff } from '../../../src/ui/icons';
import { Button, Card, haptics, Screen, space, T, useTheme } from '../../../src/ui';

type Queued = FlashcardReviewIn & { eid: string };
const KEY = 'sw.cards';
const load = async (): Promise<Queued[]> => { try { return JSON.parse((await AsyncStorage.getItem(KEY)) ?? '[]') as Queued[]; } catch { return []; } };
const uuid = () => 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (ch) => { const r = (Math.random() * 16) | 0; return (ch === 'x' ? r : (r & 0x3) | 0x8).toString(16); });

/** Send reviews saved while offline (same ids, so sending twice is safe). */
async function flush(): Promise<number> {
  const all = await load();
  for (const eid of new Set(all.map((r) => r.eid))) {
    const mine = all.filter((r) => r.eid === eid);
    try {
      await api(`/learn/enrolments/${eid}/cards/reviews`, { method: 'POST', body: { reviews: mine.map(({ eid: _e, ...r }) => r) } });
    } catch (e) {
      if (!(e instanceof ApiError) || e.status === 0) break;
    }
    const left = (await load()).filter((r) => !mine.some((m) => m.client_id === r.client_id));
    await AsyncStorage.setItem(KEY, JSON.stringify(left));
  }
  return (await load()).length;
}

/** Daily review on the phone (W4): flip, then swipe or tap "Again" / "Got it". Works offline. */
export default function CardsScreen() {
  const { eid } = useLocalSearchParams<{ eid: string }>();
  const { t, locale } = useI18n();
  const { c } = useTheme();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['cards', eid, locale], queryFn: () => api<{ data: FlashcardSession }>(`/learn/enrolments/${eid}/cards?locale=${locale}`), staleTime: Infinity });
  const start = useMemo(() => (q.data ? [...q.data.data.due, ...q.data.data.new] : null), [q.data]);
  const [queue, setQueue] = useState<Flashcard[] | null>(null);
  const [flipped, setFlipped] = useState(false);
  const [combo, setCombo] = useState(0);
  const [best, setBest] = useState(0);
  const [done, setDone] = useState(0);
  const [waiting, setWaiting] = useState(0);
  const missed = useRef(new Set<string>());
  useEffect(() => { if (start && queue === null) setQueue(start); }, [start, queue]);
  useEffect(() => {
    void flush().then(setWaiting);
    return NetInfo.addEventListener((s) => { if (s.isConnected) void flush().then(setWaiting); });
  }, []);
  const card = queue?.[0];
  const grade = useCallback(async (g: 'again' | 'good') => {
    if (!card || !flipped) return;
    if (g === 'good') haptics.success(); else haptics.warn();
    await AsyncStorage.setItem(KEY, JSON.stringify([...(await load()), { client_id: uuid(), card: card.card, grade: g, at: new Date().toISOString(), eid }]));
    void flush().then(setWaiting);
    setDone((d) => d + 1);
    if (g === 'good') setCombo((x) => { setBest((b) => Math.max(b, x + 1)); return x + 1; }); else setCombo(0);
    const again = g === 'again' && !missed.current.has(card.card);
    if (again) missed.current.add(card.card);
    setQueue((l) => (l ? [...l.slice(1), ...(again ? [card] : [])] : l));
    setFlipped(false);
  }, [card, flipped, eid]);
  const swipe = useMemo(() => PanResponder.create({
    onMoveShouldSetPanResponder: (_, g) => Math.abs(g.dx) > 20 && Math.abs(g.dy) < 30,
    onPanResponderRelease: (_, g) => { if (g.dx > 80) void grade('good'); else if (g.dx < -80) void grade('again'); },
  }), [grade]);
  const finished = queue !== null && queue.length === 0;
  useEffect(() => { if (finished && done > 0) void qc.invalidateQueries({ queryKey: ['recap', eid] }); }, [finished, done, qc, eid]);
  const stats = q.data?.data.stats;

  return (
    <Screen title={t('fc.title')} subtitle={stats ? t('fc.learned', { n: stats.learned, of: stats.total }) : undefined}>
      {waiting > 0 ? <View style={[styles.note]}><WifiOff size={16} color="#7A4B00" /><T style={{ flex: 1, color: '#7A4B00' }}>{t('fc.waiting', { n: waiting })}</T></View> : null}
      {finished ? (
        <Card style={{ alignItems: 'center', gap: space.md, paddingVertical: space.xl }}>
          <Layers size={44} color={c.brand} />
          <T variant="title" style={{ textAlign: 'center' }}>{t(done > 0 ? 'fc.allDone' : 'fc.nothingDue')}</T>
          {done > 0 ? <T tone="muted" style={{ textAlign: 'center' }}>{t('fc.doneLine', { n: done, xp: Math.min(20, (stats?.xp_today ?? 0) + done) })}</T> : <T tone="muted" style={{ textAlign: 'center' }}>{t('fc.nothingDueLead')}</T>}
          {best >= 3 ? <View style={{ flexDirection: 'row', gap: 6, alignItems: 'center' }}><Flame size={18} color="#C2410C" /><T style={{ color: '#C2410C', fontWeight: '700' }}>{t('fc.bestCombo', { n: best })}</T></View> : null}
          <Button title={t('ck.toClass')} onPress={() => router.replace(`/learn/${eid}`)} />
        </Card>
      ) : card ? (
        <View style={{ gap: space.md }}>
          <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
            <T variant="caption" tone="muted">{`${t('fc.left', { n: queue!.length })} · ${card.from === 'mistake' ? t('fc.fromMistake', { title: card.lesson }) : card.lesson}`}</T>
            {combo >= 3 ? <T variant="caption" style={{ color: '#C2410C', fontWeight: '800' }}>{t('fc.combo', { n: combo })}</T> : null}
          </View>
          <View {...swipe.panHandlers}><FlipCard key={card.card + queue!.length} front={card.front} back={card.back} flipped={flipped} onFlip={() => setFlipped(!flipped)} /></View>
          <View style={{ flexDirection: 'row', gap: space.sm }}>
            <Button variant="secondary" title={t('fc.again')} icon={<RotateCcw size={18} color={c.text} />} disabled={!flipped} onPress={() => void grade('again')} style={{ flex: 1 }} />
            <Button title={t('fc.gotIt')} icon={<ThumbsUp size={18} color="#fff" />} disabled={!flipped} onPress={() => void grade('good')} style={{ flex: 1 }} />
          </View>
          <T variant="caption" tone="muted" style={{ textAlign: 'center' }}>{t(flipped ? 'fc.swipeHint' : 'fc.thinkFirst')}</T>
        </View>
      ) : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  note: { flexDirection: 'row', alignItems: 'center', gap: space.sm, backgroundColor: '#FFF4E5', borderRadius: 12, padding: space.md, marginBottom: space.md },
});

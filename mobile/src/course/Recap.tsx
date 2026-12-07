import { Pressable, StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import { useQuery } from '@tanstack/react-query';
import type { LearnRecap } from '@simuwork/core';
import { api } from '../lib/api';
import { useI18n } from '../lib/i18n';
import { ChevronRight, Gamepad2, Layers, Sparkles } from '../ui/icons';
import { radius, space, T, useTheme } from '../ui';

/** The recap on the class screen (W4): cards to review, what to practise next, what I learned this week. */
export function Recap({ eid }: { eid: string }) {
  const { t, locale } = useI18n();
  const { c } = useTheme();
  const q = useQuery({ queryKey: ['recap', eid, locale], queryFn: () => api<{ data: LearnRecap }>(`/learn/enrolments/${eid}/recap?locale=${locale}`) });
  const r = q.data?.data;
  if (!r) return null;
  const n = r.cards.due + r.cards.new;
  return (
    <View style={[styles.box, { borderColor: c.line, backgroundColor: c.surface }]}>
      <View style={styles.row}><Sparkles size={18} color={c.brand} /><T style={{ fontWeight: '800' }}>{t('rc.title')}</T></View>
      <Pressable accessibilityRole="link" onPress={() => router.push(`/learn/${eid}/cards`)} style={[styles.row, styles.cards, { backgroundColor: c.nav }]}>
        <Layers size={22} color="#fff" />
        <View style={{ flex: 1 }}>
          <T tone="inverse" style={{ fontWeight: '800' }}>{n > 0 ? t('rc.cardsDue', { n }) : t('rc.cardsNone')}</T>
          <T variant="caption" tone="inverse" style={{ opacity: 0.75 }}>{t('rc.cardsLine', { learned: r.cards.learned, total: r.cards.total })}</T>
        </View>
        <ChevronRight size={18} color="#fff" />
      </Pressable>
      {r.next?.simulator ? (
        <Pressable accessibilityRole="link" onPress={() => router.push(`/learn/${eid}/simulator/${r.next!.simulator!.id}`)} style={[styles.row, styles.next, { backgroundColor: c.brandSoft }]}>
          <Gamepad2 size={20} color={c.brand} />
          <View style={{ flex: 1 }}>
            <T variant="caption" style={{ color: c.brand, fontWeight: '800' }}>{t('rc.next')}</T>
            <T numberOfLines={2}>{r.next.text}</T>
          </View>
          <ChevronRight size={18} color={c.muted} />
        </Pressable>
      ) : null}
      {r.learned.length > 0 ? (
        <View style={{ gap: 2 }}>
          <T variant="caption" tone="muted" style={{ fontWeight: '700' }}>{t('rc.learned')}</T>
          {r.learned.flatMap((l) => l.points.slice(0, 2).map((p, k) => <T key={`${l.lesson_id}-${k}`} variant="caption">{`• ${p}`}</T>))}
        </View>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  box: { borderWidth: 1, borderRadius: radius.lg, padding: space.lg, gap: space.md, marginTop: space.lg },
  row: { flexDirection: 'row', alignItems: 'center', gap: space.sm },
  cards: { borderRadius: radius.md, padding: space.md },
  next: { borderRadius: radius.md, padding: space.md },
});

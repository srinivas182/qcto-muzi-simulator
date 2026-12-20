import { useState } from 'react';
import { Pressable, StyleSheet, TextInput, View } from 'react-native';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { LogbookEntryOut } from '@simuwork/core';
import { api } from '../../src/lib/api';
import { useI18n } from '../../src/lib/i18n';
import { Check } from '../../src/ui/icons';
import { Button, Card, EmptyState, haptics, radius, Screen, space, T, useTheme } from '../../src/ui';
import { intlLocale } from '@simuwork/core';

type Day = LogbookEntryOut & { learner: string; employer: string; outcome_labels: string[] };
type Decision = { id: string; action: 'confirm' | 'query'; note: string | null };

/** Workplace mentor with an account: confirm or query the learners' days from the phone (Sprint 8.4). */
export default function MentorScreen() {
  const { t, locale } = useI18n();
  const { c } = useTheme();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['mentor-days'], queryFn: async () => (await api<{ data: { days: Day[] } }>('/mentor-days')).data.days });
  const [picked, setPicked] = useState<Record<string, Decision>>({});
  const [querying, setQuerying] = useState<string | null>(null);
  const send = useMutation({
    mutationFn: () => api<{ data: { confirmed: number; queried: number } }>('/mentor-days', { method: 'POST', body: { decisions: Object.values(picked) } }),
    onSuccess: () => { haptics.success(); setPicked({}); void qc.invalidateQueries({ queryKey: ['mentor-days'] }); void qc.invalidateQueries({ queryKey: ['staff-today'] }); },
  });
  const days = (q.data ?? []).filter((d) => d.status === 'submitted');
  const date = (d: string) => new Date(`${d}T12:00:00`).toLocaleDateString(intlLocale(locale), { weekday: 'short', day: 'numeric', month: 'short' });
  const n = Object.keys(picked).length;
  return (
    <Screen title={t('sa.mentorTitle')} refreshing={q.isRefetching} onRefresh={() => void q.refetch()}>
      {q.data && days.length === 0 ? <EmptyState icon={<Check size={28} color={c.success} />} title={t('sa.mentorDone')} body="" /> : null}
      {days.map((d) => {
        const p = picked[d.id];
        return (
          <Card key={d.id} style={{ marginBottom: space.sm, gap: space.sm }}>
            <T style={{ fontWeight: '700' }}>{`${d.learner} · ${date(d.day)} · ${t('as.lb.hours', { n: d.hours })}`}</T>
            {d.outcome_labels.map((o) => <T key={o} variant="caption" tone="muted">{`• ${o}`}</T>)}
            {d.note ? <T variant="caption">{d.note}</T> : null}
            <View style={styles.row}>
              <Pressable accessibilityRole="button" accessibilityState={{ selected: p?.action === 'confirm' }} onPress={() => setPicked({ ...picked, [d.id]: { id: d.id, action: 'confirm', note: null } })}
                style={[styles.choice, { borderColor: p?.action === 'confirm' ? c.success : c.line, backgroundColor: p?.action === 'confirm' ? '#E6F6F1' : 'transparent' }]}>
                <T style={{ fontWeight: '700' }}>{t('sa.confirm')}</T>
              </Pressable>
              <Pressable accessibilityRole="button" accessibilityState={{ selected: p?.action === 'query' }} onPress={() => setQuerying(d.id)}
                style={[styles.choice, { borderColor: p?.action === 'query' ? '#B45309' : c.line, backgroundColor: p?.action === 'query' ? '#FDF4E1' : 'transparent' }]}>
                <T style={{ fontWeight: '700' }}>{t('sa.query')}</T>
              </Pressable>
            </View>
            {querying === d.id ? (
              <TextInput autoFocus accessibilityLabel={t('sa.queryNote')} placeholder={t('sa.queryNote')} placeholderTextColor={c.muted} maxLength={300}
                onEndEditing={(e) => { const note = e.nativeEvent.text.trim(); if (note) setPicked({ ...picked, [d.id]: { id: d.id, action: 'query', note } }); setQuerying(null); }}
                style={[styles.input, { borderColor: c.line, color: c.text }]} />
            ) : null}
          </Card>
        );
      })}
      {n > 0 ? <Button title={t('sa.send', { n })} loading={send.isPending} onPress={() => send.mutate()} /> : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', gap: space.sm },
  choice: { flex: 1, height: 44, borderWidth: 1.5, borderRadius: radius.lg, alignItems: 'center', justifyContent: 'center' },
  input: { minHeight: 48, borderWidth: 1.5, borderRadius: radius.lg, paddingHorizontal: space.md, fontSize: 16 },
});

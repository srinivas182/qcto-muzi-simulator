import { useState } from 'react';
import { Pressable, StyleSheet, TextInput, View } from 'react-native';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, ApiError } from '../../src/lib/api';
import { useI18n } from '../../src/lib/i18n';
import { Check } from '../../src/ui/icons';
import { Button, Card, EmptyState, haptics, radius, Screen, space, T, useTheme } from '../../src/ui';

type Item = { id: string; reason: string; learner: string; assessor: string | null; task: { code: string; title: string } | null; result: string | null; appeal_text: string | null };

/** Moderator: the sampling queue on the phone, agree or send back with a note (Sprint 9.4, roadmap C1). */
export default function ModerateScreen() {
  const { t } = useI18n();
  const { c } = useTheme();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['moderation-open'], queryFn: async () => (await api<{ data: Item[] }>('/moderation')).data });
  const [open, setOpen] = useState<string | null>(null);
  const [note, setNote] = useState('');
  const decide = useMutation({
    mutationFn: ({ id, verdict }: { id: string; verdict: 'agreed' | 'sent_back' }) => api(`/moderation/${id}`, { method: 'POST', body: { verdict, note: note.trim() || null } }),
    onSuccess: () => { haptics.success(); setOpen(null); setNote(''); void qc.invalidateQueries({ queryKey: ['moderation-open'] }); void qc.invalidateQueries({ queryKey: ['staff-today'] }); },
  });
  return (
    <Screen title={t('sa.modTitle')} refreshing={q.isRefetching} onRefresh={() => void q.refetch()}>
      {q.data && q.data.length === 0 ? <EmptyState icon={<Check size={28} color={c.success} />} title={t('sa.modDone')} body="" /> : null}
      {(q.data ?? []).map((m) => (
        <Card key={m.id} style={{ marginBottom: space.sm, gap: space.sm }}>
          <Pressable accessibilityRole="button" onPress={() => setOpen(open === m.id ? null : m.id)}>
            <T style={{ fontWeight: '700' }}>{`${m.learner}${m.task ? ` · ${m.task.code}` : ''}`}</T>
            <T variant="caption" tone="muted">{`${t(m.reason === 'appeal' ? 'sa.reason.appeal' : 'sa.reason.sample')}${m.task ? ` · ${m.task.title}` : ''}${m.assessor ? ` · ${m.assessor}` : ''}`}</T>
            {m.appeal_text ? <T variant="caption" style={{ marginTop: 4 }}>{m.appeal_text}</T> : null}
          </Pressable>
          {open === m.id ? (
            <View style={{ gap: space.sm }}>
              <TextInput multiline accessibilityLabel={t('sa.modNote')} placeholder={t('sa.modNote')} placeholderTextColor={c.muted} value={note} onChangeText={setNote} maxLength={1000}
                style={[styles.input, { borderColor: c.line, color: c.text }]} />
              {decide.error instanceof ApiError ? <T style={{ color: c.danger }}>{decide.error.message}</T> : null}
              <View style={{ flexDirection: 'row', gap: space.sm }}>
                <Button variant="secondary" title={t('sa.sendBack')} disabled={note.trim().length < 3} onPress={() => decide.mutate({ id: m.id, verdict: 'sent_back' })} style={{ flex: 1 }} />
                <Button title={t('sa.agree')} loading={decide.isPending} onPress={() => decide.mutate({ id: m.id, verdict: 'agreed' })} style={{ flex: 1 }} />
              </View>
            </View>
          ) : null}
        </Card>
      ))}
    </Screen>
  );
}

const styles = StyleSheet.create({
  input: { minHeight: 80, borderWidth: 1.5, borderRadius: radius.lg, padding: space.md, fontSize: 16, textAlignVertical: 'top' },
});

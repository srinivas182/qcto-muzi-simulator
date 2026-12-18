import { useState } from 'react';
import { Pressable, StyleSheet, TextInput, View } from 'react-native';
import { router, useLocalSearchParams } from 'expo-router';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import type { QueueRun } from '@simuwork/core';
import { api, ApiError } from '../../src/lib/api';
import { useI18n } from '../../src/lib/i18n';
import { Check } from '../../src/ui/icons';
import { Button, Card, haptics, radius, Screen, space, T, useTheme } from '../../src/ui';

const uuid = () => 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (ch) => { const r = (Math.random() * 16) | 0; return (ch === 'x' ? r : (r & 0x3) | 0x8).toString(16); });

/**
 * Assessor: decide a simulator run from the phone (Sprint 8.4). The full replay stays on the web; a clear run can
 * be signed off here, with the same declaration and audit as on the web.
 */
export default function DecideScreen() {
  const { run: raw } = useLocalSearchParams<{ run: string }>();
  const run = raw ? (JSON.parse(raw) as QueueRun) : null;
  const { t } = useI18n();
  const { c } = useTheme();
  const qc = useQueryClient();
  const [result, setResult] = useState<'competent' | 'not_yet' | null>(null);
  const [feedback, setFeedback] = useState('');
  const [declared, setDeclared] = useState(false);
  const [client] = useState(uuid);
  const decide = useMutation({
    mutationFn: () => api(`/assess/enrolments/${run!.enrolment_id}/tasks/${run!.task.id}/decisions`, { method: 'POST', body: { result, feedback: feedback.trim() || null, attempt_id: run!.id, declaration: true, client_id: client } }),
    onSuccess: () => { haptics.success(); void qc.invalidateQueries({ queryKey: ['staff-today'] }); router.back(); },
  });
  if (!run) return <Screen title={t('sa.assessTitle')}><T tone="muted">{t('sa.assessNone')}</T></Screen>;
  return (
    <Screen title={run.learner} subtitle={`${run.task.code} · ${run.task.title}`}>
      <Card style={{ gap: space.xs }}>
        <T>{t('sa.score', { n: run.score ?? 0 })}</T>
        <T tone={run.passed ? 'success' : 'muted'}>{t(run.passed ? 'sa.passed' : 'sa.notPassed')}</T>
        {run.critical ? <T style={{ color: c.danger, fontWeight: '700' }}>{t('sa.critical')}</T> : null}
        <T variant="caption" tone="muted">{t('sa.round', { n: run.round, of: run.rounds_allowed })}</T>
      </Card>
      <View style={[styles.row, { marginTop: space.md }]} accessibilityRole="radiogroup">
        {(['competent', 'not_yet'] as const).map((r) => (
          <Pressable key={r} accessibilityRole="radio" accessibilityState={{ checked: result === r }} onPress={() => setResult(r)}
            style={[styles.choice, { borderColor: result === r ? c.brand : c.line, backgroundColor: result === r ? c.brandSoft : 'transparent' }]}>
            <T style={{ fontWeight: '700', color: result === r ? c.brand : c.text }}>{t(r === 'competent' ? 'sa.competent' : 'sa.notYet')}</T>
          </Pressable>
        ))}
      </View>
      <TextInput multiline accessibilityLabel={t('sa.feedback')} placeholder={t('sa.feedback')} placeholderTextColor={c.muted} value={feedback} onChangeText={setFeedback} maxLength={2000}
        style={[styles.input, { borderColor: c.line, color: c.text, marginTop: space.md }]} />
      <Pressable accessibilityRole="checkbox" accessibilityState={{ checked: declared }} onPress={() => setDeclared(!declared)} style={[styles.row, { marginTop: space.md, alignItems: 'flex-start' }]}>
        <View style={[styles.box, { borderColor: declared ? c.brand : c.line, backgroundColor: declared ? c.brand : 'transparent' }]}>{declared ? <Check size={14} color="#fff" /> : null}</View>
        <T variant="caption" tone="muted" style={{ flex: 1 }}>{t('sa.declare')}</T>
      </Pressable>
      {decide.error instanceof ApiError ? <T style={{ color: c.danger, marginTop: space.sm }}>{decide.error.message}</T> : null}
      <Button title={t('sa.signOff')} disabled={!result || !declared || feedback.trim().length < (result === 'competent' ? 10 : 3)} loading={decide.isPending} onPress={() => decide.mutate()} style={{ marginTop: space.lg }} />
    </Screen>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', gap: space.sm },
  choice: { flex: 1, height: 48, borderWidth: 1.5, borderRadius: radius.lg, alignItems: 'center', justifyContent: 'center' },
  input: { minHeight: 96, borderWidth: 1.5, borderRadius: radius.lg, padding: space.md, fontSize: 16, textAlignVertical: 'top' },
  box: { width: 20, height: 20, borderRadius: 5, borderWidth: 1.5, alignItems: 'center', justifyContent: 'center', marginTop: 2 },
});

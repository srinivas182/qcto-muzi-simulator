import { useState } from 'react';
import { StyleSheet, TextInput, View } from 'react-native';
import { useMutation } from '@tanstack/react-query';
import { api, ApiError } from '../lib/api';
import { useI18n } from '../lib/i18n';
import { Button, radius, Sheet, space, T, useTheme } from '../ui';

/** The coach on the phone: one question at a time, about this unit. */
export function CoachSheet({ eid, unit, lessonId, open, onClose }: { eid: string; unit: number | null; lessonId?: string; open: boolean; onClose: () => void }) {
  const { t, locale } = useI18n();
  const { c } = useTheme();
  const [text, setText] = useState('');
  const ask = useMutation({ mutationFn: (question: string) => api<{ data: { answer: string; left: number } }>(`/learn/enrolments/${eid}/ask`, { method: 'POST', body: { question, unit, lesson_id: lessonId ?? null, locale } }) });
  return (
    <Sheet open={open} onClose={onClose} title={t('pth.ask')}>
      <T tone="muted">{t('pth.askLead')}</T>
      <TextInput value={text} onChangeText={setText} maxLength={500} placeholder={t('pth.askPlaceholder')} placeholderTextColor={c.muted} accessibilityLabel={t('pth.askPlaceholder')}
        style={[styles.input, { borderColor: c.line, color: c.text, backgroundColor: c.surface }]} />
      <Button title={t('pth.send')} loading={ask.isPending} disabled={text.trim().length < 3} onPress={() => ask.mutate(text.trim())} />
      {ask.isError && <T style={{ color: c.danger }}>{ask.error instanceof ApiError ? ask.error.message : t('common.error')}</T>}
      {ask.data && (
        <View style={[styles.answer, { backgroundColor: c.brandSoft }]}>
          <T>{ask.data.data.answer}</T>
          <T variant="caption" tone="muted">{t('pth.left', { n: ask.data.data.left })}</T>
        </View>
      )}
    </Sheet>
  );
}

const styles = StyleSheet.create({
  input: { borderWidth: 1.5, borderRadius: radius.md, padding: space.md, fontSize: 16, marginVertical: space.sm, minHeight: 48 },
  answer: { borderRadius: radius.lg, padding: space.md, gap: 4, marginTop: space.sm },
});

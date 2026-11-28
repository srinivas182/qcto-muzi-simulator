import { useState } from 'react';
import { Pressable, StyleSheet, TextInput, View } from 'react-native';
import { router, useLocalSearchParams } from 'expo-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { AppealInfo, AssessmentComponent, LearnAssessmentItem } from '@simuwork/core';
import { api, ApiError } from '../../../src/lib/api';
import { useI18n } from '../../../src/lib/i18n';
import { ChevronRight, ClipboardCheck } from '../../../src/ui/icons';
import { Button, Card, radius, Screen, space, T, useTheme } from '../../../src/ui';

const COMPONENTS: AssessmentComponent[] = ['knowledge', 'practical', 'workplace'];

/** Learner: my summative assessments, by QCTO component. */
export default function AssessmentsScreen() {
  const { eid } = useLocalSearchParams<{ eid: string }>();
  const { t } = useI18n();
  const { c } = useTheme();
  const q = useQuery({ queryKey: ['learn-assessments', eid], queryFn: () => api<{ data: LearnAssessmentItem[] }>(`/learn/enrolments/${eid}/assessments`) });
  const items = q.data?.data ?? [];
  return (
    <Screen title={t('as.title')} subtitle={t('as.lead')} refreshing={q.isRefetching} onRefresh={() => void q.refetch()}>
      {q.data && items.length === 0 ? <T tone="muted">{t('as.none')}</T> : null}
      {COMPONENTS.map((comp) => {
        const list = items.filter((x) => x.component === comp);
        if (list.length === 0) return null;
        return (
          <View key={comp} style={{ marginBottom: space.lg }}>
            <T variant="overline" tone="muted" style={{ marginBottom: space.sm }}>{t(`as.component.${comp}`)}</T>
            <Card style={{ padding: 0 }}>
              {list.map((x, i) => {
                const left = (x.attempts_allowed ?? 0) - x.attempts_used;
                const canSit = x.kind === 'test' && x.result !== 'competent' && !x.waiting_for_marking && (x.open_sitting !== null || left > 0);
                const logbook = x.kind === 'logbook';
                const status = x.result === 'competent' ? t('as.competent') : x.waiting_for_marking ? t('as.waiting') : x.result === 'not_yet' ? t('as.notYet') : '';
                return (
                  <Pressable key={x.id} disabled={!canSit && !logbook} accessibilityRole={canSit || logbook ? 'button' : 'text'} onPress={() => router.push(logbook ? `/learn/${eid}/logbook` : `/learn/${eid}/test/${x.id}`)}
                    style={[styles.row, i > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: c.line }]}>
                    <View style={[styles.icon, { backgroundColor: c.brandSoft }]}><ClipboardCheck size={18} color={c.brand} /></View>
                    <View style={{ flex: 1 }}>
                      <T style={{ fontWeight: '700' }}>{x.title}</T>
                      <T variant="caption" tone="muted">{x.kind === 'test' ? t('as.testMeta', { n: x.questions ?? 0, min: x.minutes ?? 0, pass: x.pass_mark ?? 0, left: Math.max(0, left) }) : t(logbook ? 'as.lb.meta' : 'as.withAssessor')}</T>
                      {status ? <T variant="caption" tone="brand" style={{ fontWeight: '700' }}>{status}</T> : null}
                      {x.feedback && (x.feedback.text || x.feedback.links.length > 0) ? (
                        <View style={[styles.fb, { backgroundColor: c.surface2 }]}>
                          <T variant="caption" tone="muted" style={{ fontWeight: '700' }}>{t('as.fb.title')}</T>
                          {x.feedback.text ? <T>{x.feedback.text}</T> : null}
                          {x.feedback.links.map((l) => l.activity_id ? (
                            <Pressable key={`${l.type}${l.ref}`} accessibilityRole="link" onPress={() => router.push(`/learn/${eid}/${l.type === 'lesson' ? 'lesson' : 'simulator'}/${l.activity_id}`)}>
                              <T tone="brand" style={{ fontWeight: '700' }}>{t(l.type === 'lesson' ? 'as.fb.lesson' : 'as.fb.step', { what: l.label })}</T>
                            </Pressable>
                          ) : null)}
                          {x.result === 'not_yet' && left > 0 ? <T variant="caption" tone="muted">{t('as.fb.tries', { n: left })}</T> : null}
                        </View>
                      ) : null}
                      {x.appeal ? <Appeal a={x.appeal} eid={eid} /> : null}
                    </View>
                    {canSit || logbook ? <ChevronRight size={18} color={c.muted} /> : null}
                  </Pressable>
                );
              })}
            </Card>
          </View>
        );
      })}
    </Screen>
  );
}

/** Appeal a not-yet-competent result (Sprint 5.4): once, within 14 days; a moderator answers. */
function Appeal({ a, eid }: { a: AppealInfo; eid: string }) {
  const { t } = useI18n();
  const { c } = useTheme();
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const [text, setText] = useState('');
  const send = useMutation({
    mutationFn: () => api('/learn/appeals', { method: 'POST', body: { subject_type: a.subject_type, subject_id: a.subject_id, text } }),
    onSuccess: () => { setOpen(false); void qc.invalidateQueries({ queryKey: ['learn-assessments', eid] }); },
  });
  if (a.status === 'open') return <T variant="caption" style={{ marginTop: space.sm, color: '#8A5A00', fontWeight: '600' }}>{t('as.ap.open')}</T>;
  if (a.status) return <T variant="caption" style={{ marginTop: space.sm }}>{`${t(a.status === 'agreed' ? 'as.ap.stands' : 'as.ap.again')}${a.note ? ` ${a.note}` : ''}`}</T>;
  if (!a.can) return null;
  if (!open) return <Pressable accessibilityRole="button" onPress={() => setOpen(true)} style={{ marginTop: space.sm }}><T tone="brand" style={{ fontWeight: '700' }}>{t('as.ap.button')}</T></Pressable>;
  return (
    <View style={{ marginTop: space.sm, gap: space.sm }}>
      <TextInput accessibilityLabel={t('as.ap.why')} placeholder={t('as.ap.why')} placeholderTextColor={c.muted} multiline maxLength={1000} value={text} onChangeText={setText}
        style={{ borderWidth: 1, borderColor: c.line, borderRadius: radius.md, minHeight: 72, padding: space.md, color: c.text, textAlignVertical: 'top' }} />
      <T variant="caption" tone="muted">{t('as.ap.lead')}</T>
      {send.isError ? <T tone="danger">{send.error instanceof ApiError ? Object.values(send.error.errors)[0]?.[0] ?? send.error.message : t('common.error')}</T> : null}
      <Button title={t('as.ap.send')} disabled={text.trim().length < 10} loading={send.isPending} onPress={() => send.mutate()} />
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: space.md, padding: space.lg, minHeight: 64 },
  fb: { marginTop: space.sm, padding: space.md, borderRadius: radius.md, gap: 4 },
  icon: { width: 36, height: 36, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center' },
});

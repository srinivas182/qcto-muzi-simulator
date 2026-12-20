import { StyleSheet, View } from 'react-native';
import * as Linking from 'expo-linking';
import { useMutation, useQuery } from '@tanstack/react-query';
import type { MessageKey } from '@simuwork/core';
import { api, ApiError } from '../src/lib/api';
import { useI18n } from '../src/lib/i18n';
import { Download, FileText, PenLine } from '../src/ui/icons';
import { Button, Card, Screen, space, T, useTheme } from '../src/ui';
import { intlLocale } from '@simuwork/core';

type Doc = { key: 'letter' | 'induction' | 'work_experience' | 'sor'; state: 'ready' | 'waiting' | 'to_sign' | 'withdrawn'; url: string | null; sign?: string | null;
  number?: string; issued_at?: string | null; days?: number; mentor_signed?: boolean };
type Row = { enrolment_id: string; programme: string; class: string; documents: Doc[] };

/**
 * SF-4e-2: the learner's documents in the app. "Open" asks for a one-time link (five minutes) and the phone's own
 * browser shows the PDF, so the learner can save or share it.
 */
export default function DocumentsScreen() {
  const { t, locale } = useI18n();
  const { c } = useTheme();
  const q = useQuery({ queryKey: ['learn-documents'], queryFn: async () => (await api<{ data: Row[] }>('/learn/documents')).data });
  const open = useMutation({
    mutationFn: async (v: { enrolment_id: string; key: string }) => (await api<{ data: { url: string } }>('/learn/documents/link', { method: 'POST', body: v })).data.url,
    onSuccess: (url) => void Linking.openURL(url),
  });
  const date = (iso: string) => new Date(iso).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'short', year: 'numeric' });
  return (
    <Screen title={t('wal.title')} subtitle={t('wal.lead')} refreshing={q.isRefetching} onRefresh={() => void q.refetch()}>
      {q.data?.length === 0 && <Card><T tone="muted">{t('wal.empty')}</T></Card>}
      {open.error && <T tone="muted" style={{ color: c.danger }}>{open.error instanceof ApiError ? open.error.message : t('common.error')}</T>}
      {(q.data ?? []).map((r) => (
        <Card key={r.enrolment_id} style={styles.card}>
          <T variant="headline">{r.programme}</T>
          <T variant="caption" tone="muted">{r.class}</T>
          {r.documents.map((d) => {
            const name = t(`wal.d.${d.key}` as MessageKey);
            const line = d.state === 'ready' ? [d.number, d.issued_at ? date(d.issued_at) : null].filter(Boolean).join(' · ') || t('wal.s.ready') : t(`wal.s.${d.state}` as MessageKey);
            return (
              <View key={d.key} style={[styles.doc, { borderTopColor: c.line }]} accessibilityLabel={name}>
                <FileText size={20} color={d.state === 'ready' ? c.brand : c.muted} />
                <View style={{ flex: 1 }}>
                  <T variant="label">{name}</T>
                  <T variant="caption" tone="muted">{line}</T>
                  {d.key === 'work_experience' && d.days !== undefined && <T variant="caption" tone="muted">{t('wal.days', { n: d.days })} · {t(d.mentor_signed ? 'wal.mentorSigned' : 'wal.mentorNot')}</T>}
                  {d.state === 'ready' && d.url && (
                    <Button variant="secondary" title={t('wal.open')} icon={<Download size={16} color={c.brand} />} loading={open.isPending && open.variables?.key === d.key && open.variables.enrolment_id === r.enrolment_id}
                      onPress={() => open.mutate({ enrolment_id: r.enrolment_id, key: d.key })} style={styles.button} accessibilityHint={t('wal.downloadLabel', { name })} />
                  )}
                  {d.state === 'to_sign' && (
                    <View style={styles.hint}><PenLine size={14} color={c.brand} /><T variant="caption">{t('wal.signWeb')}</T></View>
                  )}
                </View>
              </View>
            );
          })}
        </Card>
      ))}
    </Screen>
  );
}

const styles = StyleSheet.create({
  card: { marginBottom: space.md },
  doc: { flexDirection: 'row', gap: space.sm, paddingTop: space.sm, marginTop: space.sm, borderTopWidth: StyleSheet.hairlineWidth },
  button: { marginTop: space.xs, alignSelf: 'flex-start' },
  hint: { flexDirection: 'row', alignItems: 'center', gap: space.xs, marginTop: space.xs },
});

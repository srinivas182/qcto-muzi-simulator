import { useEffect, useState } from 'react';
import { Alert, Pressable, StyleSheet, TextInput, View } from 'react-native';
import { useLocalSearchParams } from 'expo-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { attendanceLink, type AttendanceRegister, type AttendanceRow, type AttendanceStatus } from '@simuwork/core';
import { api, ApiError } from '../../../src/lib/api';
import { useAcademy } from '../../../src/lib/academy';
import { useI18n } from '../../../src/lib/i18n';
import { Qr } from '../../../src/staff/Qr';
import { Button, Card, haptics, radius, Screen, space, T, useTheme } from '../../../src/ui';
import Constants from 'expo-constants';

/** Facilitator: run a register from the phone (Sprint 8.4). Small classes scan the phone; big ones use the projector. */
export default function RegisterScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { t } = useI18n();
  const { c } = useTheme();
  const qc = useQueryClient();
  const { academy } = useAcademy();
  const q = useQuery({ queryKey: ['attendance', id], queryFn: () => api<{ data: AttendanceRegister }>(`/attendance-sessions/${id}`), refetchInterval: (r) => (r.state.data?.data.closed ? false : 4000) });
  const r = q.data?.data;
  const [left, setLeft] = useState(30);
  const [editing, setEditing] = useState<AttendanceRow | null>(null);
  useEffect(() => {
    if (!r?.now) return;
    setLeft(r.now.seconds_left);
    const tick = setInterval(() => setLeft((s) => { if (s <= 1) { void qc.invalidateQueries({ queryKey: ['attendance', id] }); return 30; } return s - 1; }), 1000);
    return () => clearInterval(tick);
  }, [r?.now, id, qc]);
  const close = useMutation({ mutationFn: () => api(`/attendance-sessions/${id}/close`, { method: 'POST' }), onSuccess: () => { haptics.success(); void qc.invalidateQueries({ queryKey: ['attendance', id] }); void qc.invalidateQueries({ queryKey: ['staff-today'] }); } });
  const domain = (Constants.expoConfig?.extra?.webPortalDomain as string | undefined) ?? 'simuwork.co.za';
  const origin = `https://${academy?.slug ?? ''}.${domain}`;

  return (
    <Screen title={r ? r.cohort.name : t('at.title')} subtitle={r?.title ?? undefined} refreshing={q.isRefetching} onRefresh={() => void q.refetch()}>
      {r ? (
        <>
          {r.now ? (
            <Card style={{ alignItems: 'center', gap: space.sm }}>
              <T variant="caption" tone="muted">{t('at.scanOrType')}</T>
              <Qr text={attendanceLink(origin, r.id, r.now.code)} label={t('at.qrLabel')} />
              <T style={styles.code} accessibilityLiveRegion="polite">{`${r.now.code.slice(0, 3)} ${r.now.code.slice(3)}`}</T>
              <T variant="caption" tone="muted">{t('at.changes', { n: left })}</T>
            </Card>
          ) : null}
          <View style={styles.counts}>
            {([['at.present', r.counts.present + r.counts.late], ['at.late', r.counts.late], ['at.waiting', r.counts.waiting], ['at.flagged', r.counts.flagged]] as const).map(([k, v]) => (
              <Card key={k} style={styles.count}><T variant="caption" tone="muted">{t(k)}</T><T style={{ fontSize: 22, fontWeight: '800' }}>{String(v)}</T></Card>
            ))}
          </View>
          <Card style={{ padding: 0 }}>
            {r.rows.map((row, i) => (
              <Pressable key={row.enrolment_id} accessibilityRole="button" accessibilityHint={t('at.change')} onPress={() => setEditing(row)} style={[styles.row, i > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: c.line }]}>
                <View style={{ flex: 1 }}>
                  <T style={{ fontWeight: '700' }}>{row.name}</T>
                  {row.flags.length > 0 || row.reason ? (
                    <T variant="caption" style={{ color: '#8A5A00' }}>
                      {[row.flags.includes('outside') ? t('at.flagOutside', { m: row.distance_m ?? 0 }) : null, row.flags.includes('no_location') ? t('at.flagNoLocation') : null, row.flags.includes('offline') ? t('at.flagOffline') : null, row.reason ? t('at.byHand', { reason: row.reason }) : null].filter(Boolean).join(' · ')}
                    </T>
                  ) : null}
                </View>
                <T variant="caption" style={{ fontWeight: '700', color: row.status === 'present' ? c.success : row.status === 'late' ? '#B45309' : row.status === 'absent' ? c.danger : c.muted }}>{t(`at.${row.status}`)}</T>
              </Pressable>
            ))}
          </Card>
          {editing ? <Mark id={id} row={editing} onDone={() => { setEditing(null); void qc.invalidateQueries({ queryKey: ['attendance', id] }); }} /> : null}
          {!r.closed ? <Button variant="secondary" title={t('at.close')} loading={close.isPending} style={{ marginTop: space.lg }}
            onPress={() => Alert.alert(t('at.close'), t('at.closeConfirm', { n: r.counts.waiting }), [{ text: t('common.cancel'), style: 'cancel' }, { text: t('at.close'), style: 'destructive', onPress: () => close.mutate() }])} /> : null}
        </>
      ) : null}
    </Screen>
  );
}

function Mark({ id, row, onDone }: { id: string; row: AttendanceRow; onDone: () => void }) {
  const { t } = useI18n();
  const { c } = useTheme();
  const [status, setStatus] = useState<AttendanceStatus>(row.status === 'waiting' ? 'present' : row.status);
  const [reason, setReason] = useState('');
  const save = useMutation({ mutationFn: () => api(`/attendance-sessions/${id}/marks`, { method: 'POST', body: { enrolment_id: row.enrolment_id, status, reason: reason.trim() } }), onSuccess: () => { haptics.success(); onDone(); } });
  return (
    <Card style={{ marginTop: space.md, gap: space.md }}>
      <T variant="headline">{row.name}</T>
      <View style={{ flexDirection: 'row', gap: space.sm }} accessibilityRole="radiogroup">
        {(['present', 'late', 'absent'] as const).map((s) => (
          <Pressable key={s} accessibilityRole="radio" accessibilityState={{ checked: status === s }} onPress={() => setStatus(s)} style={[styles.choice, { borderColor: status === s ? c.brand : c.line, backgroundColor: status === s ? c.brandSoft : 'transparent' }]}>
            <T style={{ fontWeight: '700', color: status === s ? c.brand : c.text }}>{t(`at.${s}`)}</T>
          </Pressable>
        ))}
      </View>
      <TextInput accessibilityLabel={t('at.reason')} placeholder={t('at.reasonHint')} placeholderTextColor={c.muted} value={reason} onChangeText={setReason} maxLength={200} style={[styles.input, { borderColor: c.line, color: c.text }]} />
      {save.error instanceof ApiError ? <T style={{ color: c.danger }}>{save.error.message}</T> : null}
      <View style={{ flexDirection: 'row', gap: space.sm }}>
        <Button variant="ghost" title={t('common.cancel')} onPress={onDone} style={{ flex: 1 }} />
        <Button title={t('common.save')} disabled={reason.trim().length < 3} loading={save.isPending} onPress={() => save.mutate()} style={{ flex: 1 }} />
      </View>
    </Card>
  );
}

const styles = StyleSheet.create({
  code: { fontSize: 40, fontWeight: '800', letterSpacing: 6, fontVariant: ['tabular-nums'] },
  counts: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm, marginVertical: space.md },
  count: { flexBasis: '47%', flexGrow: 1 },
  row: { flexDirection: 'row', alignItems: 'center', gap: space.md, padding: space.lg, minHeight: 56 },
  choice: { flex: 1, height: 44, borderWidth: 1.5, borderRadius: radius.lg, alignItems: 'center', justifyContent: 'center' },
  input: { height: 48, borderWidth: 1.5, borderRadius: radius.lg, paddingHorizontal: space.md, fontSize: 16 },
});

import { Linking, Pressable, StyleSheet, View } from 'react-native';
import Constants from 'expo-constants';
import { router } from 'expo-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { AttendanceRegister, StaffTodayData } from '@simuwork/core';
import { api, ApiError } from '../lib/api';
import { useAcademy } from '../lib/academy';
import { useI18n } from '../lib/i18n';
import { CalendarCheck, ChevronRight, ClipboardList, Users, Wifi } from '../ui/icons';
import { Button, Card, haptics, radius, SectionLabel, space, T, useTheme } from '../ui';

const time = (iso: string) => new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

/**
 * Staff home in the app (Sprint 8.4): one screen that shows each role only what it uses today. Facilitators
 * open and run registers; mentors confirm workplace days; assessors decide runs; managers see the numbers.
 */
export function StaffHome() {
  const { t } = useI18n();
  const { c } = useTheme();
  const qc = useQueryClient();
  const { academy } = useAcademy();
  const q = useQuery({ queryKey: ['staff-today'], queryFn: () => api<{ data: StaffTodayData }>('/staff/today') });
  const d = q.data?.data;
  const open = useMutation({
    mutationFn: (cohort: string) => {
      const start = new Date();
      start.setSeconds(0, 0);
      return api<{ data: AttendanceRegister }>(`/cohorts/${cohort}/attendance-sessions`, { method: 'POST', body: { starts_at: start.toISOString(), ends_at: new Date(start.getTime() + 3 * 3600_000).toISOString() } });
    },
    onSuccess: (r) => { haptics.success(); void qc.invalidateQueries({ queryKey: ['staff-today'] }); router.push(`/staff/register/${r.data.id}`); },
  });
  const domain = (Constants.expoConfig?.extra?.webPortalDomain as string | undefined) ?? 'simuwork.co.za';
  const host = `${academy?.slug ?? ''}.${domain}`;
  const empty = d && !d.registers && d.mentor_days === undefined && !d.assess && !d.numbers && !d.moderation;

  return (
    <View style={{ gap: space.lg }}>
      {d?.numbers ? (
        <View style={styles.grid}>
          {([['sa.learners', String(d.numbers.learners)], ['sa.attendance', d.numbers.attendance_week === null ? '–' : `${d.numbers.attendance_week}%`], ['sa.atRisk', String(d.numbers.at_risk)], ['sa.runs', String(d.numbers.runs_week)]] as const).map(([k, v]) => (
            <Card key={k} style={[styles.tile, k === 'sa.atRisk' && d.numbers!.at_risk > 0 ? { borderColor: '#F5C26B', backgroundColor: '#FFF7E6' } : null]}>
              <T variant="caption" tone="muted">{t(k)}</T>
              <T style={{ fontSize: 24, fontWeight: '800' }}>{v}</T>
            </Card>
          ))}
        </View>
      ) : null}

      {d?.registers ? (
        <View>
          <SectionLabel>{t('at.title')}</SectionLabel>
          <Card style={{ padding: 0 }}>
            {d.registers.map((r, i) => (
              <Pressable key={r.id} accessibilityRole="link" onPress={() => router.push(`/staff/register/${r.id}`)} style={[styles.row, i > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: c.line }]}>
                <CalendarCheck size={22} color={c.brand} />
                <View style={{ flex: 1 }}>
                  <T style={{ fontWeight: '700' }}>{`${r.cohort.name}${r.title ? ` · ${r.title}` : ''}`}</T>
                  <T variant="caption" tone="muted">{`${time(r.starts_at)}–${time(r.ends_at)} · ${t('at.countLine', { present: r.counts.present + r.counts.late, total: r.counts.present + r.counts.late + r.counts.absent + r.counts.waiting })}`}</T>
                </View>
                <T variant="caption" tone={r.closed ? 'muted' : 'success'} style={{ fontWeight: '700' }}>{t(r.closed ? 'at.closed' : 'at.open')}</T>
              </Pressable>
            ))}
            {(d.classes ?? []).map((cl, i) => (
              <Pressable key={cl.id} accessibilityRole="button" accessibilityLabel={t('sa.openFor', { name: cl.name })} disabled={open.isPending} onPress={() => open.mutate(cl.id)}
                style={[styles.row, (i > 0 || d.registers!.length > 0) && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: c.line }]}>
                <View style={[styles.plus, { backgroundColor: c.brandSoft }]}><T style={{ color: c.brand, fontWeight: '800', fontSize: 18 }}>+</T></View>
                <T style={{ flex: 1 }}>{t('sa.openFor', { name: cl.name })}</T>
              </Pressable>
            ))}
            {(d.classes ?? []).length === 0 && d.registers.length === 0 ? <T tone="muted" style={{ padding: space.lg }}>{t('at.noClasses')}</T> : null}
          </Card>
          {open.error instanceof ApiError ? <T style={{ color: c.danger, marginTop: space.sm }}>{open.error.message}</T> : null}
        </View>
      ) : null}

      {d?.mentor_days !== undefined ? (
        <Pressable accessibilityRole="link" onPress={() => router.push('/staff/mentor')}>
          <Card style={styles.row}>
            <Users size={22} color={c.brand} />
            <View style={{ flex: 1 }}><T style={{ fontWeight: '700' }}>{t('sa.mentorTitle')}</T><T variant="caption" tone="muted">{t('sa.mentorCount', { n: d.mentor_days })}</T></View>
            <ChevronRight size={18} color={c.muted} />
          </Card>
        </Pressable>
      ) : null}

      {d?.moderation ? (
        <Pressable accessibilityRole="link" onPress={() => router.push('/staff/moderate')}>
          <Card style={styles.row}>
            <ClipboardList size={22} color={c.brand} />
            <View style={{ flex: 1 }}><T style={{ fontWeight: '700' }}>{t('sa.modTitle')}</T><T variant="caption" tone="muted">{t('sa.modCount', { n: d.moderation.open })}</T></View>
            <ChevronRight size={18} color={c.muted} />
          </Card>
        </Pressable>
      ) : null}

      {d?.assess ? (
        <View>
          <SectionLabel>{t('sa.assessTitle')}</SectionLabel>
          <Card style={{ padding: 0 }}>
            <View style={[styles.row, { borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: c.line }]}>
              <ClipboardList size={22} color={c.brand} />
              <T style={{ flex: 1 }}>{t('sa.assessCounts', { runs: d.assess.runs, observe: d.assess.observe, mark: d.assess.mark })}</T>
            </View>
            {d.assess.next.length === 0 ? <T tone="muted" style={{ padding: space.lg }}>{t('sa.assessNone')}</T> : d.assess.next.map((r, i) => (
              <Pressable key={r.id} accessibilityRole="link" onPress={() => router.push({ pathname: '/staff/decide', params: { run: JSON.stringify(r) } })} style={[styles.row, i > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: c.line }]}>
                <View style={{ flex: 1 }}>
                  <T style={{ fontWeight: '700' }}>{r.learner}</T>
                  <T variant="caption" tone="muted">{`${r.task.code} · ${r.task.title} · ${r.score ?? '–'}%`}</T>
                </View>
                {r.critical ? <T variant="caption" style={{ color: c.danger, fontWeight: '700' }}>{t('sa.critical')}</T> : null}
                <ChevronRight size={18} color={c.muted} />
              </Pressable>
            ))}
          </Card>
        </View>
      ) : null}

      {empty ? (
        <Card>
          <T variant="headline">{t('m.staff.title')}</T>
          <T tone="muted" style={{ marginTop: 6, marginBottom: space.lg }}>{t('m.staff.body', { host })}</T>
        </Card>
      ) : null}
      <Button variant="ghost" title={t('m.staff.open')} icon={<Wifi size={18} color={c.text} />} onPress={() => void Linking.openURL(`https://${host}`)} />
    </View>
  );
}

const styles = StyleSheet.create({
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
  tile: { flexBasis: '47%', flexGrow: 1, gap: 2 },
  row: { flexDirection: 'row', alignItems: 'center', gap: space.md, padding: space.lg, minHeight: 60 },
  plus: { width: 28, height: 28, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center' },
});

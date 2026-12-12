import { useEffect } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import { Recap } from '../../../src/course/Recap';
import { router, useLocalSearchParams } from 'expo-router';
import { useQuery } from '@tanstack/react-query';
import type { LearnActivity, LearnPath } from '@simuwork/core';
import { PathList } from '../../../src/course/PathList';
import { api } from '../../../src/lib/api';
import { onlineOrPack, packPath } from '../../../src/lib/packs';
import { syncPractice } from '../../../src/lib/practiceQueue';
import { OfflineCard } from '../../../src/learn/OfflineCard';
import { useI18n } from '../../../src/lib/i18n';
import { Box, CalendarCheck, Check, ChevronRight, ClipboardCheck, ListChecks, PlayCircle } from '../../../src/ui/icons';
import { Card, radius, Screen, space, T, useTheme } from '../../../src/ui';

/** Learner: everything in my programme, in order, with what I have done. */
export default function ProgrammeScreen() {
  const { eid } = useLocalSearchParams<{ eid: string }>();
  const { t } = useI18n();
  const { c } = useTheme();
  const data = useQuery({ queryKey: ['learn-activities', eid], queryFn: () => onlineOrPack(eid, () => api<{ data: { progress: number; activities: LearnActivity[] } }>(`/learn/enrolments/${eid}/activities`), (p) => ({
    // Offline: the list comes from the pack (statuses show again once back online).
    data: { progress: 0, activities: [...Object.values(p.lessons).map((l) => ({ id: l.id, kind: 'lesson' as const, code: l.code, title: l.title, minutes: l.minutes })), ...Object.values(p.scenarios).map((s) => ({ id: s.id, kind: 'scenario' as const, code: s.code, title: s.title, minutes: s.minutes }))]
      .map((a) => ({ ...a, summary: null, required: true, content_version: 1, outcomes: [], status: 'new' as const, best_score: null, attempts: 0 })) },
  })) });
  // J1: the path (units, practice tests, recaps) when online; the flat list from the pack when offline.
  const path = useQuery({ queryKey: ['learn-path', eid], retry: 1,
    queryFn: () => onlineOrPack(eid, () => api<{ data: LearnPath }>(`/learn/enrolments/${eid}/path`), (p) => { const x = packPath(p); return x ? { data: x } : undefined; }) });
  const d = data.data?.data;
  const p = path.data?.data;
  // J2: send practice tests taken offline, then show the path with them counted.
  const refetchPath = path.refetch;
  useEffect(() => { void syncPractice().then((n) => { if (n > 0) void refetchPath(); }); }, [refetchPath]);
  return (
    <Screen title={t('lp.title')} refreshing={data.isRefetching} onRefresh={() => void data.refetch()}>
      {d && (
        <>
          <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}><T style={{ fontWeight: '700' }}>{t('lh.progress')}</T><T tone="muted">{`${p?.progress ?? d.progress}%`}</T></View>
          <View style={[styles.bar, { backgroundColor: c.line }]}><View style={{ width: `${p?.progress ?? d.progress}%`, height: '100%', backgroundColor: c.brand }} /></View>
          {p && p.credits.total > 0 && <T variant="caption" style={{ marginTop: 4 }}>{`${t('pth.credits', { earned: p.credits.earned, total: p.credits.total })} · ${t('pth.units', { done: p.units_done, total: p.units })}`}</T>}
          {p && <PathList eid={eid} path={p} />}
          <OfflineCard eid={eid} />
          <Recap eid={eid} />
          <Pressable accessibilityRole="link" onPress={() => router.push(`/learn/${eid}/attendance`)} style={[styles.row, { marginTop: space.lg, borderRadius: radius.lg, borderWidth: 1, borderColor: c.line, backgroundColor: c.surface }]}>
            <CalendarCheck size={22} color={c.brand} />
            <View style={{ flex: 1 }}><T style={{ fontWeight: '700' }}>{t('ck.title')}</T><T variant="caption" tone="muted">{t('ck.cardLead')}</T></View>
            <ChevronRight size={18} color={c.muted} />
          </Pressable>
          <Pressable accessibilityRole="link" onPress={() => router.push(`/learn/${eid}/checklist`)} style={[styles.row, { marginTop: space.sm, borderRadius: radius.lg, borderWidth: 1, borderColor: c.line, backgroundColor: c.surface }]}>
            <ListChecks size={22} color={c.brand} />
            <View style={{ flex: 1 }}><T style={{ fontWeight: '700' }}>{t('jr.title')}</T><T variant="caption" tone="muted">{t('jr.cardLead')}</T></View>
            <ChevronRight size={18} color={c.muted} />
          </Pressable>
          <Pressable accessibilityRole="link" onPress={() => router.push(`/learn/${eid}/assessments`)} style={[styles.row, { marginTop: space.sm, borderRadius: radius.lg, borderWidth: 1, borderColor: c.line, backgroundColor: c.surface }]}>
            <ClipboardCheck size={22} color={c.brand} />
            <View style={{ flex: 1 }}><T style={{ fontWeight: '700' }}>{t('as.title')}</T><T variant="caption" tone="muted">{t('as.cardLead')}</T></View>
            <ChevronRight size={18} color={c.muted} />
          </Pressable>
          {!p && <Card style={{ padding: 0, marginTop: space.lg }}>
            {d.activities.map((a, i) => (
              <Pressable key={a.id} accessibilityRole="button" onPress={() => router.push(`/learn/${eid}/${a.kind === 'lesson' ? 'lesson' : 'simulator'}/${a.id}`)}
                style={[styles.row, i > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: c.line }]}>
                <View style={[styles.icon, { backgroundColor: a.status === 'done' ? c.success : a.kind === 'lesson' ? c.brandSoft : c.nav }]}>
                  {a.status === 'done' ? <Check size={18} color="#FFFFFF" /> : a.kind === 'lesson' ? <PlayCircle size={18} color={c.brand} /> : <Box size={18} color="#FFFFFF" />}
                </View>
                <View style={{ flex: 1 }}>
                  <T style={{ fontWeight: '700' }}>{`${i + 1}. ${a.title}`}</T>
                  <T variant="caption" tone="muted">{`${t(a.kind === 'lesson' ? 'lp.lesson' : 'lp.simulator')} · ${t('lp.minutes', { n: a.minutes })} · ${t(`lp.status.${a.status}`)}`}</T>
                </View>
                <ChevronRight size={18} color={c.muted} />
              </Pressable>
            ))}
          </Card>}
        </>
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  bar: { height: 10, borderRadius: 5, overflow: 'hidden', marginTop: 6 },
  row: { flexDirection: 'row', alignItems: 'center', gap: space.md, padding: space.lg, minHeight: 64 },
  icon: { width: 36, height: 36, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center' },
});

import { useState } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import type { LearnActivity, LearnPath, PathUnit } from '@simuwork/core';
import { useI18n } from '../lib/i18n';
import { Box, Check, ChevronRight, ClipboardCheck, PlayCircle, RotateCcw } from '../ui/icons';
import { Card, radius, space, T, useTheme } from '../ui';

/** J1 on the phone: the programme as units (watch, practise, check) with recap checkpoints; the current unit open. */
export function PathList({ eid, path }: { eid: string; path: LearnPath }) {
  const { t } = useI18n();
  const { c } = useTheme();
  const units = path.stops.filter((s): s is PathUnit => s.type === 'unit');
  const current = (units.find((s) => !s.done && s.number > 0) ?? units.find((s) => !s.done))?.number ?? null;
  const [open, setOpen] = useState<number | null>(current);
  const go = (a: LearnActivity) => router.push(`/learn/${eid}/${a.kind === 'lesson' ? 'lesson' : 'simulator'}/${a.id}`);
  const step = (a: LearnActivity) => (
    <Pressable key={a.id} accessibilityRole="button" onPress={() => go(a)} style={styles.step}>
      <View style={[styles.icon, { backgroundColor: a.status === 'done' ? c.success : c.brandSoft }]}>
        {a.status === 'done' ? <Check size={16} color="#FFFFFF" /> : a.kind === 'lesson' ? <PlayCircle size={16} color={c.brand} /> : <Box size={16} color={c.brand} />}
      </View>
      <View style={{ flex: 1 }}><T style={{ fontWeight: '600' }}>{a.title}</T><T variant="caption" tone="muted">{`${t('lp.minutes', { n: a.minutes })} · ${t(`lp.status.${a.status}`)}`}</T></View>
    </Pressable>
  );
  return (
    <View style={{ gap: space.sm, marginTop: space.lg }}>
      {path.stops.map((s) => {
        if (s.type === 'mock') {
          // P3-3: the mock summative, the last stop.
          return (
            <Pressable key="mock" accessibilityRole="button" onPress={() => router.push(`/learn/${eid}/practice/mock/1`)}
              style={[styles.row, { borderRadius: radius.lg, borderWidth: 1.5, borderColor: s.done ? c.success : c.nav }]}>
              <View style={[styles.num, { backgroundColor: s.done ? c.success : c.nav }]}>{s.done ? <Check size={20} color="#FFFFFF" /> : <ClipboardCheck size={20} color="#FFFFFF" />}</View>
              <View style={{ flex: 1 }}>
                <T style={{ fontWeight: '700' }}>{t('pth.mock')}</T>
                <T variant="caption" tone="muted">{s.best === null ? t('pth.mockLead', { n: s.questions, minutes: s.minutes }) : t('pth.best', { n: s.best })}</T>
              </View>
              <ChevronRight size={18} color={c.muted} />
            </Pressable>
          );
        }
        if (s.type === 'recap') {
          return (
            <Pressable key={`r${s.number}`} accessibilityRole="button" onPress={() => router.push(`/learn/${eid}/practice/recap/${s.number}`)}
              style={[styles.row, { borderRadius: radius.lg, borderWidth: 1.5, borderStyle: 'dashed', borderColor: s.done ? c.success : '#C9A24B' }]}>
              <View style={[styles.num, { backgroundColor: s.done ? c.success : '#C9A24B' }]}>{s.done ? <Check size={20} color="#FFFFFF" /> : <RotateCcw size={20} color="#FFFFFF" />}</View>
              <View style={{ flex: 1 }}>
                <T style={{ fontWeight: '700' }}>{t('pth.recap', { n: s.number })}</T>
                <T variant="caption" tone="muted">{s.best === null ? t('pth.recapLead', { units: s.covers.join(', '), n: s.questions }) : t('pth.best', { n: s.best })}</T>
              </View>
              <ChevronRight size={18} color={c.muted} />
            </Pressable>
          );
        }
        const isOpen = open === s.number;
        return (
          <Card key={`u${s.number}`} style={{ padding: 0, borderColor: s.number === current ? c.brand : c.line, borderWidth: s.number === current ? 2 : 1 }}>
            <Pressable accessibilityRole="button" accessibilityState={{ expanded: isOpen }} onPress={() => setOpen(isOpen ? null : s.number)} style={styles.row}>
              <View style={[styles.num, { backgroundColor: s.done ? c.success : s.number === current ? c.brand : c.line }]}>
                {s.done ? <Check size={20} color="#FFFFFF" /> : <T style={{ fontWeight: '800', color: s.number === current ? '#FFFFFF' : c.text }}>{s.number || '+'}</T>}
              </View>
              <View style={{ flex: 1 }}>
                <T style={{ fontWeight: '700' }}>{s.number === 0 ? t('pth.more') : s.title ?? t('pth.unit', { n: s.number })}</T>
                <T variant="caption" tone="muted">{s.done ? t('pth.done') : `${s.percent}%${s.credits ? ` · ${s.credits} cr` : ''} · ${t('pth.minutes', { n: s.minutes })}`}</T>
                <View style={[styles.bar, { backgroundColor: c.line }]}><View style={{ width: `${s.percent}%`, height: '100%', backgroundColor: s.done ? c.success : c.brand }} /></View>
              </View>
            </Pressable>
            {isOpen && (
              <View style={{ paddingHorizontal: space.md, paddingBottom: space.md }}>
                {s.lessons.length > 0 && <T variant="caption" tone="muted" style={styles.head}>{`1 · ${t('pth.watch')}`}</T>}
                {s.lessons.map(step)}
                {s.simulators.length > 0 && <T variant="caption" tone="muted" style={styles.head}>{`2 · ${t('pth.practise')}`}</T>}
                {s.simulators.map(step)}
                {s.check && (
                  <>
                    <T variant="caption" tone="muted" style={styles.head}>{`3 · ${t('pth.check')}`}</T>
                    <Pressable accessibilityRole="button" onPress={() => router.push(`/learn/${eid}/practice/practice/${s.number}`)} style={styles.step}>
                      <View style={[styles.icon, { backgroundColor: s.check.done ? c.success : c.brandSoft }]}>{s.check.done ? <Check size={16} color="#FFFFFF" /> : <ClipboardCheck size={16} color={c.brand} />}</View>
                      <View style={{ flex: 1 }}><T style={{ fontWeight: '600' }}>{t('pth.checkTitle', { n: s.check.questions })}</T><T variant="caption" tone="muted">{s.check.best === null ? t('pth.notYet') : t('pth.best', { n: s.check.best })}</T></View>
                    </Pressable>
                  </>
                )}
              </View>
            )}
          </Card>
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: space.md, padding: space.md, minHeight: 64 },
  num: { width: 40, height: 40, borderRadius: 20, alignItems: 'center', justifyContent: 'center' },
  bar: { height: 4, borderRadius: 2, overflow: 'hidden', marginTop: 6 },
  head: { fontWeight: '700', marginTop: space.sm, marginBottom: 2 },
  step: { flexDirection: 'row', alignItems: 'center', gap: space.md, paddingVertical: space.sm, minHeight: 48 },
  icon: { width: 30, height: 30, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center' },
});

import { useState } from 'react';
import { Pressable, Share, StyleSheet, View } from 'react-native';
import { router, useLocalSearchParams } from 'expo-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { PASS_MOCK, PASS_PRACTICE, PASS_RECAP, type PracticeQuestion, type PracticeResult } from '@simuwork/core';
import { api, ApiError } from '../../../../../src/lib/api';
import { loadPack } from '../../../../../src/lib/packs';
import { markLocally, queueRun } from '../../../../../src/lib/practiceQueue';
import { useI18n } from '../../../../../src/lib/i18n';
import { CoachSheet } from '../../../../../src/course/CoachSheet';
import { Check, Lightbulb, MessageCircleQuestion, Share2, Sparkles, X } from '../../../../../src/ui/icons';
import { Button, Card, haptics, radius, Screen, space, T, useTheme } from '../../../../../src/ui';

/** J1 on the phone: a unit's practice test or a recap checkpoint, with instant feedback and the coach. */
export default function PracticeScreen() {
  const { eid, kind, n } = useLocalSearchParams<{ eid: string; kind: 'practice' | 'recap' | 'mock'; n: string }>();
  const { t, locale } = useI18n();
  const { c } = useTheme();
  const qc = useQueryClient();
  const isRecap = kind === 'recap';
  const isMock = kind === 'mock'; // P3-3: the mock summative (needs a connection)
  const [round, setRound] = useState(0);
  const [i, setI] = useState(0);
  const [chosen, setChosen] = useState<Record<string, number>>({});
  const [hint, setHint] = useState(false);
  const [coach, setCoach] = useState(false);
  // J2: with no signal, the questions come from the offline pack and the phone marks the test.
  const [offline, setOffline] = useState(false);
  const q = useQuery({ queryKey: ['practice', eid, kind, n, round, locale], staleTime: Infinity, retry: false,
    queryFn: async () => {
      try {
        const qs = (await api<{ data: { questions: PracticeQuestion[] } }>(`/learn/enrolments/${eid}/practice/${kind}/${n}?locale=${locale}`)).data.questions;
        setOffline(false);
        return qs;
      } catch (e) {
        if (!(e instanceof ApiError) || e.status !== 0) throw e;
        const pack = await loadPack(eid);
        const pool = (isMock ? [] : kind === 'recap' ? pack?.practice?.recaps[n]?.questions : pack?.practice?.units[n]?.questions) ?? [];
        if (pool.length === 0) throw e;
        setOffline(true);
        return [...pool].sort(() => Math.random() - 0.5).slice(0, 10);
      }
    } });
  const submit = useMutation({
    mutationFn: async (qs: PracticeQuestion[]): Promise<{ data: PracticeResult; saved?: boolean }> => {
      const answers = qs.filter((x) => x.key in chosen).map((x) => ({ key: x.key, choice: chosen[x.key]! }));
      const local = async () => {
        await queueRun({ eid, kind, n: Number(n), answers, done_at: new Date().toISOString() });
        const m = markLocally(qs, chosen);
        return { data: { ...m, passed: m.score >= (isMock ? PASS_MOCK : isRecap ? PASS_RECAP : PASS_PRACTICE), results: [], unit_done: false, badge: null }, saved: true };
      };
      if (offline) return local();
      try {
        return await api<{ data: PracticeResult }>(`/learn/enrolments/${eid}/practice/${kind}/${n}`, { method: 'POST', body: { answers } });
      } catch (e) {
        if (e instanceof ApiError && e.status === 0) return local(); // the signal dropped during the test
        throw e;
      }
    },
    onSuccess: (r) => { void qc.invalidateQueries({ queryKey: ['learn-path', eid] }); if (r.data.passed) haptics.success(); },
  });
  const title = isMock ? t('pth.mock') : isRecap ? t('pth.recap', { n: Number(n) }) : t('pth.unit', { n: Number(n) });
  const r = submit.data?.data;
  const qs = q.data;
  const cur = qs?.[i];
  const answered = cur ? cur.key in chosen : false;
  const again = () => { setRound((x) => x + 1); setI(0); setChosen({}); setHint(false); submit.reset(); };

  return (
    <Screen title={title}>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
        <T variant="caption" tone="muted" style={{ flex: 1 }}>{offline ? t('pth.offlineNote') : t('pth.practiceNote')}</T>
        <Pressable accessibilityRole="button" onPress={() => setCoach(true)} style={[styles.coach, { borderColor: c.line }]}>
          <MessageCircleQuestion size={18} color={c.brand} /><T style={{ fontWeight: '700', color: c.brand }}>{t('pth.ask')}</T>
        </Pressable>
      </View>
      {q.isError && <Card style={{ marginTop: space.lg }}><T tone="muted">{q.error instanceof ApiError ? q.error.message : t('common.error')}</T></Card>}
      {r ? (
        <Card style={{ marginTop: space.lg, alignItems: 'center', gap: space.sm }}>
          {r.unit_done && <Sparkles size={40} color={c.brand} />}
          <T style={{ fontSize: 40, fontWeight: '800', color: r.passed ? c.success : c.text }}>{`${r.score}%`}</T>
          <T tone="muted">{t('pth.score', { correct: r.correct, total: r.total })}</T>
          <T style={{ textAlign: 'center' }}>{r.unit_done ? `${t('pth.unitDone')} ${t('pth.unitDoneLead')}` : r.passed ? t('pth.passed', { n: r.score }) : t('pth.needed', { n: isMock ? PASS_MOCK : isRecap ? PASS_RECAP : PASS_PRACTICE })}</T>
          {submit.data?.saved && <T tone="muted" style={{ textAlign: 'center' }}>{t('pth.offlineSaved')}</T>}
          {r.unit_done && <Button title={t('pth.share')} icon={<Share2 size={18} color="#FFFFFF" />} onPress={() => void Share.share({ message: `${t('pth.shareText', { unit: r.badge?.title ?? title })}${r.badge?.url ? ` ${r.badge.url}` : ''}` })} />}
          <Button title={t('pth.tryAgain')} variant="secondary" onPress={again} />
          <Button title={t('pth.back')} variant="ghost" onPress={() => router.back()} />
        </Card>
      ) : cur && qs ? (
        <Card style={{ marginTop: space.lg, gap: space.sm }}>
          <T variant="caption" tone="muted">{t('pth.q', { n: i + 1, total: qs.length })}</T>
          <T style={{ fontSize: 17, fontWeight: '700' }}>{cur.prompt}</T>
          {cur.options.map((o, k) => {
            const ok = answered && k === cur.answer;
            const bad = answered && chosen[cur.key] === k && k !== cur.answer;
            return (
              <Pressable key={k} accessibilityRole="button" disabled={answered} onPress={() => { setChosen((x) => ({ ...x, [cur.key]: k })); if (k === cur.answer) haptics.success(); else haptics.warn(); }}
                style={[styles.opt, { borderColor: ok ? c.success : bad ? c.danger : c.line, backgroundColor: ok ? `${c.success}22` : bad ? `${c.danger}1A` : c.surface }]}>
                {ok ? <Check size={18} color={c.success} /> : bad ? <X size={18} color={c.danger} /> : <T style={{ fontWeight: '700', width: 18 }}>{String.fromCharCode(65 + k)}</T>}
                <T style={{ flex: 1 }}>{o}</T>
              </Pressable>
            );
          })}
          {!answered && cur.hint && (hint
            ? <View style={styles.hint}><Lightbulb size={16} color="#B25E00" /><T style={{ flex: 1 }}>{cur.hint}</T></View>
            : <Pressable accessibilityRole="button" onPress={() => setHint(true)} style={styles.hint}><Lightbulb size={16} color={c.brand} /><T style={{ color: c.brand, fontWeight: '700' }}>{t('pth.hint')}</T></Pressable>)}
          {answered && (
            <>
              <T style={{ fontWeight: '800' }}>{t(chosen[cur.key] === cur.answer ? 'pth.right' : 'pth.wrong')}</T>
              {chosen[cur.key] !== cur.answer && <T>{t('pth.answerWas', { answer: cur.options[cur.answer] ?? '' })}</T>}
              {!!cur.explain && <T tone="muted">{cur.explain}</T>}
              <Button title={t(i === qs.length - 1 ? 'pth.finish' : 'pth.next')} loading={submit.isPending}
                onPress={() => { if (i === qs.length - 1) submit.mutate(qs); else { setI(i + 1); setHint(false); } }} />
            </>
          )}
        </Card>
      ) : null}
      <CoachSheet eid={eid} unit={isRecap || isMock ? null : Number(n)} open={coach} onClose={() => setCoach(false)} />
    </Screen>
  );
}

const styles = StyleSheet.create({
  coach: { flexDirection: 'row', alignItems: 'center', gap: 6, borderWidth: 1, borderRadius: radius.lg, paddingHorizontal: space.md, minHeight: 44 },
  opt: { flexDirection: 'row', alignItems: 'center', gap: space.md, borderWidth: 1.5, borderRadius: radius.lg, padding: space.md, minHeight: 52 },
  hint: { flexDirection: 'row', alignItems: 'center', gap: space.sm, paddingVertical: space.sm },
});

import { useState } from 'react';
import { Pressable, StyleSheet, TextInput, View } from 'react-native';
import { router } from 'expo-router';
import { useMutation, useQuery } from '@tanstack/react-query';
import type { AskAnswer, AskStatus, AskTurn } from '@simuwork/core';
import { api, ApiError } from '../lib/api';
import { useI18n } from '../lib/i18n';
import { useMic } from '../lib/mic';
import { readParts, stopReading } from '../lib/reader';
import { Mic, Sparkles, Square, Volume2 } from '../ui/icons';
import { Button, radius, Sheet, space, T, useTheme } from '../ui';

/** The app's own screen for a web path the assistant links to, or null when the app has no such screen. */
export function appPath(path: string): string | null {
  const m = /^\/learn\/enrolments\/([0-9a-f-]+)(\/practice\/(practice|recap)\/\d+)?$/.exec(path);
  if (m) return `/learn/${m[1]}${m[2] ?? ''}`;
  return ({ '/learn': '/home', '/learn/simulate': '/simulate', '/learn/courses': '/courses', '/learn/progress': '/progress' } as Record<string, string>)[path] ?? null;
}

/** J3a on the phone: the "Ask" button and sheet. Answers can be read aloud by the phone's own voice. */
export function AskButton({ learner }: { learner: boolean }) {
  const { t } = useI18n();
  const [open, setOpen] = useState(false);
  const status = useQuery({ queryKey: ['ask-status'], staleTime: 5 * 60_000, retry: false, queryFn: async () => (await api<{ data: AskStatus }>('/assistant')).data });
  if (!status.data?.enabled || !status.data.available) return null;
  return (
    <>
      <Pressable accessibilityRole="button" accessibilityLabel={t('ask.button')} onPress={() => setOpen(true)} style={styles.button}>
        <Sparkles size={16} color="#FFFFFF" /><T style={{ color: '#FFFFFF', fontWeight: '700' }}>{t('ask.button')}</T>
      </Pressable>
      <AskSheet open={open} onClose={() => { stopReading(); setOpen(false); }} left={status.data.left} learner={learner} />
    </>
  );
}

function AskSheet({ open, onClose, left: start, learner }: { open: boolean; onClose: () => void; left: number; learner: boolean }) {
  const { t, locale } = useI18n();
  const { c } = useTheme();
  const [text, setText] = useState('');
  const [turns, setTurns] = useState<AskTurn[]>([]);
  const [left, setLeft] = useState(start);
  const ask = useMutation({
    mutationFn: (question: string) => api<{ data: AskAnswer }>('/assistant/ask', { method: 'POST', body: { question, page: '/learn', locale, history: turns.slice(-6).map((x) => ({ q: x.q, a: x.a })) } }),
    onSuccess: (r, q) => { setTurns((x) => [...x, { q, a: r.data.answer, links: r.data.links }]); setLeft(r.data.left); setText(''); },
  });
  const send = (q: string) => { const v = q.trim(); if (v.length >= 2 && !ask.isPending) ask.mutate(v); };
  // M1: speak the question; the words fill the box, and the learner sends them (or edits first).
  const mic = useMic('/assistant/listen', locale, (words) => setText(words));
  const listening = mic.state === 'listening';
  const ideas = learner ? (['ask.s.learner1', 'ask.s.learner2', 'ask.s.learner3'] as const) : (['ask.s.staff1', 'ask.s.staff2', 'ask.s.staff3'] as const);
  return (
    <Sheet open={open} onClose={onClose} title={t('ask.title')}>
      {turns.length === 0 && ideas.map((k) => (
        <Pressable key={k} accessibilityRole="button" onPress={() => send(t(k))} style={[styles.idea, { borderColor: c.line }]}><T>{t(k)}</T></Pressable>
      ))}
      {turns.map((x, i) => (
        <View key={i} style={{ gap: 6, marginTop: space.sm }}>
          <T style={{ fontWeight: '700' }}>{x.q}</T>
          <View style={[styles.answer, { backgroundColor: c.brandSoft }]}>
            <T>{x.a}</T>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 6 }}>
              {x.links.map((l) => appPath(l.path)).map((p, k) => p && (
                <Pressable key={k} accessibilityRole="link" onPress={() => { onClose(); router.push(p as never); }} style={[styles.link, { borderColor: c.brand }]}>
                  <T style={{ color: c.brand, fontWeight: '700' }}>{x.links[k]!.label}</T>
                </Pressable>
              ))}
              <Pressable accessibilityRole="button" accessibilityLabel={t('ask.readAloud')} onPress={() => readParts([{ clips: [], text: x.a }], locale)} style={styles.link}>
                <Volume2 size={18} color={c.brand} />
              </Pressable>
            </View>
          </View>
        </View>
      ))}
      {ask.isPending && <T tone="muted" style={{ marginTop: space.sm }}>{t('ask.thinking')}</T>}
      {ask.isError && <T style={{ color: c.danger, marginTop: space.sm }}>{ask.error instanceof ApiError ? ask.error.message : t('ask.unavailable')}</T>}
      <TextInput value={text} onChangeText={setText} maxLength={600} placeholder={t('ask.placeholder')} placeholderTextColor={c.muted} accessibilityLabel={t('ask.placeholder')}
        style={[styles.input, { borderColor: c.line, color: c.text, backgroundColor: c.surface }]} />
      <View style={{ flexDirection: 'row', gap: 8, alignItems: 'center' }}>
        <Pressable accessibilityRole="button" accessibilityLabel={listening ? t('sim.say.stop') : t('ask.mic')} disabled={mic.state === 'sending'}
          onPress={() => { if (listening) mic.stop(); else void mic.start(); }} style={[styles.mic, { borderColor: c.brand, backgroundColor: listening ? c.brand : c.surface }]}>
          {listening ? <Square size={16} color="#FFFFFF" /> : <Mic size={18} color={c.brand} />}
        </Pressable>
        <View style={{ flex: 1 }}><Button title={t('ask.send')} loading={ask.isPending} disabled={text.trim().length < 2} onPress={() => send(text)} /></View>
      </View>
      {listening ? <T variant="caption" tone="muted">{t('sim.say.listening')}</T> : null}
      {mic.state === 'blocked' ? <T variant="caption" style={{ color: c.danger }}>{t('sim.say.blocked')}</T> : null}
      {mic.state === 'failed' ? <T variant="caption" style={{ color: c.danger }}>{mic.error ?? t('sim.say.failed')}</T> : null}
      <T variant="caption" tone="muted" style={{ marginTop: 6 }}>{`${t('ask.private')} ${t('ask.left', { n: left })}`}</T>
    </Sheet>
  );
}

const styles = StyleSheet.create({
  button: { flexDirection: 'row', alignItems: 'center', gap: 6, alignSelf: 'flex-start', marginTop: space.md, paddingHorizontal: space.md, minHeight: 40, borderRadius: radius.lg, backgroundColor: 'rgba(255,255,255,0.18)' },
  idea: { borderWidth: 1, borderRadius: radius.lg, padding: space.md, marginTop: space.sm, minHeight: 48, justifyContent: 'center' },
  answer: { borderRadius: radius.lg, padding: space.md },
  link: { borderWidth: 1, borderColor: 'transparent', borderRadius: radius.md, paddingHorizontal: 10, minHeight: 36, justifyContent: 'center' },
  mic: { width: 48, height: 48, borderRadius: 24, borderWidth: 1.5, alignItems: 'center', justifyContent: 'center' },
  input: { borderWidth: 1.5, borderRadius: radius.md, padding: space.md, fontSize: 16, marginVertical: space.sm, minHeight: 48 },
});

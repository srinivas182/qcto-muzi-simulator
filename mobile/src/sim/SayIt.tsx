import { useState } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import { matchSpoken } from '@simuwork/core';
import { useMic } from '../lib/mic';
import { useI18n } from '../lib/i18n';
import { Mic, Square } from '../ui/icons';
import { radius, space, T, useTheme } from '../ui';

/**
 * M1: say a reply out loud in a simulator. The words are matched to the closest reply on screen, as on the web; a
 * confident match counts as choosing it, otherwise the learner sees what was heard and taps the reply they meant.
 */
export function SayIt({ replies, onPick }: { replies: string[]; onPick: (index: number) => void }) {
  const { t, locale } = useI18n();
  const { c } = useTheme();
  const [heard, setHeard] = useState<string | null>(null);
  const mic = useMic('/learn/listen', locale, (text) => {
    const m = matchSpoken(text, replies);
    if (m.index === null) setHeard(text); else { setHeard(null); onPick(m.index); }
  });
  const listening = mic.state === 'listening';
  return (
    <View style={{ gap: 6, marginBottom: space.sm }}>
      <Pressable accessibilityRole="button" accessibilityLabel={t(listening ? 'sim.say.stop' : 'sim.say.start')} disabled={mic.state === 'sending'}
        onPress={() => { setHeard(null); if (listening) mic.stop(); else void mic.start(); }}
        style={[styles.button, { borderColor: c.brand, backgroundColor: listening ? c.brand : c.surface, opacity: mic.state === 'sending' ? 0.6 : 1 }]}>
        {listening ? <Square size={16} color="#FFFFFF" /> : <Mic size={18} color={c.brand} />}
        <T style={{ fontWeight: '700', color: listening ? '#FFFFFF' : c.brand }}>{t(listening ? 'sim.say.stop' : 'sim.say.start')}</T>
      </Pressable>
      {listening ? <T variant="caption" tone="muted">{t('sim.say.listening')}</T> : null}
      {mic.state === 'sending' ? <T variant="caption" tone="muted">{t('sim.say.sending')}</T> : null}
      {heard ? <T variant="caption">{t('sim.say.heard', { text: heard })}</T> : null}
      {mic.state === 'blocked' ? <T variant="caption" style={{ color: c.danger }}>{t('sim.say.blocked')}</T> : null}
      {mic.state === 'failed' ? <T variant="caption" style={{ color: c.danger }}>{mic.error ?? t('sim.say.failed')}</T> : null}
      {mic.state === 'idle' && !heard ? <T variant="caption" tone="muted">{t('sim.say.note')}</T> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  button: { flexDirection: 'row', alignItems: 'center', gap: 8, alignSelf: 'flex-start', borderWidth: 1.5, borderRadius: radius.lg, paddingHorizontal: space.md, minHeight: 44 },
});

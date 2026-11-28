import { StyleSheet, View } from 'react-native';
import Svg, { Circle, Path } from 'react-native-svg';
import { moodOf, transcriptOf, type SimState } from '@simuwork/core';
import { useI18n } from '../lib/i18n';
import { radius, space, T, useTheme } from '../ui';
import { Headset, Store } from '../ui/icons';

const MOODS = ['sim.talk.mood0', 'sim.talk.mood1', 'sim.talk.mood2', 'sim.talk.mood3', 'sim.talk.mood4'] as const;

/**
 * The conversation kit (Sprint 6.3) in the app: drawn natively, so it works offline with no extra download.
 * What has been said, what the customer says now, and how they feel. The replies are the step's choices.
 */
export function Talk({ scene, state, line }: { scene: string; state: SimState; line: string | null }) {
  const { t } = useI18n();
  const { c } = useTheme();
  const mood = moodOf(state);
  const Icon = scene === 'phone-call' ? Headset : Store;
  const bubble = (who: 'customer' | 'you', text: string, key: string, now = false) => (
    <View key={key} accessibilityLabel={`${t(who === 'you' ? 'sim.talk.you' : 'sim.talk.customer')}: ${text}`}
      style={[styles.bubble, who === 'you' ? { alignSelf: 'flex-end', backgroundColor: c.brand } : { alignSelf: 'flex-start', backgroundColor: c.surface2 }, now && { borderWidth: 2, borderColor: c.brand }]}>
      <T style={{ color: who === 'you' ? '#FFFFFF' : c.text }}>{text}</T>
    </View>
  );
  return (
    <View style={[styles.box, { borderColor: c.line, backgroundColor: c.surface }]}>
      <View style={styles.head}>
        <Face mood={mood} />
        <View style={{ flex: 1 }}>
          <View style={styles.row}><Icon size={16} color={c.brand} /><T style={{ fontWeight: '700' }}>{t(scene === 'phone-call' ? 'sim.talk.call' : 'sim.talk.counter')}</T></View>
          <T variant="caption" tone="muted" accessibilityLiveRegion="polite">{t('sim.talk.feels', { mood: t(MOODS[mood + 2] ?? 'sim.talk.mood2') })}</T>
        </View>
      </View>
      <View style={{ gap: space.sm }}>
        {transcriptOf(state).flatMap((x) => [...(x.customer ? [bubble('customer', x.customer, `${x.step}c`)] : []), bubble('you', x.reply, `${x.step}y`)])}
        {line ? bubble('customer', line, 'now', true) : null}
      </View>
    </View>
  );
}

/** A simple drawn face: mood -2 (angry) to 2 (happy). Same drawing as the web. */
export function Face({ mood }: { mood: number }) {
  const brow = mood < 0 ? -mood * 2 : 0;
  const fill = ['#FCA5A5', '#FCD34D', '#E5E7EB', '#A7F3D0', '#6EE7B7'][mood + 2];
  return (
    <Svg width={48} height={48} viewBox="0 0 48 48" accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
      <Circle cx={24} cy={24} r={22} fill={fill} />
      <Circle cx={17} cy={20} r={2.6} fill="#1F2937" />
      <Circle cx={31} cy={20} r={2.6} fill="#1F2937" />
      <Path d={`M12 ${13 - brow} L21 ${13 + brow}`} stroke="#1F2937" strokeWidth={2} strokeLinecap="round" />
      <Path d={`M36 ${13 - brow} L27 ${13 + brow}`} stroke="#1F2937" strokeWidth={2} strokeLinecap="round" />
      <Path d={`M15 32 Q24 ${32 + mood * 4} 33 32`} stroke="#1F2937" strokeWidth={2.4} fill="none" strokeLinecap="round" />
    </Svg>
  );
}

const styles = StyleSheet.create({
  box: { borderWidth: 1, borderRadius: radius.lg, padding: space.md, marginBottom: space.md, gap: space.md },
  head: { flexDirection: 'row', alignItems: 'center', gap: space.md },
  row: { flexDirection: 'row', alignItems: 'center', gap: 6 },
  bubble: { maxWidth: '85%', borderRadius: radius.lg, paddingHorizontal: space.md, paddingVertical: space.sm },
});

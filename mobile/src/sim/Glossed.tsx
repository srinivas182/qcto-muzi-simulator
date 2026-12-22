import { useState } from 'react';
import { Text, View } from 'react-native';
import { glossaryParts, type GlossaryGroup } from '@simuwork/core';
import { useI18n } from '../lib/i18n';
import { T } from '../ui';

/**
 * SL-2: a line with its job words marked (dotted underline and ⓘ). Tapping a job word shows its meaning underneath;
 * tapping again hides it. The same words and meanings as the web.
 */
export function Glossed({ text, group = 'it', style }: { text: string; group?: GlossaryGroup; style?: object }) {
  const { t } = useI18n();
  const parts = glossaryParts(text, group);
  const [open, setOpen] = useState<string | null>(null);
  const shown = parts.find((p) => p.meaning && p.text === open);
  return (
    <View style={{ flex: 1 }}>
      <T tone="inverse" accessibilityLiveRegion="polite" style={style}>
        {parts.map((p, i) => (p.meaning
          ? <Text key={i} accessibilityRole="button" accessibilityLabel={t('gl.what', { word: p.text })} onPress={() => setOpen((o) => (o === p.text ? null : p.text))}
            style={{ textDecorationLine: 'underline', textDecorationStyle: 'dotted' }}>{`${p.text} ⓘ`}</Text>
          : <Text key={i}>{p.text}</Text>))}
      </T>
      {shown ? <T tone="inverse" style={{ marginTop: 6, opacity: 0.95, fontSize: 15, lineHeight: 21 }}>{`${shown.text}: ${shown.meaning}`}</T> : null}
    </View>
  );
}

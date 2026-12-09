import { forwardRef, useState, type ComponentRef } from 'react';
import { Pressable, StyleSheet, TextInput, View, type TextInputProps } from 'react-native';
import { useI18n } from '../lib/i18n';
import { Eye, EyeOff } from './icons';
import { T } from './Text';
import { radius, useTheme } from './theme';

export const Field = forwardRef<ComponentRef<typeof TextInput>, TextInputProps & { label: string; hint?: string; error?: string; big?: boolean }>(function Field(
  { label, hint, error, big, style, onFocus, onBlur, secureTextEntry, ...rest },
  ref,
) {
  const { c } = useTheme();
  const { t } = useI18n();
  const [focused, setFocused] = useState(false);
  // Passwords get an eye button to show or hide what was typed.
  const [shown, setShown] = useState(false);
  return (
    <View style={styles.wrap}>
      <T variant="caption" style={{ color: c.text, fontWeight: '700', marginBottom: 6 }}>{label}</T>
      <View>
      <TextInput
        ref={ref}
        secureTextEntry={secureTextEntry && !shown}
        accessibilityLabel={label}
        accessibilityHint={error ?? hint}
        placeholderTextColor={c.muted}
        selectionColor={c.brand}
        onFocus={(e) => { setFocused(true); onFocus?.(e); }}
        onBlur={(e) => { setFocused(false); onBlur?.(e); }}
        style={[
          styles.input,
          big && styles.big,
          { color: c.text, backgroundColor: c.surface, borderColor: error ? c.danger : focused ? c.brand : c.line },
          focused && { shadowColor: c.brand, shadowOpacity: 0.25, shadowRadius: 8, shadowOffset: { width: 0, height: 0 } },
          secureTextEntry && { paddingRight: 52 },
          style,
        ]}
        {...rest}
      />
      {secureTextEntry && (
        <Pressable onPress={() => setShown((v) => !v)} accessibilityRole="button" accessibilityState={{ selected: shown }} accessibilityLabel={t(shown ? 'common.hidePassword' : 'common.showPassword')}
          hitSlop={8} style={styles.eye}>
          {shown ? <EyeOff size={22} color={c.muted} /> : <Eye size={22} color={c.muted} />}
        </Pressable>
      )}
      </View>
      {error ? <T variant="caption" tone="danger" style={styles.note} accessibilityLiveRegion="polite">{error}</T> : hint ? <T variant="caption" tone="muted" style={styles.note}>{hint}</T> : null}
    </View>
  );
});

const styles = StyleSheet.create({
  wrap: { marginBottom: 16 },
  input: { minHeight: 54, borderWidth: 1.5, borderRadius: radius.md, paddingHorizontal: 16, fontSize: 17 },
  big: { fontSize: 28, fontWeight: '700', letterSpacing: 10, textAlign: 'center' },
  note: { marginTop: 6 },
  eye: { position: 'absolute', right: 0, top: 0, bottom: 0, width: 52, alignItems: 'center', justifyContent: 'center' },
});

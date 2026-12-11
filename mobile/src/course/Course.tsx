import { useEffect, useRef, useState } from 'react';
import { AccessibilityInfo, Animated, Easing, Linking, Pressable, StyleSheet, View } from 'react-native';
import Svg, { Circle, Ellipse, G, Path, Rect } from 'react-native-svg';
import { highlightParts, type ContentAssetItem, type LessonBlock } from '@simuwork/core';
import { readParts } from '../lib/reader';
import { useI18n } from '../lib/i18n';
import { ChevronLeft, ChevronRight, Pause, Play, RotateCcw, Square } from '../ui/icons';
import { haptics, radius, space, T, useTheme } from '../ui';
import { EXPLAINER_ICON, SCENE_TINTS } from './ExplainerIcons';

function useReducedMotion(): boolean {
  const [r, setR] = useState(false);
  useEffect(() => { void AccessibilityInfo.isReduceMotionEnabled().then(setR); }, []);
  return r;
}

/** An animated explainer on the phone (W4): each scene springs in and is read aloud; the next follows the voice. */
export function Explainer({ b, clips, locale }: { b: Extract<LessonBlock, { type: 'explainer' }>; clips: string[]; locale: string }) {
  const { t } = useI18n();
  const { c } = useTheme();
  const reduced = useReducedMotion();
  const [i, setI] = useState(0);
  const [playing, setPlaying] = useState(false);
  const pop = useRef(new Animated.Value(1)).current;
  const stop = useRef<(() => void) | null>(null);
  const n = b.captions.length;
  useEffect(() => () => stop.current?.(), []);
  useEffect(() => {
    if (reduced) return;
    pop.setValue(0);
    Animated.spring(pop, { toValue: 1, friction: 5, tension: 120, useNativeDriver: true }).start();
  }, [i, pop, reduced]);
  useEffect(() => {
    if (!playing) return;
    let done = false;
    stop.current = readParts([{ clips: clips[i] ? [clips[i]!] : [], text: b.captions[i]! }], locale, (p) => {
      if (p < 0 && !done) { done = true; if (i < n - 1) setI(i + 1); else setPlaying(false); }
    });
    return () => { done = true; stop.current?.(); };
  }, [playing, i, n, b.captions, clips, locale]);
  const Icon = EXPLAINER_ICON[b.icons[i] ?? 'idea'] ?? EXPLAINER_ICON.idea;
  const tint = SCENE_TINTS[i % SCENE_TINTS.length]!;
  const [before, hi, after] = highlightParts(b.captions[i] ?? '', b.highlights[i] ?? '');
  return (
    <View accessibilityLabel={t('ex.label', { n: i + 1, of: n })} style={[styles.box, { borderColor: c.line, backgroundColor: c.surface }]}>
      <View style={[styles.stage, { backgroundColor: `${tint}14` }]}>
        <Animated.View style={[styles.iconWrap, { backgroundColor: c.surface, borderColor: c.line }, { transform: [{ scale: pop }, { rotate: pop.interpolate({ inputRange: [0, 1], outputRange: ['-12deg', '0deg'] }) }], opacity: pop }]}>
          <Icon size={48} color={tint} strokeWidth={1.75} />
        </Animated.View>
        <T accessibilityLiveRegion="polite" style={styles.caption}>
          {before}{hi ? <T style={[styles.caption, { backgroundColor: `${tint}33` }]}>{hi}</T> : null}{after}
        </T>
      </View>
      <View style={[styles.bar, { borderTopColor: c.line }]}>
        <Pressable accessibilityRole="button" accessibilityLabel={t('ex.back')} disabled={i === 0} onPress={() => setI(i - 1)} hitSlop={8}><ChevronLeft size={24} color={i === 0 ? c.line : c.muted} /></Pressable>
        <Pressable accessibilityRole="button" accessibilityLabel={t(playing ? 'ex.pause' : 'ex.play')} onPress={() => { haptics.tap(); if (!playing && i === n - 1) setI(0); setPlaying(!playing); }} style={[styles.play, { backgroundColor: c.brand }]}>
          {playing ? <Pause size={20} color="#fff" /> : i === n - 1 ? <RotateCcw size={20} color="#fff" /> : <Play size={20} color="#fff" />}
        </Pressable>
        <Pressable accessibilityRole="button" accessibilityLabel={t('ex.next')} disabled={i === n - 1} onPress={() => setI(i + 1)} hitSlop={8}><ChevronRight size={24} color={i === n - 1 ? c.line : c.muted} /></Pressable>
        <View style={styles.dots}>{b.captions.map((_, k) => <View key={k} style={{ height: 6, width: k === i ? 18 : 6, borderRadius: 3, backgroundColor: k <= i ? tint : c.line }} />)}</View>
      </View>
    </View>
  );
}

const LOOKS = { thandi: { skin: '#8D5A3B', hair: '#1F1410', top: '#6D5EF6', bg: '#EEEAFE' }, sipho: { skin: '#6B4329', hair: '#120C08', top: '#0EA5A4', bg: '#E0F7F6' } } as const;

/** The animated narrator (W4): an original drawn presenter whose mouth moves while speaking. */
function Face({ who, speaking }: { who: 'thandi' | 'sipho'; speaking: boolean }) {
  const lk = LOOKS[who];
  const [open, setOpen] = useState(1.6);
  useEffect(() => {
    if (!speaking) { setOpen(1.6); return; }
    const id = setInterval(() => setOpen((o) => (o > 3 ? 1.8 : 4.5)), 140);
    return () => clearInterval(id);
  }, [speaking]);
  return (
    <Svg width={84} height={84} viewBox="0 0 120 120">
      <Circle cx="60" cy="60" r="60" fill={lk.bg} />
      <Path d="M18 120c4-22 21-34 42-34s38 12 42 34z" fill={lk.top} />
      <Rect x="51" y="74" width="18" height="16" rx="6" fill={lk.skin} />
      {who === 'thandi' ? <G><Circle cx="60" cy="44" r="30" fill={lk.hair} /><Circle cx="60" cy="18" r="14" fill={lk.hair} /></G> : <Path d="M32 46c0-20 12-30 28-30s28 10 28 30v-6c-6-8-16-11-28-11s-22 3-28 11z" fill={lk.hair} />}
      <Ellipse cx="60" cy="54" rx="24" ry="27" fill={lk.skin} />
      <Ellipse cx="51" cy="50" rx="3" ry="3.6" fill="#140d0a" />
      <Ellipse cx="69" cy="50" rx="3" ry="3.6" fill="#140d0a" />
      <Path d="M46 42q5-3 10 0M64 42q5-3 10 0" stroke="#140d0a" strokeWidth="2" fill="none" strokeLinecap="round" />
      <Ellipse cx="60" cy="66" rx="7" ry={open} fill="#3b1410" />
    </Svg>
  );
}

/**
 * The presenter's intro (W4): the animated narrator speaks the script (no data beyond the voice). When HQ made a
 * real presenter video and data saver is off, it can be watched in the phone's player.
 */
export function AvatarIntro({ b, assets, clips, locale, dataSaver }: { b: Extract<LessonBlock, { type: 'avatar' }>; assets: Record<string, ContentAssetItem>; clips: string[]; locale: string; dataSaver: boolean }) {
  const { t } = useI18n();
  const { c } = useTheme();
  const [speaking, setSpeaking] = useState(false);
  const stop = useRef<(() => void) | null>(null);
  useEffect(() => () => stop.current?.(), []);
  const video = b.video_asset_id && !dataSaver ? assets[b.video_asset_id] : undefined;
  // A4: the academy's trainer names the video they present; the drawn narrator keeps the stock name.
  const name = video && b.presenter_name ? b.presenter_name : t(`av.name.${b.presenter}`);
  return (
    <View style={[styles.box, styles.row, { borderColor: c.line, backgroundColor: c.surface, padding: space.lg, alignItems: 'flex-start' }]}>
      <Face who={b.presenter} speaking={speaking} />
      <View style={{ flex: 1, gap: space.xs }}>
        <T variant="caption" style={{ color: c.brand, fontWeight: '800' }}>{t('av.says', { name })}</T>
        <T>{b.script}</T>
        <Pressable accessibilityRole="button" accessibilityLabel={t(speaking ? 'lv.stopReading' : 'av.listen', { name })}
          onPress={() => { haptics.tap(); if (speaking) { stop.current?.(); setSpeaking(false); return; } setSpeaking(true); stop.current = readParts([{ clips, text: b.script }], locale, (p) => { if (p < 0) setSpeaking(false); }); }}
          style={[styles.listen, { backgroundColor: c.brand }]}>
          {speaking ? <Square size={14} color="#fff" /> : <Play size={16} color="#fff" />}
          <T tone="inverse" style={{ fontWeight: '700', fontSize: 14 }}>{t(speaking ? 'lv.stopReading' : 'av.listen', { name })}</T>
        </Pressable>
        {video ? <Pressable accessibilityRole="link" onPress={() => void Linking.openURL(video.url)}><T style={{ color: c.brand, fontWeight: '700' }}>{t('av.watch', { name })}</T></Pressable> : null}
      </View>
    </View>
  );
}

/** A flashcard that flips (W4). */
export function FlipCard({ front, back, flipped, onFlip }: { front: string; back: string; flipped: boolean; onFlip: () => void }) {
  const { t } = useI18n();
  const { c } = useTheme();
  const reduced = useReducedMotion();
  const turn = useRef(new Animated.Value(flipped ? 1 : 0)).current;
  useEffect(() => {
    if (reduced) { turn.setValue(flipped ? 1 : 0); return; }
    Animated.timing(turn, { toValue: flipped ? 1 : 0, duration: 380, easing: Easing.out(Easing.cubic), useNativeDriver: true }).start();
  }, [flipped, turn, reduced]);
  const frontRot = turn.interpolate({ inputRange: [0, 1], outputRange: ['0deg', '180deg'] });
  const backRot = turn.interpolate({ inputRange: [0, 1], outputRange: ['180deg', '360deg'] });
  return (
    <Pressable accessibilityRole="button" accessibilityState={{ selected: flipped }} accessibilityLabel={flipped ? `${t('fc.answer')}: ${back}` : `${t('fc.question')}: ${front}. ${t('fc.tapToFlip')}`}
      onPress={() => { haptics.tap(); onFlip(); }} style={{ height: 240 }}>
      <Animated.View style={[styles.card, { backgroundColor: c.surface, borderColor: c.line, transform: [{ perspective: 1000 }, { rotateY: frontRot }] }]}>
        <T variant="caption" style={{ color: c.brand, fontWeight: '800' }}>{t('fc.question')}</T>
        <T style={styles.cardText}>{front}</T>
        <T variant="caption" tone="muted">{t('fc.tapToFlip')}</T>
      </Animated.View>
      <Animated.View style={[styles.card, { backgroundColor: '#0B0F2A', borderColor: '#0B0F2A', transform: [{ perspective: 1000 }, { rotateY: backRot }] }]}>
        <T variant="caption" style={{ color: '#ffffffaa', fontWeight: '800' }}>{t('fc.answer')}</T>
        <T tone="inverse" style={[styles.cardText, { fontSize: 18 }]}>{back}</T>
      </Animated.View>
    </Pressable>
  );
}

/** Flashcards inside a lesson (W4). */
export function CardsBlock({ b }: { b: Extract<LessonBlock, { type: 'cards' }> }) {
  const { t } = useI18n();
  const { c } = useTheme();
  const [i, setI] = useState(0);
  const [flipped, setFlipped] = useState(false);
  const n = b.fronts.length;
  if (n === 0) return null;
  return (
    <View style={{ gap: space.sm }}>
      <T variant="caption" tone="muted">{t('fc.inLesson', { n: i + 1, of: n })}</T>
      <FlipCard key={i} front={b.fronts[i]!} back={b.backs[i] ?? ''} flipped={flipped} onFlip={() => setFlipped(!flipped)} />
      <View style={[styles.row, { justifyContent: 'space-between' }]}>
        <Pressable accessibilityRole="button" disabled={i === 0} onPress={() => { setI(i - 1); setFlipped(false); }}><T style={{ color: i === 0 ? c.line : c.muted, fontWeight: '700' }}>{t('fc.prev')}</T></Pressable>
        <Pressable accessibilityRole="button" disabled={i === n - 1} onPress={() => { setI(i + 1); setFlipped(false); }}><T style={{ color: i === n - 1 ? c.line : c.brand, fontWeight: '700' }}>{t('fc.next')}</T></Pressable>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  box: { borderWidth: 1, borderRadius: radius.lg, overflow: 'hidden' },
  stage: { alignItems: 'center', justifyContent: 'center', gap: space.md, paddingVertical: space.xl, paddingHorizontal: space.lg, minHeight: 220 },
  iconWrap: { width: 96, height: 96, borderRadius: 28, borderWidth: 1, alignItems: 'center', justifyContent: 'center' },
  caption: { fontSize: 18, fontWeight: '700', textAlign: 'center', lineHeight: 25 },
  bar: { flexDirection: 'row', alignItems: 'center', gap: space.md, paddingHorizontal: space.md, paddingVertical: space.sm, borderTopWidth: StyleSheet.hairlineWidth },
  play: { width: 40, height: 40, borderRadius: 20, alignItems: 'center', justifyContent: 'center' },
  dots: { marginLeft: 'auto', flexDirection: 'row', gap: 5 },
  row: { flexDirection: 'row', alignItems: 'center', gap: space.md },
  listen: { flexDirection: 'row', alignItems: 'center', gap: 6, alignSelf: 'flex-start', borderRadius: 999, paddingHorizontal: 14, paddingVertical: 8, marginTop: space.xs },
  card: { position: 'absolute', inset: 0, borderWidth: 1, borderRadius: 24, alignItems: 'center', justifyContent: 'center', gap: space.md, padding: space.xl, backfaceVisibility: 'hidden' },
  cardText: { fontSize: 20, fontWeight: '800', textAlign: 'center' },
});

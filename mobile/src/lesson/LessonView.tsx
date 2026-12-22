import { useEffect, useMemo, useRef, useState } from 'react';
import { Image, Linking, Pressable, StyleSheet, View } from 'react-native';
import { useAudioPlayer, useAudioPlayerStatus } from 'expo-audio';
import { lessonReading, withoutSpareIntro, type ContentAssetItem, type LessonBlock } from '@simuwork/core';
import { clipsFor, phoneLanguages, readParts } from '../lib/reader';
import { AvatarIntro, CardsBlock, Explainer } from '../course/Course';
import { useI18n } from '../lib/i18n';
import { Box, Check, Headphones, PlayCircle, Sparkles, Square, Volume2, X } from '../ui/icons';
import { haptics, radius, space, T, useTheme } from '../ui';

/**
 * A lesson's blocks on the phone. Data saver (on by default) keeps narration as text, shows a picture only
 * when tapped, and replaces video with its text, so a lesson costs a few kilobytes.
 */
export function LessonView({ blocks: given, assets, scenarios, dataSaver, onAnswer, onTry, audio, locale = 'en' }: {
  blocks: LessonBlock[]; assets: Record<string, ContentAssetItem>; scenarios: Record<string, string>; dataSaver: boolean;
  onAnswer: (blockId: string, correct: boolean) => void; onTry: (code: string) => void;
  /** Natural voice clips per block (W2.4); saved on the phone with an offline pack. */
  audio?: Record<string, string[]>; locale?: string;
}) {
  const blocks = useMemo(() => withoutSpareIntro(given), [given]);
  const { t } = useI18n();
  const { c } = useTheme();
  const [phoneVoice, setPhoneVoice] = useState(true);
  const [current, setCurrent] = useState<string | null>(null);
  const stop = useRef<(() => void) | null>(null);
  useEffect(() => { void phoneLanguages().then((l) => setPhoneVoice(l.some((x) => x.startsWith(locale)))); }, [locale]);
  useEffect(() => () => stop.current?.(), []);
  const parts = useMemo(() => lessonReading(blocks, audio).map((p) => ({ ...p, clips: clipsFor(p.clips, dataSaver, phoneVoice) })), [blocks, audio, dataSaver, phoneVoice]);
  const readable = new Set(parts.map((p) => p.blockId));
  // "You learned" (W4): the key points again at the end.
  const learned = blocks.flatMap((b) => (b.type === 'keypoints' ? b.items : [])).slice(0, 6);
  // SL-3: the plan first, then one part at a time with Back and Next; reading aloud turns the pages with it.
  const shown = blocks.filter((b) => !(b.type === 'check' && b.bank));
  const [page, setPage] = useState(0);
  const at = Math.min(page, Math.max(0, shown.length - 1));
  const [followed, setFollowed] = useState<string | null>(null);
  if (current !== followed) {
    setFollowed(current);
    const i = current ? shown.findIndex((b) => b.id === current) : -1;
    if (i >= 0) setPage(i);
  }
  const turn = (to: number) => { stop.current?.(); setPage(to); };
  const plan = [
    shown.some((b) => ['video', 'classroom', 'avatar', 'explainer', 'narration'].includes(b.type)) && t('sl.plan.watch'),
    learned.length > 0 && t('sl.plan.learn', { n: learned.length }),
    shown.some((b) => b.type === 'check') && t(shown.filter((b) => b.type === 'check').length === 1 ? 'sl.plan.question' : 'sl.plan.questions', { n: shown.filter((b) => b.type === 'check').length }),
    shown.some((b) => b.type === 'try') && t('sl.plan.try'),
  ].filter((x): x is string => !!x);
  const readFrom = (blockId: string) => {
    stop.current?.();
    const list = parts.slice(Math.max(0, parts.findIndex((p) => p.blockId === blockId)));
    stop.current = readParts(list, locale, (i) => setCurrent(i < 0 ? null : list[i]!.blockId));
  };
  return (
    <View style={{ gap: space.lg }}>
      {parts.length > 0 && (
        <View style={[styles.readBar, { backgroundColor: c.surface, borderColor: c.line }]}>
          <Headphones size={20} color={c.brand} />
          <T variant="caption" style={{ flex: 1 }}>{t(current ? 'lv.reading' : 'lv.readHint')}</T>
          <Pressable accessibilityRole="button" accessibilityLabel={t(current ? 'lv.stopReading' : 'lv.readToMe')} onPress={() => { haptics.tap(); if (current) stop.current?.(); else readFrom(parts[0]!.blockId); }}
            style={[styles.readBtn, { backgroundColor: current ? c.text : c.brand }]}>
            {current ? <Square size={14} color="#FFFFFF" /> : <Volume2 size={16} color="#FFFFFF" />}
            <T tone="inverse" style={{ fontWeight: '700', fontSize: 14 }}>{t(current ? 'lv.stopReading' : 'lv.readToMe')}</T>
          </Pressable>
        </View>
      )}
      {at === 0 && plan.length > 0 ? (
        <View style={[styles.readBar, { backgroundColor: c.surface, borderColor: c.line, flexDirection: 'column', alignItems: 'stretch' }]}>
          <T style={{ fontWeight: '800', fontSize: 16 }}>{t('sl.plan.title')}</T>
          {plan.map((x, i) => <T key={i} style={{ fontSize: 15 }}>{`${i + 1}. ${x}`}</T>)}
        </View>
      ) : null}
      {shown.length > 1 ? <T variant="caption" tone="muted">{t('sl.part', { n: at + 1, total: shown.length })}</T> : null}
      {shown.slice(at, at + 1).map((b) => (
        <View key={b.id} style={current === b.id ? [styles.reading, { borderColor: c.brand, backgroundColor: c.brandSoft }] : undefined}>
          {readable.has(b.id) && current !== b.id
            ? <Pressable accessibilityRole="button" accessibilityLabel={t('lv.readFromHere')} hitSlop={10} onPress={() => readFrom(b.id)} style={[styles.readHere, { backgroundColor: c.surface, borderColor: c.line }]}><Volume2 size={15} color={c.muted} /></Pressable>
            : null}
          <Block b={b} assets={assets} scenarios={scenarios} dataSaver={dataSaver} onAnswer={onAnswer} onTry={onTry} clips={clipsFor(audio?.[b.id] ?? [], dataSaver, phoneVoice)} locale={locale} />
        </View>
      ))}
      {shown.length > 1 ? (
        <View style={{ flexDirection: 'row', gap: space.sm }}>
          {at > 0 ? <Pressable accessibilityRole="button" onPress={() => turn(at - 1)} style={[styles.pageBtn, { borderColor: c.line }]}><T style={{ fontWeight: '700' }}>{t('sl.back')}</T></Pressable> : null}
          {at < shown.length - 1 ? <Pressable accessibilityRole="button" onPress={() => turn(at + 1)} style={[styles.pageBtn, { flex: 1, backgroundColor: c.brand, borderColor: c.brand }]}><T tone="inverse" style={{ fontWeight: '800' }}>{t('sl.next', { what: t(partKey(shown[at + 1]!)) })}</T></Pressable> : null}
        </View>
      ) : null}
      {learned.length > 0 && at === shown.length - 1 ? (
        <View style={[styles.learned, { backgroundColor: c.nav }]}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: space.sm }}><Sparkles size={18} color="#FFD45C" /><T tone="inverse" style={{ fontWeight: '800', fontSize: 16 }}>{t('lv.youLearned')}</T></View>
          {learned.map((x, k) => <View key={k} style={{ flexDirection: 'row', gap: space.sm }}><Check size={16} color="#6FD49A" /><T tone="inverse" style={{ flex: 1, opacity: 0.9 }}>{x}</T></View>)}
        </View>
      ) : null}
    </View>
  );
}

/** SL-3: what kind of part comes next, for the Next button. */
const partKey = (b: LessonBlock) => (['video', 'classroom', 'avatar', 'explainer', 'narration'].includes(b.type) ? 'sl.kind.watch' : b.type === 'check' ? 'sl.kind.question'
  : b.type === 'keypoints' ? 'sl.kind.steps' : b.type === 'mistakes' ? 'sl.kind.mistakes' : b.type === 'cards' ? 'sl.kind.cards' : b.type === 'try' ? 'sl.kind.try' : 'sl.kind.read') as 'sl.kind.read';

/** Light Markdown: **bold** only, and line breaks. */
function Rich({ text }: { text: string }) {
  return <T style={{ lineHeight: 24 }}>{text.split(/(\*\*[^*]+\*\*)/g).map((part, i) => (part.startsWith('**') ? <T key={i} style={{ fontWeight: '700' }}>{part.slice(2, -2)}</T> : part))}</T>;
}

function Block({ b, assets, scenarios, dataSaver, onAnswer, onTry, clips, locale }: {
  b: LessonBlock; assets: Record<string, ContentAssetItem>; scenarios: Record<string, string>; dataSaver: boolean;
  onAnswer: (blockId: string, correct: boolean) => void; onTry: (code: string) => void; clips: string[]; locale: string;
}) {
  const { t } = useI18n();
  const { c } = useTheme();
  const [showPicture, setShowPicture] = useState(false);
  switch (b.type) {
    case 'text':
      return <Rich text={b.body} />;
    case 'keypoints':
      return <View style={{ gap: space.sm }}>{b.items.map((it, i) => <View key={i} style={[styles.point, { backgroundColor: c.surface, borderColor: c.line }]}><Sparkles size={16} color={c.brand} /><T style={{ flex: 1 }}>{it}{b.examples?.[i] ? <T style={{ fontWeight: '700', color: '#0B7A5C' }}>{`\n${b.examples[i]}`}</T> : null}</T></View>)}</View>;
    case 'narration': {
      const audio = b.audio_asset_id ? assets[b.audio_asset_id] : undefined;
      return (
        <View style={[styles.narration, { backgroundColor: c.brandSoft }]}>
          <T style={{ lineHeight: 24 }}>{b.script}</T>
          {audio && !dataSaver ? <Listen url={audio.url} /> : null}
        </View>
      );
    }
    case 'image': {
      const a = assets[b.asset_id];
      return (
        <View>
          {a && (!dataSaver || showPicture)
            ? <Image source={{ uri: a.url }} style={styles.image} accessibilityLabel={b.alt} resizeMode="cover" />
            : <Pressable accessibilityRole="button" onPress={() => setShowPicture(true)} style={[styles.imagePlaceholder, { backgroundColor: c.surface, borderColor: c.line }]}><T tone="brand">{t('lv.showPicture')}</T></Pressable>}
          <T variant="caption" tone="muted" style={{ marginTop: 6 }}>{b.alt}</T>
        </View>
      );
    }
    case 'video':
      return <View style={[styles.point, { backgroundColor: c.surface, borderColor: c.line }]}><Rich text={b.text} /></View>;
    case 'classroom': {
      // V-1: the classroom video opens in the phone's player (it streams; nothing is kept on the phone).
      const v = b.video_asset_id ? assets[(dataSaver ? b.low_asset_id : null) ?? b.video_asset_id] : undefined;
      return v ? (
        <Pressable accessibilityRole="link" onPress={() => void Linking.openURL(v.url)} style={[styles.point, { backgroundColor: c.surface, borderColor: c.line }]}>
          <T style={{ color: c.brand, fontWeight: '800' }}>{t('lv.watchClass')}</T>
          {b.seconds ? <T variant="caption" tone="muted">{t('lv.watchClassMin', { min: Math.max(1, Math.round(b.seconds / 60)) })}</T> : null}
        </Pressable>
      ) : null;
    }
    case 'check':
      return <CheckBlock b={b} onAnswer={onAnswer} />;
    case 'explainer':
      return <Explainer b={b} clips={clips} locale={locale} />;
    case 'avatar':
      return <AvatarIntro b={b} assets={assets} clips={clips} locale={locale} dataSaver={dataSaver} />;
    case 'cards':
      return <CardsBlock b={b} />;
    case 'mistakes':
      return (
        <View style={{ gap: space.sm }}>
          <T variant="caption" tone="muted">{t('lv.mistakes')}</T>
          {b.wrongs.map((w, i) => (
            <View key={i} style={[styles.mistake, { backgroundColor: c.surface, borderColor: c.line }]}>
              <View style={styles.row}><X size={16} color="#B42318" /><T style={{ flex: 1, color: '#B42318' }}>{w}</T></View>
              <View style={styles.row}><Check size={16} color="#0B7A5C" /><T style={{ flex: 1, color: '#0B7A5C', fontWeight: '700' }}>{b.rights[i]}</T></View>
              {b.whys[i] ? <T variant="caption" tone="muted" style={{ paddingLeft: 24 }}>{b.whys[i]}</T> : null}
            </View>
          ))}
        </View>
      );
    case 'try':
      return (
        <Pressable accessibilityRole="button" onPress={() => onTry(b.activity_code)} style={[styles.try, { backgroundColor: c.nav }]}>
          <Box size={26} color="#FFFFFF" />
          <View style={{ flex: 1 }}><T variant="caption" tone="inverse" style={{ opacity: 0.75 }}>{t('lv.tryIt')}</T><T tone="inverse" style={{ fontWeight: '700' }}>{scenarios[b.activity_code] ?? b.activity_code}</T></View>
        </Pressable>
      );
  }
}

function Listen({ url }: { url: string }) {
  const { t } = useI18n();
  const { c } = useTheme();
  const player = useAudioPlayer(url);
  const status = useAudioPlayerStatus(player);
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={t('lv.listen')} onPress={() => (status.playing ? player.pause() : player.play())} style={[styles.listen, { borderColor: c.brand }]}>
      <PlayCircle size={20} color={c.brand} /><T tone="brand" style={{ fontWeight: '700' }}>{t('lv.listen')}</T>
    </Pressable>
  );
}

function CheckBlock({ b, onAnswer }: { b: Extract<LessonBlock, { type: 'check' }>; onAnswer: (blockId: string, correct: boolean) => void }) {
  const { t } = useI18n();
  const { c } = useTheme();
  // "Fix it": a wrong first answer gets a hint and one more try; only the first answer counts.
  const [picks, setPicks] = useState<number[]>([]);
  const picked = picks[picks.length - 1] ?? null;
  const done = picked === b.answer || picks.length >= 2;
  const retrying = picks.length === 1 && !done;
  return (
    <View style={[styles.check, { borderColor: c.line }]}>
      <T variant="overline" tone="muted">{t('lv.quickCheck')}</T>
      <T style={{ fontWeight: '700', marginTop: 4, fontSize: 17 }}>{b.prompt}</T>
      <View style={{ gap: space.sm, marginTop: space.md }}>
        {b.options.map((o, i) => {
          const right = done && i === b.answer;
          const wrong = picks.includes(i) && i !== b.answer;
          return (
            <Pressable key={i} accessibilityRole="button" accessibilityState={{ disabled: done || wrong, selected: picked === i }} disabled={done || wrong}
              onPress={() => { if (picks.length === 0) onAnswer(b.id, i === b.answer); setPicks((p) => [...p, i]); (i === b.answer ? haptics.success : haptics.warn)(); }}
              style={[styles.option, { borderColor: right ? c.success : wrong ? c.danger : c.line, backgroundColor: c.surface, opacity: done && !right && !wrong ? 0.6 : 1 }]}>
              {right ? <Check size={18} color={c.success} /> : wrong ? <X size={18} color={c.danger} /> : <View style={[styles.dot, { borderColor: c.line }]} />}
              <T style={{ flex: 1 }}>{o}</T>
            </Pressable>
          );
        })}
      </View>
      {retrying && <T accessibilityLiveRegion="polite" style={{ marginTop: space.md }}><T style={{ fontWeight: '700' }}>{`${t('lv.notQuite')} `}</T>{b.hint || t('lv.tryOnce')}</T>}
      {done && <T accessibilityLiveRegion="polite" style={{ marginTop: space.md }}><T style={{ fontWeight: '700' }}>{`${t(picked === b.answer ? (picks.length > 1 ? 'lv.fixedIt' : 'lv.right') : 'lv.notQuite')} `}</T>{b.explain}</T>}
    </View>
  );
}

const styles = StyleSheet.create({
  pageBtn: { minHeight: 48, borderRadius: radius.md, borderWidth: 1.5, paddingHorizontal: space.lg, alignItems: 'center', justifyContent: 'center' },
  learned: { borderRadius: radius.lg, padding: space.lg, gap: space.sm },
  readBar: { flexDirection: 'row', alignItems: 'center', gap: space.sm, padding: space.md, borderRadius: radius.lg, borderWidth: 1 },
  readBtn: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 14, paddingVertical: 8, borderRadius: 999 },
  readHere: { position: 'absolute', right: -4, top: -4, zIndex: 2, width: 30, height: 30, borderRadius: 15, borderWidth: 1, alignItems: 'center', justifyContent: 'center' },
  reading: { borderWidth: 2, borderRadius: radius.lg, padding: space.sm, margin: -space.sm - 2 },
  point: { flexDirection: 'row', gap: space.sm, alignItems: 'flex-start', padding: space.md, borderRadius: radius.md, borderWidth: 1 },
  mistake: { gap: 4, padding: space.md, borderRadius: radius.md, borderWidth: 1 },
  row: { flexDirection: 'row', gap: space.sm, alignItems: 'flex-start' },
  narration: { padding: space.lg, borderRadius: radius.lg, gap: space.md },
  listen: { flexDirection: 'row', alignItems: 'center', gap: 8, alignSelf: 'flex-start', paddingHorizontal: space.md, minHeight: 44, borderRadius: radius.md, borderWidth: 1.5 },
  image: { width: '100%', aspectRatio: 4 / 3, borderRadius: radius.md },
  imagePlaceholder: { height: 120, borderRadius: radius.md, borderWidth: 1, borderStyle: 'dashed', alignItems: 'center', justifyContent: 'center' },
  check: { padding: space.lg, borderRadius: radius.lg, borderWidth: 1 },
  option: { flexDirection: 'row', alignItems: 'center', gap: space.sm, minHeight: 52, paddingHorizontal: space.md, borderRadius: radius.md, borderWidth: 1.5 },
  dot: { width: 18, height: 18, borderRadius: 9, borderWidth: 2 },
  try: { flexDirection: 'row', alignItems: 'center', gap: space.md, padding: space.lg, borderRadius: radius.lg, minHeight: 72 },
});

import { useCallback, useEffect, useRef, useState } from 'react';
import { Pressable, StyleSheet, TextInput, View } from 'react-native';
import AsyncStorage from '@react-native-async-storage/async-storage';
import NetInfo from '@react-native-community/netinfo';
import { router } from 'expo-router';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { CameraView, useCameraPermissions } from 'expo-camera';
import * as Location from 'expo-location';
import { ATTENDANCE_AT_RISK, attendanceStreak, parseAttendanceQr, type AttendanceCheckIn, type AttendanceFlag, type AttendanceStatus, type MyAttendance, intlLocale } from '@simuwork/core';
import { api, ApiError } from '../lib/api';
import { useI18n } from '../lib/i18n';
import { compressPhoto } from '../lib/photo';
import { Camera, Check, Flame, MapPin, ScanLine, WifiOff } from '../ui/icons';
import { Button, Card, haptics, radius, Screen, space, T, useTheme } from '../ui';

type Waiting = AttendanceCheckIn & { selfie?: string };
type Result = { status: AttendanceStatus; flags: AttendanceFlag[] };
const KEY = 'sw.attendance';
const load = async (): Promise<Waiting[]> => { try { return JSON.parse((await AsyncStorage.getItem(KEY)) ?? '[]') as Waiting[]; } catch { return []; } };
const uuid = () => 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (ch) => { const r = (Math.random() * 16) | 0; return (ch === 'x' ? r : (r & 0x3) | 0x8).toString(16); });

async function send(w: Waiting): Promise<Result> {
  const { selfie, ...body } = w;
  const form = new FormData();
  for (const [k, v] of Object.entries(body)) if (v !== undefined && v !== null) form.append(k, typeof v === 'boolean' ? (v ? '1' : '0') : String(v));
  if (selfie) form.append('selfie', { uri: selfie, name: 'me.jpg', type: 'image/jpeg' } as unknown as Blob);
  return (await api<{ data: Result }>('/learn/attendance/check-in', { method: 'POST', body: form })).data;
}

/** Where the phone is, once, if the learner allows it (never required: GPS indoors often fails). */
async function where(): Promise<Location.LocationObject | null> {
  try {
    const p = await Location.requestForegroundPermissionsAsync();
    if (!p.granted) return null;
    return await Promise.race([Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.High }), new Promise<null>((ok) => setTimeout(() => ok(null), 8000))]);
  } catch { return null; }
}

/**
 * Learner: check in to class (Sprint 8.3). Scan the class screen's QR code (or type the six digits), add a
 * selfie if asked, and the phone adds its location once. With no signal, the check-in waits on the phone with
 * the moment it was made, and is sent when the phone is online again.
 */
export function CheckIn({ eid, session: scannedSession, code: scannedCode }: { eid?: string; session?: string; code?: string }) {
  const { t, locale } = useI18n();
  const { c } = useTheme();
  const qc = useQueryClient();
  const mine = useQuery({ queryKey: ['my-attendance', eid], enabled: !!eid, queryFn: () => api<{ data: MyAttendance }>(`/learn/enrolments/${eid}/attendance`) });
  const [session, setSession] = useState(scannedSession);
  const [code, setCode] = useState(scannedCode ?? '');
  const [camera, setCamera] = useState<'scan' | 'selfie' | null>(null);
  const [selfie, setSelfie] = useState<string | null>(null);
  const [consent, setConsent] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState<Result | 'queued' | null>(null);
  const [queued, setQueued] = useState(0);
  const [needSelfie, setNeedSelfie] = useState(false);
  const [perm, ask] = useCameraPermissions();
  const cam = useRef<CameraView>(null);
  const handled = useRef(false);

  const flush = useCallback(async () => {
    let sent = 0;
    for (const w of await load()) {
      try { await send(w); sent++; } catch (e) { if (!(e instanceof ApiError) || e.status === 0) break; }
      await AsyncStorage.setItem(KEY, JSON.stringify((await load()).filter((x) => x.client_id !== w.client_id)));
    }
    setQueued((await load()).length);
    if (sent) void qc.invalidateQueries({ queryKey: ['my-attendance'] });
  }, [qc]);
  useEffect(() => {
    void flush();
    return NetInfo.addEventListener((s) => { if (s.isConnected) void flush(); });
  }, [flush]);

  const submit = async () => {
    setBusy(true); setError(null);
    const pos = await where();
    const w: Waiting = {
      client_id: uuid(), ...(eid ? { enrolment_id: eid } : {}), session_id: session ?? null, code: code.replace(/\D/g, ''),
      latitude: pos?.coords.latitude ?? null, longitude: pos?.coords.longitude ?? null, accuracy_m: pos?.coords.accuracy ? Math.round(pos.coords.accuracy) : null,
      consent: selfie ? consent : undefined, selfie: selfie ?? undefined,
    };
    try {
      setDone(await send(w));
      haptics.success();
      void qc.invalidateQueries({ queryKey: ['my-attendance'] });
    } catch (e) {
      if (e instanceof ApiError && e.status !== 0) {
        haptics.warn();
        const first = Object.entries(e.errors)[0];
        setError(first?.[0] === 'consent' ? t('ck.needConsent') : first?.[0] === 'selfie' ? t('ck.selfieRequired') : first?.[1]?.[0] ?? e.message);
        if (first?.[0] === 'selfie') setNeedSelfie(true);
      } else {
        await AsyncStorage.setItem(KEY, JSON.stringify([...(await load()), { ...w, at: new Date().toISOString(), offline: true }]));
        setQueued((await load()).length); setDone('queued');
      }
    } finally { setBusy(false); }
  };

  const m = mine.data?.data;
  const selfieAsked = needSelfie || !!m?.selfie_required;
  const streak = m ? attendanceStreak(m.sessions) : 0;

  if (camera && perm?.granted) {
    return (
      <View style={styles.camRoot}>
        <CameraView ref={cam} style={StyleSheet.absoluteFill} facing={camera === 'scan' ? 'back' : 'front'}
          barcodeScannerSettings={camera === 'scan' ? { barcodeTypes: ['qr'] } : undefined}
          onBarcodeScanned={camera === 'scan' ? ({ data }) => {
            if (handled.current) return;
            const hit = parseAttendanceQr(data);
            if (!hit) { haptics.warn(); return; }
            handled.current = true; haptics.success();
            setSession(hit.session_id); setCode(hit.code); setCamera(null);
          } : undefined} />
        <View style={styles.camBar}>
          {camera === 'selfie' && <Button title={t('ck.selfie')} onPress={async () => {
            const shot = await cam.current?.takePictureAsync({ quality: 0.7 });
            if (!shot) return;
            try { setSelfie(await compressPhoto(shot.uri)); } catch { setError(t('as.lb.photoFail')); }
            setCamera(null);
          }} />}
          <Button variant="ghost" title={t('common.cancel')} onPress={() => setCamera(null)} />
        </View>
      </View>
    );
  }

  return (
    <Screen title={t('ck.title')} refreshing={mine.isRefetching} onRefresh={() => void mine.refetch()}>
      {done ? (
        <Card style={{ alignItems: 'center', gap: space.md, paddingVertical: space.xl }}>
          {done === 'queued' ? <WifiOff size={48} color="#8A5A00" /> : <View style={[styles.tick, { backgroundColor: c.success }]}><Check size={40} color="#fff" /></View>}
          <T variant="title" style={{ textAlign: 'center' }}>{t(done === 'queued' ? 'ck.queued' : done.status === 'late' ? 'ck.inLate' : 'ck.in')}</T>
          {done !== 'queued' && streak > 0 ? <View style={styles.row}><Flame size={20} color="#C2410C" /><T style={{ color: '#C2410C', fontWeight: '700' }}>{t('ck.streak', { n: streak })}</T></View> : null}
          {done !== 'queued' && done.flags.includes('outside') ? <T variant="caption" tone="muted" style={{ textAlign: 'center' }}>{t('ck.outside')}</T> : null}
          <Button title={t('ck.toClass')} onPress={() => router.replace(eid ? `/learn/${eid}` : '/home')} />
        </Card>
      ) : (
        <Card style={{ gap: space.md }}>
          <T tone="muted">{t(session ? 'ck.scanned' : 'ck.lead')}</T>
          <Button variant="secondary" title={t('ck.scan')} icon={<ScanLine size={18} color={c.brand} />} onPress={async () => { handled.current = false; if (perm?.granted || (await ask()).granted) setCamera('scan'); }} />
          <TextInput accessibilityLabel={t('ck.code')} value={code} onChangeText={(v) => setCode(v.replace(/[^\d ]/g, ''))} keyboardType="number-pad" maxLength={7} placeholder="000 000" placeholderTextColor={c.muted}
            style={[styles.code, { borderColor: c.line, color: c.text, backgroundColor: c.surface }]} />
          <Pressable accessibilityRole="button" onPress={async () => { if (perm?.granted || (await ask()).granted) setCamera('selfie'); }} style={[styles.row, styles.chip, { borderColor: c.line }]}>
            <Camera size={18} color={c.text} /><T style={{ fontWeight: '600' }}>{t(selfie ? 'ck.selfieAgain' : 'ck.selfie')}</T>
          </Pressable>
          {selfie ? (
            <Pressable accessibilityRole="checkbox" accessibilityState={{ checked: consent }} onPress={() => setConsent(!consent)} style={[styles.row, { alignItems: 'flex-start' }]}>
              <View style={[styles.box, { borderColor: consent ? c.brand : c.line, backgroundColor: consent ? c.brand : 'transparent' }]}>{consent ? <Check size={14} color="#fff" /> : null}</View>
              <T variant="caption" tone="muted" style={{ flex: 1 }}>{t('ck.consent')}</T>
            </Pressable>
          ) : null}
          {selfieAsked && !selfie ? <T variant="caption" style={{ color: '#8A5A00', fontWeight: '600' }}>{t('ck.selfieRequired')}</T> : null}
          <View style={styles.row}><MapPin size={14} color={c.muted} /><T variant="caption" tone="muted" style={{ flex: 1 }}>{t('ck.location')}</T></View>
          {error ? <T accessibilityRole="alert" style={{ color: c.danger }}>{error}</T> : null}
          <Button title={t('ck.send')} loading={busy} disabled={code.replace(/\D/g, '').length !== 6 || (!!selfie && !consent) || (selfieAsked && !selfie)} onPress={() => void submit()} />
        </Card>
      )}
      {queued > 0 ? <View style={[styles.row, styles.note]}><WifiOff size={16} color="#7A4B00" /><T style={{ flex: 1, color: '#7A4B00' }}>{t('ck.waiting', { n: queued })}</T></View> : null}
      {eid && m ? (
        <Card style={{ marginTop: space.md, gap: space.sm }}>
          <View style={styles.row}>
            <View style={{ flex: 1 }}><T style={{ fontSize: 26, fontWeight: '800', color: m.rate !== null && m.rate < ATTENDANCE_AT_RISK ? c.danger : c.text }}>{m.rate === null ? '–' : `${m.rate}%`}</T><T variant="caption" tone="muted">{t('ck.rate')}</T></View>
            <View style={{ alignItems: 'flex-end' }}><View style={styles.row}><Flame size={20} color="#C2410C" /><T style={{ fontSize: 22, fontWeight: '800', color: '#C2410C' }}>{String(streak)}</T></View><T variant="caption" tone="muted">{t('ck.inARow')}</T></View>
          </View>
          {m.rate !== null && m.rate < ATTENDANCE_AT_RISK ? <T variant="caption" style={{ color: c.danger }}>{t('ck.atRisk', { n: ATTENDANCE_AT_RISK })}</T> : null}
          <View style={styles.dots} accessibilityLabel={t('ck.history')}>
            {[...m.sessions].reverse().map((s) => (
              <View key={s.id} accessibilityLabel={new Date(s.starts_at).toLocaleDateString(intlLocale(locale))} style={[styles.dot, s.status ? { backgroundColor: s.status === 'present' ? '#16A34A' : s.status === 'late' ? '#F59E0B' : '#DC2626' } : { borderWidth: 1, borderStyle: 'dashed', borderColor: c.line }]} />
            ))}
          </View>
        </Card>
      ) : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: space.sm },
  code: { height: 64, borderWidth: 1.5, borderRadius: radius.lg, textAlign: 'center', fontSize: 30, fontWeight: '800', letterSpacing: 8 },
  chip: { borderWidth: 1, borderRadius: radius.lg, paddingHorizontal: space.md, minHeight: 44 },
  box: { width: 20, height: 20, borderRadius: 5, borderWidth: 1.5, alignItems: 'center', justifyContent: 'center', marginTop: 2 },
  note: { backgroundColor: '#FFF4E5', borderRadius: radius.md, padding: space.md, marginTop: space.md },
  tick: { width: 80, height: 80, borderRadius: 40, alignItems: 'center', justifyContent: 'center' },
  dots: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  dot: { width: 18, height: 18, borderRadius: 5 },
  camRoot: { flex: 1, backgroundColor: '#000' },
  camBar: { position: 'absolute', bottom: 40, left: 24, right: 24, gap: space.sm },
});

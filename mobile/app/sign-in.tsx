import { useRef, useState, type ComponentRef } from 'react';
import { Pressable, StyleSheet, TextInput, View } from 'react-native';
import { router } from 'expo-router';
import { Mail, Smartphone } from '../src/ui/icons';
import { api, ApiError } from '../src/lib/api';
import { useAcademy } from '../src/lib/academy';
import { mobileClient, saveTrust, useAuth, type TokenResponse } from '../src/lib/auth';
import { useI18n } from '../src/lib/i18n';
import { AcademyMark, Button, Field, haptics, radius, Screen, space, T, useTheme } from '../src/ui';

type Step = 'phone' | 'code' | 'email' | 'two-factor' | 'new-phone'; // 'new-phone': SEC-1d option A

export default function SignIn() {
  const { t } = useI18n();
  const { c, dark } = useTheme();
  const { academy, forget } = useAcademy();
  const { signedIn } = useAuth();
  const [step, setStep] = useState<Step>('phone');
  const [phone, setPhone] = useState('');
  const [sentTo, setSentTo] = useState('');
  const [code, setCode] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [challenge, setChallenge] = useState('');
  const [birth, setBirth] = useState(''); // SEC-1d: a learner on a new phone types DD/MM/YYYY, or a code from the facilitator
  const [hasBirth, setHasBirth] = useState(false);
  const [byCode, setByCode] = useState(false);
  const [testCode, setTestCode] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<ApiError | null>(null);
  const passwordRef = useRef<ComponentRef<typeof TextInput>>(null);

  const run = async (fn: () => Promise<void>) => {
    setBusy(true);
    setError(null);
    try {
      await fn();
    } catch (e) {
      haptics.warn();
      setError(e instanceof ApiError ? (e.status === 0 ? new ApiError(0, t('common.networkError')) : e) : new ApiError(0, t('common.error')));
    } finally {
      setBusy(false);
    }
  };

  const finish = async (r: TokenResponse) => {
    if (r.trust_token) await saveTrust(email || phone, r.trust_token);
    if (r.device_check_required && r.challenge_token) {
      setChallenge(r.challenge_token);
      setHasBirth(r.has_birth_date === true);
      setByCode(r.has_birth_date !== true);
      setCode('');
      setStep('new-phone');
      return;
    }
    if (r.two_factor_required && r.challenge_token) {
      setChallenge(r.challenge_token);
      setCode('');
      setStep('two-factor');
      return;
    }
    if (!r.token) throw new ApiError(500, t('common.error'));
    haptics.success();
    await signedIn(r.token);
    router.replace('/home');
  };

  const submit = () => {
    if (step === 'phone')
      return run(async () => {
        const r = await api<{ sent_to: string }>('/auth/otp/request', { method: 'POST', body: { phone } });
        setSentTo(r.sent_to);
        setCode('');
        setStep('code');
        // Test servers only (OTP_TEST_CODE): codes are fixed and not sent, so show it here.
        void api<{ data: { otp_test_code?: string | null } }>('/tenant').then((x) => setTestCode(x.data.otp_test_code ?? null), () => setTestCode(null));
      });
    if (step === 'code') return run(async () => finish(await api('/auth/otp/verify', { method: 'POST', body: { phone, code, ...mobileClient(phone) } })));
    if (step === 'email') return run(async () => finish(await api('/auth/login', { method: 'POST', body: { email, password, ...mobileClient(email) } })));
    if (step === 'new-phone') {
      const d = birth.replace(/\D/g, ''); // DDMMYYYY
      const body = byCode ? { class_code: code } : { date_of_birth: `${d.slice(4, 8)}-${d.slice(2, 4)}-${d.slice(0, 2)}` };
      return run(async () => finish(await api('/auth/device-check', { method: 'POST', body: { challenge_token: challenge, ...body } })));
    }
    return run(async () => finish(await api('/auth/two-factor/challenge', { method: 'POST', body: { challenge_token: challenge, code, remember: true } })));
  };

  const general = error && !Object.keys(error.errors).length ? error.message : error?.field('account') ?? error?.field('challenge_token') ?? error?.field('check');
  const codeStep = step === 'code' || step === 'two-factor';
  const disabled = step === 'new-phone' ? (byCode ? code.length < 6 : birth.replace(/\D/g, '').length !== 8) : codeStep ? code.length < 6 : step === 'phone' ? phone.trim().length < 9 : !email || !password;

  return (
    <Screen
      header={
        <View style={styles.academy}>
          <AcademyMark name={academy?.branding.display_name ?? ''} logo={academy?.branding.logo_url} />
          <View style={{ flex: 1 }}>
            <T variant="headline" numberOfLines={1}>{academy?.branding.display_name}</T>
            <Pressable accessibilityRole="button" onPress={() => { void forget(); router.replace('/academy'); }} hitSlop={8}>
              <T variant="caption" tone="brand" style={{ fontWeight: '700' }}>{t('m.academy.change')}</T>
            </Pressable>
          </View>
        </View>
      }
      title={step === 'new-phone' ? t('nph.title') : step === 'two-factor' ? t('auth.twoFactorTitle') : t('auth.welcome')}
      subtitle={step === 'new-phone' ? t('nph.body') : step === 'two-factor' ? t('auth.twoFactorBody') : step === 'code' ? t('auth.codeSent', { to: sentTo }) : t('auth.subtitle', { name: academy?.branding.display_name ?? '' })}
      bottom={
        <View style={{ gap: space.sm }}>
          <Button title={step === 'phone' ? t('auth.sendCode') : t('auth.signIn')} onPress={() => void submit()} loading={busy} disabled={disabled} />
          {(step === 'phone' || step === 'email') && (
            <Button
              variant="ghost"
              title={step === 'phone' ? t('m.signin.useEmail') : t('m.signin.usePhone')}
              icon={step === 'phone' ? <Mail size={18} color={c.brand} /> : <Smartphone size={18} color={c.brand} />}
              onPress={() => { setError(null); setStep(step === 'phone' ? 'email' : 'phone'); }}
            />
          )}
          {step === 'code' && <Button variant="ghost" title={t('auth.changeNumber')} onPress={() => setStep('phone')} />}
        </View>
      }
    >
      {step === 'phone' && (
        <Field
          label={t('auth.phone')}
          placeholder="082 123 4567"
          keyboardType="phone-pad"
          textContentType="telephoneNumber"
          autoComplete="tel"
          value={phone}
          onChangeText={setPhone}
          hint={t('auth.phoneHint')}
          error={error?.field('phone')}
          autoFocus
        />
      )}
      {codeStep && (
        <Field
          key={step}
          label={t('auth.code')}
          keyboardType="number-pad"
          textContentType="oneTimeCode"
          autoComplete="sms-otp"
          maxLength={6}
          value={code}
          onChangeText={(v) => setCode(v.replace(/\D/g, ''))}
          error={error?.field('code')}
          big
          autoFocus
          onSubmitEditing={() => void submit()}
        />
      )}
      {step === 'code' && testCode && (
        <Pressable accessibilityRole="button" onPress={() => setCode(testCode)} style={{ backgroundColor: '#FFF4DC', borderRadius: radius.md, padding: space.sm }}>
          <T variant="caption" style={{ color: '#6B4A00' }}>{t('auth.testCode', { code: testCode })} · {t('auth.testCodeUse')}</T>
        </Pressable>
      )}
      {step === 'new-phone' && (
        <>
          {byCode ? (
            <Field label={t('nph.code')} hint={t('nph.codehint')} keyboardType="number-pad" maxLength={6} value={code} onChangeText={(v) => setCode(v.replace(/\D/g, ''))} />
          ) : (
            <Field label={t('nph.birthdmy')} keyboardType="numbers-and-punctuation" placeholder="17/05/2004" maxLength={10} value={birth} onChangeText={setBirth} />
          )}
          {hasBirth && <Button variant="ghost" title={byCode ? t('nph.usebirth') : t('nph.usecode')} onPress={() => { setByCode(!byCode); setError(null); }} />}
        </>
      )}
      {step === 'email' && (
        <>
          <Field label={t('auth.email')} keyboardType="email-address" autoCapitalize="none" autoComplete="email" textContentType="username" value={email} onChangeText={setEmail} error={error?.field('email')} returnKeyType="next" onSubmitEditing={() => passwordRef.current?.focus()} autoFocus />
          <Field ref={passwordRef} label={t('auth.password')} secureTextEntry autoComplete="current-password" textContentType="password" value={password} onChangeText={setPassword} error={error?.field('password')} returnKeyType="go" onSubmitEditing={() => void submit()} />
        </>
      )}
      {general ? (
        <View style={[styles.alert, { backgroundColor: dark ? '#3a1416' : '#FDECEC' }]} accessibilityLiveRegion="assertive">
          <T variant="label" tone="danger">{general}</T>
        </View>
      ) : null}
      <T variant="caption" tone="muted" style={{ textAlign: 'center', marginTop: space.xl }}>{t('auth.secure')}</T>
    </Screen>
  );
}

const styles = StyleSheet.create({
  academy: { flexDirection: 'row', alignItems: 'center', gap: space.md, paddingHorizontal: space.xl, paddingTop: space.lg, maxWidth: 640, width: '100%', alignSelf: 'center' },
  alert: { borderRadius: radius.md, padding: space.md },
});

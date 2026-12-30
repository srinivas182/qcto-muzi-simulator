import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import { CircleCheck, Hand, Loader2, LogOut, MapPinOff, Smartphone, TriangleAlert } from 'lucide-react';
import type { AttendChallenge } from '@simuwork/core';
import { Button, Card } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { attendMessage, browserId, savedPhone, signWith, type PhoneRecord } from '../../lib/phoneKey';
import { signingLocation } from '../../lib/signingLocation';
import { NotifyCard } from '../../components/learn/NotifyCard';
import { HelpButton } from '../../components/learn/HelpButton';

type Action = 'in' | 'here' | 'out';
type Problem = { key: string; vars?: Record<string, string | number>; retry?: boolean };
type State =
  | { kind: 'loading' }
  | { kind: 'unregistered' }
  | { kind: 'problem'; problem: Problem }
  | { kind: 'working'; step: 'where' | 'sending' }
  | { kind: 'in'; name: string; late: boolean; out: boolean; ping: AttendChallenge['ping']; answered: boolean; help?: AttendChallenge['help']; left?: string[] };

/** What a refusal from the door means, in plain words. */
function explain(e: unknown): Problem {
  if (!(e instanceof ApiError)) return { key: 'ph.err.network', retry: true };
  const [field, msgs] = Object.entries(e.errors)[0] ?? [];
  const m = msgs?.[0] ?? '';
  if (field === 'device') return { key: m === 'pending' ? 'ph.err.pending' : m === 'not_in_class' ? 'ph.err.notInClass' : 'ph.err.removed' };
  if (field === 'location') return m.startsWith('too_far:') ? { key: 'ph.err.far', vars: { m: Number(m.split(':')[1]) }, retry: true } : { key: 'ph.err.location', retry: true };
  if (field === 'code') return { key: 'ph.err.code' };
  if (field === 'session') return { key: 'ph.err.closed' };
  if (field === 'nonce') return { key: 'ph.err.network', retry: true };
  if (field === 'signature') return { key: 'ph.err.removed' };
  return { key: 'ph.err.other', vars: { msg: m || e.message }, retry: true };
}

/**
 * 5c-4: the door. Scanning the class screen with the phone's camera opens this page. A registered phone checks in
 * by itself (no sign-in, no photo): it gets a one-time challenge, adds the code on screen, signs it with the key
 * that never leaves the phone, and sends its location (it must be within 100 m of the centre).
 * Kept open, the page answers the facilitator's "I'm still here" checks and offers a check-out.
 */
export default function Attend() {
  const { t } = useI18n();
  const [params] = useSearchParams();
  const session = params.get('s') ?? '';
  const code = params.get('c') ?? '';
  const [phone, setPhone] = useState<PhoneRecord | null | undefined>(undefined);
  const [state, setState] = useState<State>({ kind: 'loading' });
  const started = useRef(false);

  const challenge = useCallback(async (p: PhoneRecord) => (await api<{ data: AttendChallenge }>(`/attend/${session}/challenge`, { method: 'POST', body: { device_id: p.deviceId } })).data, [session]);

  const act = useCallback(async (p: PhoneRecord, action: Action) => {
    setState({ kind: 'working', step: action === 'out' ? 'sending' : 'where' });
    try {
      const where = action === 'out' ? { location: 'unavailable' as const } : await signingLocation();
      setState({ kind: 'working', step: 'sending' });
      const ch = await challenge(p);
      const c = action === 'in' ? code : '';
      const signature = await signWith(p.keys, attendMessage(session, ch.nonce, action, c));
      const r = (await api<{ data: { status: string; first_name: string; checked_out: boolean; late: boolean; left?: string[] } }>(`/attend/${session}`, {
        method: 'POST', body: { device_id: p.deviceId, nonce: ch.nonce, action, code: c, signature, browser_id: browserId(), ...where },
      })).data;
      if (action !== 'out' && 'vibrate' in navigator) navigator.vibrate?.(80);
      setState({ kind: 'in', name: r.first_name, late: r.late, out: r.checked_out, ping: null, answered: action === 'here', left: r.left });
    } catch (e) { setState({ kind: 'problem', problem: explain(e) }); }
  }, [challenge, code, session]);

  // Find this phone's key; if it is registered, check in straight away (one scan, nothing to tap).
  useEffect(() => {
    void savedPhone().then(async (p) => {
      setPhone(p);
      if (!p) { setState({ kind: 'unregistered' }); return; }
      if (started.current) return;
      started.current = true;
      try {
        const ch = await challenge(p);
        if (ch.closed) { setState({ kind: 'problem', problem: { key: 'ph.err.closed' } }); return; }
        // Story run (29 Dec 2026): checked out because the learner moved to another class? Scanning this class again
        // brings them back (the server decides; someone who checked out themselves stays out).
        if (ch.checked_in && !ch.checked_out) { setState({ kind: 'in', name: '', late: false, out: ch.checked_out, ping: ch.ping, answered: ch.answered, help: ch.help }); return; }
        await act(p, 'in');
      } catch (e) { setState({ kind: 'problem', problem: explain(e) }); }
    });
  }, [act, challenge]);

  // While checked in, look for the facilitator's "I'm still here" check every 20 seconds.
  const inNow = state.kind === 'in' && !state.out;
  useEffect(() => {
    if (!inNow || !phone) return;
    const look = async () => {
      try {
        const ch = await challenge(phone);
        setState((s) => (s.kind === 'in' ? { ...s, ping: ch.ping, answered: ch.answered, out: ch.checked_out, help: ch.help } : s));
        if (ch.ping && !ch.answered && 'vibrate' in navigator) navigator.vibrate?.([120, 80, 120]);
      } catch { /* try again next time */ }
    };
    const timer = window.setInterval(() => { if (document.visibilityState === 'visible') void look(); }, 20_000);
    document.addEventListener('visibilitychange', look);
    return () => { window.clearInterval(timer); document.removeEventListener('visibilitychange', look); };
  }, [inNow, phone, challenge]);

  const back = `/learn/check-in?s=${encodeURIComponent(session)}&c=${encodeURIComponent(code)}`;
  return (
    <main className="mx-auto w-full max-w-md flex-1 px-4 py-10">
      <h1 className="text-[24px] font-bold tracking-tight text-ink">{t('ph.doorTitle')}</h1>
      <Card className="mt-5 p-6 text-center" role="region" aria-live="polite" aria-label={t('ph.doorTitle')}>
        {(state.kind === 'loading' || state.kind === 'working') && (
          <div className="py-6"><Loader2 className="mx-auto size-10 animate-spin text-brand" aria-hidden /><p className="mt-3 text-[15px] font-semibold text-ink">{t(state.kind === 'working' && state.step === 'where' ? 'ph.finding' : 'ph.checking')}</p></div>
        )}
        {state.kind === 'unregistered' && (
          <div className="space-y-4 text-left">
            <Smartphone className="mx-auto size-12 text-brand" aria-hidden />
            <p className="text-center text-[17px] font-bold text-ink">{t('ph.notYet')}</p>
            <p className="text-[14px] text-muted">{t('ph.notYetHint')}</p>
            <Link to={`${back}&register=1`} className="block"><Button className="w-full" size="lg">{t('ph.signInRegister')}</Button></Link>
            <Link to={back} className="block text-center text-[14px] font-semibold text-brand hover:underline">{t('ph.signInOnce')}</Link>
          </div>
        )}
        {state.kind === 'problem' && (
          <div className="space-y-4">
            {state.problem.key === 'ph.err.location' || state.problem.key === 'ph.err.far' ? <MapPinOff className="mx-auto size-12 text-[#B42318]" aria-hidden /> : <TriangleAlert className="mx-auto size-12 text-[#B54708]" aria-hidden />}
            <p className="text-[16px] font-semibold text-ink">{t(state.problem.key as never, state.problem.vars as never)}</p>
            {state.problem.retry && phone && <Button className="w-full" size="lg" onClick={() => void act(phone, 'in')}>{t('ph.tryAgain')}</Button>}
            {(state.problem.key === 'ph.err.removed' || state.problem.key === 'ph.err.notInClass') && <Link to={`${back}&register=1`} className="block"><Button variant="secondary" className="w-full">{t('ph.signInRegister')}</Button></Link>}
          </div>
        )}
        {state.kind === 'in' && (
          <div className="space-y-4">
            {state.ping && !state.answered && !state.out ? (
              <>
                <Hand className="mx-auto size-14 animate-pulse text-brand" aria-hidden />
                <p className="text-[18px] font-bold text-ink">{t('ph.stillAsk')}</p>
                <Button className="w-full" size="lg" onClick={() => phone && void act(phone, 'here')}>{t('ph.stillHere')}</Button>
              </>
            ) : (
              <>
                <CircleCheck className="sw-pop mx-auto size-16 text-[#16A34A]" aria-hidden />
                <p className="text-[20px] font-bold text-ink">{state.out ? t('ph.outDone') : state.name ? t(state.late ? 'ph.inLate' : 'ph.inNamed', { name: state.name }) : t('ph.already')}</p>
                {!state.out && (state.left?.length ?? 0) > 0 && <p className="text-[14px] font-semibold text-ink">{t('ph.moved', { c: state.left!.join(', ') })}</p>}
                {!state.out && <p className="text-[14px] text-muted">{t(state.answered ? 'ph.stillThanks' : 'pn.keepOpen')}</p>}
              </>
            )}
            {!state.out && <Button variant="ghost" icon={<LogOut className="size-4" />} onClick={() => phone && window.confirm(t('ph.outConfirm')) && void act(phone, 'out')}>{t('ph.out')}</Button>}
          </div>
        )}
      </Card>
      {/* PUSH-1: notifications with this page closed, turned on by the registered phone itself (signed). */}
      {state.kind === 'in' && !state.out && phone && (
        <div className="mt-4 space-y-4">
          <HelpButton open={state.help} send={async (on, note) => {
            const ch = await challenge(phone);
            const signature = await signWith(phone.keys, attendMessage(session, ch.nonce, on ? 'help' : 'help-off'));
            const r = (await api<{ data: { help: AttendChallenge['help'] } }>(`/attend/${session}/help`, { method: 'POST', body: { device_id: phone.deviceId, nonce: ch.nonce, signature, on, note } })).data;
            setState((s) => (s.kind === 'in' ? { ...s, help: r.help } : s));
          }} />
          <NotifyCard save={async (on, sub, endpoint) => {
            const ch = await challenge(phone);
            const signature = await signWith(phone.keys, attendMessage(session, ch.nonce, on ? 'push' : 'push-off'));
            await api(`/attend/${session}/push`, { method: 'POST', body: { device_id: phone.deviceId, nonce: ch.nonce, signature, on, endpoint, ...(sub ? { keys: sub.keys } : {}) } });
          }} />
        </div>
      )}
      <p className="mt-4 text-center text-[12px] text-muted">{t('ph.privacy')}</p>
    </main>
  );
}

import { useState } from 'react';
import { signingLocation } from '../../lib/signingLocation';
import { useParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ShieldCheck } from 'lucide-react';
import { MentorDayList, type MentorDay } from '../../components/MentorDayList';
import { StatementSign, type StatementToSign } from '../../components/StatementSign';
import { Button, Card, cx, inputClass, Skeleton } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { TestCodeHint } from '../../components/auth/TestCodeHint';


/**
 * A workplace mentor's page (Sprint 5.3b), opened from the WhatsApp/SMS link. A one-time code to the mentor's
 * phone opens it, so a forwarded link is no use to anyone else. No account, no password.
 */
export default function MentorDays() {
  const { token = '' } = useParams();
  const { t } = useI18n();
  const key = `sw.mentor.${token.slice(0, 8)}`;
  const [session, setSession] = useState<string | null>(() => { try { return sessionStorage.getItem(key); } catch { return null; } });
  const info = useQuery({ queryKey: ['mentor', token], retry: false, queryFn: () => api<{ data: { learner: string; employer: string; mentor_name: string; phone_hint: string } }>(`/mentor/${token}`) });

  if (info.isError) return <Shell><Card className="p-6 text-center text-[15px] text-ink">{t('as.mt.expired')}</Card></Shell>;
  if (!info.data) return <Shell><Skeleton className="h-48" /></Shell>;
  const i = info.data.data;
  return (
    <Shell>
      <div><h1 className="text-[22px] font-bold text-ink">{t('as.mt.title', { name: i.learner })}</h1><p className="mt-1 text-[14px] text-muted">{t('as.mt.lead', { mentor: i.mentor_name, employer: i.employer })}</p></div>
      {session ? <LinkDays token={token} session={session} onExpired={() => { setSession(null); try { sessionStorage.removeItem(key); } catch { /* ignore */ } }} />
        : <Code token={token} hint={i.phone_hint} onOpen={(s) => { setSession(s); try { sessionStorage.setItem(key, s); } catch { /* ignore */ } }} />}
    </Shell>
  );
}

function Shell({ children }: { children: React.ReactNode }) {
  return <main className="sw-in mx-auto max-w-xl space-y-4 px-4 py-8">{children}</main>;
}

function Code({ token, hint, onOpen }: { token: string; hint: string; onOpen: (session: string) => void }) {
  const { t } = useI18n();
  const [sent, setSent] = useState(false);
  const [code, setCode] = useState('');
  const send = useMutation({ mutationFn: () => api(`/mentor/${token}/code`, { method: 'POST' }), onSuccess: () => setSent(true) });
  const verify = useMutation({ mutationFn: () => api<{ data: { session: string } }>(`/mentor/${token}/verify`, { method: 'POST', body: { code } }), onSuccess: (r) => onOpen(r.data.session) });
  return (
    <Card className="space-y-4 p-5">
      <p className="flex items-start gap-2 text-[14px] text-ink"><ShieldCheck className="mt-0.5 size-5 shrink-0 text-brand" />{t('as.mt.why', { hint })}</p>
      {send.isError && <p role="alert" className="text-[13px] text-[#C92A2F]">{send.error instanceof ApiError ? Object.values(send.error.errors)[0]?.[0] ?? send.error.message : t('common.error')}</p>}
      {!sent ? <Button className="w-full" size="lg" loading={send.isPending} onClick={() => send.mutate()}>{t('as.mt.sendCode')}</Button> : (
        <>
          <label className="block text-[13px] font-semibold text-ink">{t('as.mt.code')}
            <input inputMode="numeric" autoComplete="one-time-code" className={cx(inputClass, 'mt-1 text-center text-[20px] tracking-[0.3em]')} value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, '').slice(0, 6))} />
          </label>
          <TestCodeHint onUse={setCode} />
          {verify.isError && <p role="alert" className="text-[13px] text-[#C92A2F]">{verify.error instanceof ApiError ? Object.values(verify.error.errors)[0]?.[0] ?? verify.error.message : t('common.error')}</p>}
          <Button className="w-full" size="lg" disabled={code.length < 4} loading={verify.isPending} onClick={() => verify.mutate()}>{t('as.mt.open')}</Button>
          <button type="button" className="w-full text-[13px] font-semibold text-brand" onClick={() => send.mutate()}>{t('as.mt.resend')}</button>
        </>
      )}
    </Card>
  );
}

function LinkDays({ token, session, onExpired }: { token: string; session: string; onExpired: () => void }) {
  const headers = { 'X-Mentor-Session': session };
  const qc = useQueryClient();
  return (
    <>
    <MentorDayList queryKey={['mentor-days', token]}
      load={async () => {
        try { return (await api<{ data: { days: MentorDay[] } }>(`/mentor/${token}/days`, { headers })).data.days; }
        catch (e) { if (e instanceof ApiError && e.status === 401) onExpired(); throw e; }
      }}
      send={async (decisions) => {
        const r = (await api<{ data: { confirmed: number; queried: number } }>(`/mentor/${token}/days`, { method: 'POST', headers, body: { decisions } })).data;
        void qc.invalidateQueries({ queryKey: ['mentor-statements', token] }); // newly confirmed days make the statement ready to sign
        return r;
      }} />
    {/* SF-4b: sign the learner's Statement of Work Experience */}
    <StatementSign queryKey={['mentor-statements', token]}
      load={async () => (await api<{ data: { statements: StatementToSign[] } }>(`/mentor/${token}/days`, { headers })).data.statements}
      sign={async (_id, name) => (await api<{ data: { statements: StatementToSign[] } }>(`/mentor/${token}/statement`, { method: 'POST', headers, body: { name, ...(await signingLocation()) } })).data.statements} />
    </>
  );
}

import { useEffect, useState } from 'react';
import { useParams } from 'react-router';
import { useMutation, useQuery } from '@tanstack/react-query';
import { CircleCheck, FileText, MapPin, ShieldCheck } from 'lucide-react';
import { Button, Card, cx, Field, inputClass, Skeleton } from '../../components/ui';
import { api, ApiError, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { TestCodeHint } from '../../components/auth/TestCodeHint';

type Info = { provider: string; name: string; role: 'learner' | 'employer' | 'provider'; status: string; phone_hint: string; learner: string };
type View = { status: string; documents: { id: string; number: string; title: string }[]; bank_needed: boolean };
type Spot = { latitude: number; longitude: number; accuracy: number };

/**
 * U7-3c: signing a learner's documents. A code to the signer's own phone opens the page; they read the documents,
 * type their full name and share their location (required: no location, no signature).
 */
export default function Sign() {
  const { token = '' } = useParams();
  const { t, needStaff, staffReady } = useI18n();
  useEffect(() => needStaff(), [needStaff]); // this page's text loads with the site part (PE-1a: kept out of the first load)
  const [session, setSession] = useState<string | null>(null);
  const info = useQuery({ queryKey: ['sign', token], retry: false, queryFn: async () => (await api<{ data: Info }>(`/sign/${token}`)).data });
  if (info.isError && staffReady) return <Shell><Card className="p-6 text-center text-[15px] text-ink">{t('sg.expired')}</Card></Shell>;
  const i = info.data;
  if (!staffReady || !i) return <Shell><Skeleton className="h-48 rounded-2xl" /></Shell>;
  return (
    <Shell>
      <div><h1 className="text-[22px] font-bold text-ink">{t('sg.title', { name: i.name })}</h1><p className="mt-1 text-[14px] text-muted">{t(`sg.lead.${i.role}`, { provider: i.provider, learner: i.learner })}</p></div>
      {i.status === 'signed' ? <Card className="p-5 text-[15px]"><CircleCheck className="mb-2 size-6 text-[#0B7A5C]" />{t('sg.already')}</Card>
        : session ? <Signing token={token} session={session} name={i.name} /> : <Code token={token} hint={i.phone_hint} onOpen={setSession} />}
    </Shell>
  );
}

function Shell({ children }: { children: React.ReactNode }) {
  return <main className="sw-in mx-auto max-w-xl space-y-4 px-4 py-8">{children}</main>;
}

function Code({ token, hint, onOpen }: { token: string; hint: string; onOpen: (s: string) => void }) {
  const { t } = useI18n();
  const [sent, setSent] = useState(false);
  const [code, setCode] = useState('');
  const send = useMutation({ mutationFn: () => api(`/sign/${token}/code`, { method: 'POST' }), onSuccess: () => setSent(true) });
  const verify = useMutation({ mutationFn: () => api<{ data: { session: string } }>(`/sign/${token}/verify`, { method: 'POST', body: { code } }), onSuccess: (r) => onOpen(r.data.session) });
  return (
    <Card className="space-y-3 p-5">
      <p className="flex items-start gap-2 text-[14px] text-ink"><ShieldCheck className="mt-0.5 size-5 shrink-0 text-brand" />{t('sg.why', { hint })}</p>
      {send.isError && <p role="alert" className="text-[13px] text-[#C92A2F]">{send.error instanceof ApiError ? Object.values(send.error.errors)[0]?.[0] ?? send.error.message : t('common.error')}</p>}
      {!sent ? <Button className="w-full" size="lg" loading={send.isPending} onClick={() => send.mutate()}>{t('iv.sendCode')}</Button> : (
        <>
          <label className="block text-[13px] font-semibold text-ink">{t('iv.code')}
            <input className={cx(inputClass, 'mt-1 text-center text-[20px] tracking-[0.4em]')} inputMode="numeric" autoComplete="one-time-code" maxLength={8} value={code} onChange={(e) => setCode(e.target.value.trim())} />
          </label>
          <TestCodeHint onUse={setCode} />
          {verify.isError && <p role="alert" className="text-[13px] text-[#C92A2F]">{verify.error instanceof ApiError ? Object.values(verify.error.errors)[0]?.[0] ?? verify.error.message : t('common.error')}</p>}
          <Button className="w-full" size="lg" disabled={code.length < 4} loading={verify.isPending} onClick={() => verify.mutate()}>{t('iv.open')}</Button>
        </>
      )}
    </Card>
  );
}

function Signing({ token, session, name }: { token: string; session: string; name: string }) {
  const { t } = useI18n();
  const headers = { 'X-Sign-Session': session };
  const q = useQuery({ queryKey: ['sign-view', token], queryFn: async () => (await api<{ data: View }>(`/sign/${token}/view`, { headers })).data });
  const [typed, setTyped] = useState('');
  const [consent, setConsent] = useState(false);
  const [spot, setSpot] = useState<Spot | null>(null);
  const [locError, setLocError] = useState<string | null>(null);
  const [bank, setBank] = useState({ holder: '', bank: '', account: '', branch: '', type: 'savings' });
  const locate = () => {
    setLocError(null);
    if (!('geolocation' in navigator)) { setLocError(t('sg.noGps')); return; }
    navigator.geolocation.getCurrentPosition((p) => setSpot({ latitude: p.coords.latitude, longitude: p.coords.longitude, accuracy: Math.round(p.coords.accuracy) }),
      () => setLocError(t('sg.locDenied')), { enableHighAccuracy: true, timeout: 20000 });
  };
  const sign = useMutation({
    mutationFn: () => api<{ data: { status: string } }>(`/sign/${token}/sign`, { method: 'POST', headers, body: { name: typed, consent, ...spot, ...(q.data?.bank_needed ? { bank } : {}) } }),
  });
  const v = q.data;
  if (!v) return <Skeleton className="h-48 rounded-2xl" />;
  if (sign.isSuccess) return <Card className="p-5 text-[15px]" aria-label={t('sg.done')}><CircleCheck className="mb-2 size-6 text-[#0B7A5C]" />{t('sg.done')}</Card>;
  const bankOk = !v.bank_needed || (bank.holder && bank.bank && bank.account && bank.branch);
  return (
    <div className="space-y-4">
      <Card className="space-y-2 p-5" aria-label={t('sg.read')}>
        <p className="font-bold text-ink">{t('sg.read')}</p>
        {v.documents.map((d) => (
          <button key={d.id} type="button" className="flex w-full items-center gap-2 rounded-xl border border-line p-3 text-left text-[14px] hover:bg-surface-2"
            onClick={() => void downloadFile(`/sign/${token}/documents/${d.id}`, `${d.number}.pdf`).catch(() => undefined)}>
            <FileText className="size-4 text-brand" />{d.title}
          </button>
        ))}
      </Card>
      {v.bank_needed && (
        <Card className="space-y-3 p-5" aria-label={t('sg.bank')}>
          <p className="font-bold text-ink">{t('sg.bank')}</p><p className="text-[13px] text-muted">{t('sg.bankWhy')}</p>
          <Field label={t('sg.holder')} value={bank.holder} onChange={(e) => setBank({ ...bank, holder: e.target.value })} />
          <Field label={t('sg.bankName')} value={bank.bank} onChange={(e) => setBank({ ...bank, bank: e.target.value })} />
          <Field label={t('sg.account')} inputMode="numeric" value={bank.account} onChange={(e) => setBank({ ...bank, account: e.target.value })} />
          <Field label={t('sg.branch')} inputMode="numeric" value={bank.branch} onChange={(e) => setBank({ ...bank, branch: e.target.value })} />
          <label className="block text-[13px] font-semibold text-ink">{t('sg.type')}
            <select className={inputClass} value={bank.type} onChange={(e) => setBank({ ...bank, type: e.target.value })}><option value="savings">{t('sg.savings')}</option><option value="cheque">{t('sg.cheque')}</option></select>
          </label>
        </Card>
      )}
      <Card className="space-y-3 p-5" aria-label={t('sg.signTitle')}>
        <p className="font-bold text-ink">{t('sg.signTitle')}</p>
        <label className="flex items-start gap-2 text-[14px]"><input type="checkbox" className="mt-1" checked={consent} onChange={(e) => setConsent(e.target.checked)} /><span>{t('sg.consent')}</span></label>
        {spot ? <p className="flex items-center gap-2 text-[14px] text-[#0B7A5C]"><MapPin className="size-4" />{t('sg.located', { m: spot.accuracy })}</p>
          : <Button variant="secondary" icon={<MapPin className="size-4" />} disabled={!consent} onClick={locate}>{t('sg.share')}</Button>}
        {locError && <p role="alert" className="text-[13px] text-[#C92A2F]">{locError}</p>}
        <Field label={t('sg.typeName', { name })} value={typed} onChange={(e) => setTyped(e.target.value)} autoComplete="name" />
        {sign.isError && <p role="alert" className="text-[13px] text-[#C92A2F]">{sign.error instanceof ApiError ? Object.values(sign.error.errors)[0]?.[0] ?? sign.error.message : t('common.error')}</p>}
        <Button className="w-full" size="lg" disabled={!spot || !consent || typed.trim().length < 3 || !bankOk} loading={sign.isPending} onClick={() => sign.mutate()}>{t('sg.sign')}</Button>
        <p className="text-[12px] text-muted">{t('sg.noLocation')}</p>
      </Card>
    </div>
  );
}

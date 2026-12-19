import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, Copy, MapPin } from 'lucide-react';
import { Badge, Button, Card, Field, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { TestCodeHint } from '../../components/auth/TestCodeHint';

type Signer = { id: string; role: 'learner' | 'employer' | 'provider'; name: string; status: 'pending' | 'signed'; signed_at: string | null; flag: 'far' | 'abroad' | 'in_person' | null; distance_km: number | null; location: string | null; link: string | null };
type Row = { enrolment_id: string; name: string; class: string; contract_status: 'pending' | 'signed' | null; contract: { id: string; status: string; signers: Signer[] } | null };

/**
 * U7-3c: each learner's contract on the project: who has signed (with location flags), resend a link, start again,
 * or sign in person with a centre manager (the signer's code, the manager's own location).
 */
export default function ProjectContracts({ projectId }: { projectId: string }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const key = ['contracts', projectId];
  const q = useQuery({ queryKey: key, queryFn: async () => (await api<{ data: { learners: Row[]; replacement_until: string | null } }>(`/projects/${projectId}/contracts`)).data });
  const fail = (e: unknown) => {
    const missing = e instanceof ApiError ? (e.errors.missing as string[] | undefined) : undefined;
    toast(missing ? t('ctr.missing', { list: missing.join(', ') }) : e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error');
  };
  const call = useMutation({ mutationFn: (path: string) => api(path, { method: 'POST' }), onSuccess: () => { toast(t('ctr.sent')); void qc.invalidateQueries({ queryKey: key }); }, onError: fail });
  const [inPerson, setInPerson] = useState<Signer | null>(null);
  const d = q.data;
  return (
    <Card className="p-4" aria-label={t('ctr.title')}>
      <h2 className="text-[15px] font-bold text-ink">{t('ctr.title')}</h2>
      <p className="text-[13px] text-muted">{t('ctr.hint')}{d?.replacement_until ? ` ${t('ctr.replaceUntil', { date: d.replacement_until })}` : ''}</p>
      <ul className="mt-3 space-y-2">
        {(d?.learners ?? []).map((l) => (
          <li key={l.enrolment_id} className="rounded-xl border border-line p-3 text-[13px]" aria-label={l.name}>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span><span className="font-semibold text-ink">{l.name}</span> · {l.class}</span>
              {l.contract_status === 'signed' ? <Badge tone="success">{t('ctr.signed')}</Badge> : l.contract ? <Badge tone="warning">{t('ctr.signing')}</Badge> : <Button size="sm" onClick={() => call.mutate(`/enrolments/${l.enrolment_id}/contract`)}>{t('ctr.start')}</Button>}
            </div>
            {l.contract && (
              <ul className="mt-2 space-y-1">
                {l.contract.signers.map((s) => (
                  <li key={s.id} className="flex flex-wrap items-center gap-2">
                    <span className="w-20 text-muted">{t(`ctr.role.${s.role}`)}</span><span>{s.name}</span>
                    {s.status === 'signed' ? <Badge tone="success">{t('ctr.signedOn', { date: (s.signed_at ?? '').slice(0, 10) })}</Badge> : <Badge>{t('ctr.waiting')}</Badge>}
                    {s.flag && <Badge tone={s.flag === 'in_person' ? 'neutral' : 'warning'}>{s.flag !== 'in_person' && <AlertTriangle className="size-3" />}{t(`ctr.flag.${s.flag}`, { km: s.distance_km ?? 0 })}</Badge>}
                    {s.location && <span className="text-muted"><MapPin className="inline size-3" /> {s.location}</span>}
                    {s.status === 'pending' && l.contract?.status === 'signing' && <>
                      <Button size="sm" variant="ghost" onClick={() => call.mutate(`/signature-requests/${s.id}/resend`)}>{t('ctr.resend')}</Button>
                      {s.link && <Button size="sm" variant="ghost" icon={<Copy className="size-3.5" />} onClick={() => void navigator.clipboard?.writeText(s.link ?? '').then(() => toast(t('ctr.copied')))}>{t('ctr.copy')}</Button>}
                      <Button size="sm" variant="ghost" onClick={() => setInPerson(s)}>{t('ctr.inPerson')}</Button>
                    </>}
                  </li>
                ))}
              </ul>
            )}
          </li>
        ))}
        {d && d.learners.length === 0 && <li className="text-[13px] text-muted">{t('ctr.none')}</li>}
      </ul>
      {inPerson && <InPerson signer={inPerson} onDone={() => { setInPerson(null); void qc.invalidateQueries({ queryKey: key }); }} onError={fail} />}
    </Card>
  );
}

function InPerson({ signer, onDone, onError }: { signer: Signer; onDone: () => void; onError: (e: unknown) => void }) {
  const { t } = useI18n();
  const [code, setCode] = useState('');
  const [name, setName] = useState('');
  const [spot, setSpot] = useState<{ latitude: number; longitude: number; accuracy: number } | null>(null);
  const send = useMutation({ mutationFn: () => api(`/signature-requests/${signer.id}/in-person/code`, { method: 'POST' }), onError });
  const sign = useMutation({ mutationFn: () => api(`/signature-requests/${signer.id}/in-person`, { method: 'POST', body: { code, name, ...spot } }), onSuccess: onDone, onError });
  return (
    <div className="mt-3 space-y-2 rounded-xl bg-surface-2 p-3 text-[13px]" aria-label={t('ctr.inPersonTitle', { name: signer.name })}>
      <p className="font-semibold text-ink">{t('ctr.inPersonTitle', { name: signer.name })}</p>
      <p className="text-muted">{t('ctr.inPersonHint')}</p>
      <Button size="sm" variant="secondary" onClick={() => send.mutate()}>{t('ctr.sendTheirCode')}</Button>
      <Field label={t('ctr.theirCode')} inputMode="numeric" value={code} onChange={(e) => setCode(e.target.value.trim())} />
      <TestCodeHint onUse={setCode} />
      <Field label={t('ctr.theirName')} value={name} onChange={(e) => setName(e.target.value)} />
      {spot ? <p className="text-[#0B7A5C]"><MapPin className="inline size-3.5" /> {t('sg.located', { m: spot.accuracy })}</p>
        : <Button size="sm" variant="secondary" onClick={() => navigator.geolocation?.getCurrentPosition((p) => setSpot({ latitude: p.coords.latitude, longitude: p.coords.longitude, accuracy: Math.round(p.coords.accuracy) }))}>{t('ctr.yourLocation')}</Button>}
      <Button size="sm" disabled={!spot || code.length < 4 || name.trim().length < 3} loading={sign.isPending} onClick={() => sign.mutate()}>{t('ctr.confirm')}</Button>
    </div>
  );
}

import { useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Eye, FileSignature, ImageUp, PenLine, Trash2, Type } from 'lucide-react';
import { SignaturePad } from './SignaturePad';
import { Badge, Button, Card, Drawer, Field, Skeleton, Switch, useToast } from '../ui';
import { api, apiBlobGet, ApiError } from '../../lib/api';
import { PdfPreview } from './PdfPreview';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';

type Settings = { signatory_name: string | null; signatory_title: string | null; seta: string | null; footer_note: string | null; logo: boolean; signature: boolean; acceptance_auto: boolean };
type CentreRow = { id: string; name: string; address: string | null; phone: string | null; email: string | null };
type Issued = { id: string; number: string; title: string; issued_at: string; withdrawn_at: string | null; withdrawn_reason: string | null; check_url: string };
export type LetterheadData = {
  settings: Settings;
  academy: { name: string; registration: string | null; accreditation: string | null; sdp: string | null; has_address: boolean; phone: string | null; email: string | null };
  centres: CentreRow[];
  issued: Issued[];
  induction_items: string[];
  induction_default: boolean;
};

const KEY = ['letterhead'] as const;

/**
 * SF-3a: the academy letterhead, set once for every letter, statement, report and spreadsheet: the signatory and
 * signature, an optional logo (else the branding logo), a SETA line, a footer note, each centre's contacts, and the
 * register of issued documents (each with a QR check; withdraw one if it was issued in error).
 */
export default function LetterheadCard() {
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: KEY, queryFn: async () => (await api<{ data: LetterheadData }>('/letterhead')).data });
  const [withdraw, setWithdraw] = useState<Issued | null>(null);
  const fail = (e: unknown) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error');
  const done = (d: LetterheadData) => { qc.setQueryData(KEY, d); toast(t('acad.saved')); }; // 20 Dec 2026: every save says so

  const [previewing, setPreviewing] = useState(false);

  const d = q.data;
  const missing = d ? [!d.academy.registration && t('lhd.miss.registration'), !d.academy.accreditation && t('lhd.miss.accreditation'), !d.academy.has_address && t('lhd.miss.address')].filter(Boolean) as string[] : [];
  return (
    <Card className="mt-6 p-6" role="region" aria-label={t('lhd.title')}>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="flex items-center gap-2 text-[17px] font-bold text-ink"><FileSignature className="size-5 text-brand" aria-hidden />{t('lhd.title')}</h2>
          <p className="mt-1 max-w-prose text-[14px] text-muted">{t('lhd.lead')}</p>
        </div>
        <Button variant="secondary" icon={<Eye className="size-4" />} onClick={() => setPreviewing(true)} disabled={!d}>{t('lhd.preview')}</Button>
        {previewing && <PdfPreview path="/letterhead/preview" title={t('lhd.title')} filename="letterhead-sample.pdf" onClose={() => setPreviewing(false)} />}
      </div>
      {!d ? <Skeleton className="mt-4 h-64" /> : (
        <div className="mt-5 space-y-6">
          {missing.length > 0 && <p role="status" className="rounded-xl bg-[#FDF4E1] px-4 py-3 text-[14px] text-[#8A5A00] dark:bg-[#8A5A00]/25 dark:text-[#F5C46B]">{t('lhd.missing', { list: missing.join(', ') })}</p>}
          <SignatoryForm key={JSON.stringify(d.settings)} settings={d.settings} onSaved={done} onError={fail} />
          <AutoLetters on={d.settings.acceptance_auto} onSaved={done} onError={fail} />
          <div className="grid gap-4 sm:grid-cols-2">
            <ImageSlot which="logo" on={d.settings.logo} onDone={done} onError={fail} />
            <ImageSlot which="signature" on={d.settings.signature} onDone={done} onError={fail} signatory={d.settings.signatory_name ?? ''} />
          </div>
          <InductionItems key={d.induction_items.join('|')} items={d.induction_items} standard={d.induction_default} onSaved={done} onError={fail} />
          {d.centres.length > 0 && (
            <section aria-label={t('lhd.centres')}>
              <h3 className="text-[15px] font-bold text-ink">{t('lhd.centres')}</h3>
              <p className="text-[13px] text-muted">{t('lhd.centresHint')}</p>
              <div className="mt-3 space-y-3">{d.centres.map((c) => <CentreForm key={c.id + JSON.stringify(c)} centre={c} onSaved={done} onError={fail} />)}</div>
            </section>
          )}
          <section aria-label={t('lhd.issued')}>
            <h3 className="text-[15px] font-bold text-ink">{t('lhd.issued')}</h3>
            {d.issued.length === 0 ? <p className="mt-1 text-[13px] text-muted">{t('lhd.noneIssued')}</p> : (
              <ul className="mt-2 divide-y divide-line">
                {d.issued.map((x) => (
                  <li key={x.id} className="flex flex-wrap items-center justify-between gap-2 py-2 text-[14px]">
                    <span><span className="font-semibold tabular-nums text-ink">{x.number}</span> <span className="text-muted">{x.title} · {new Date(x.issued_at).toLocaleDateString(intlLocale(locale))}</span></span>
                    <span className="flex items-center gap-2">
                      {x.withdrawn_at ? <Badge tone="danger">{t('lhd.withdrawn')}</Badge> : <>
                        <a href={x.check_url} target="_blank" rel="noopener noreferrer" className="text-[13px] font-semibold text-brand hover:underline">{t('lhd.check')}</a>
                        <Button size="sm" variant="ghost" onClick={() => setWithdraw(x)}>{t('lhd.withdraw')}</Button>
                      </>}
                    </span>
                  </li>
                ))}
              </ul>
            )}
          </section>
        </div>
      )}
      {withdraw && <WithdrawDrawer doc={withdraw} onClose={() => setWithdraw(null)} onDone={(x) => { done(x); toast(t('lhd.withdrawnToast', { number: withdraw.number })); setWithdraw(null); }} onError={fail} />}
    </Card>
  );
}

function SignatoryForm({ settings, onSaved, onError }: { settings: Settings; onSaved: (d: LetterheadData) => void; onError: (e: unknown) => void }) {
  const { t } = useI18n();
  const [f, setF] = useState({ signatory_name: settings.signatory_name ?? '', signatory_title: settings.signatory_title ?? '', seta: settings.seta ?? '', footer_note: settings.footer_note ?? '' });
  const save = useMutation({ mutationFn: async () => (await api<{ data: LetterheadData }>('/letterhead', { method: 'PUT', body: f })).data, onSuccess: onSaved, onError });
  const set = (k: keyof typeof f) => (e: React.ChangeEvent<HTMLInputElement>) => setF({ ...f, [k]: e.target.value });
  return (
    <form className="grid gap-3 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); save.mutate(); }}>
      <Field label={t('lhd.signatoryName')} value={f.signatory_name} onChange={set('signatory_name')} />
      <Field label={t('lhd.signatoryTitle')} value={f.signatory_title} onChange={set('signatory_title')} />
      <Field label={t('lhd.seta')} hint={t('lhd.setaHint')} value={f.seta} onChange={set('seta')} />
      <Field label={t('lhd.footer')} hint={t('lhd.footerHint')} value={f.footer_note} onChange={set('footer_note')} />
      <div className="sm:col-span-2"><Button type="submit" loading={save.isPending}>{t('lhd.save')}</Button></div>
    </form>
  );
}

/** SF-3b: send the letter of registration and acceptance when a learner is placed in a class (on by default). */
function AutoLetters({ on, onSaved, onError }: { on: boolean; onSaved: (d: LetterheadData) => void; onError: (e: unknown) => void }) {
  const { t } = useI18n();
  const save = useMutation({ mutationFn: async (next: boolean) => (await api<{ data: LetterheadData }>('/letterhead', { method: 'PUT', body: { acceptance_auto: next } })).data, onSuccess: onSaved, onError });
  return (
    <div className="flex items-start justify-between gap-4 rounded-xl border border-line p-4">
      <div><p className="text-[14px] font-semibold text-ink">{t('lhd.auto')}</p><p className="mt-0.5 text-[13px] text-muted">{t('lhd.autoHint')}</p></div>
      <Switch checked={on} label={t('lhd.auto')} disabled={save.isPending} onChange={(next) => save.mutate(next)} />
    </div>
  );
}

/** SF-3c: the academy's induction checklist items (one per line), or the standard items. */
function InductionItems({ items, standard, onSaved, onError }: { items: string[]; standard: boolean; onSaved: (d: LetterheadData) => void; onError: (e: unknown) => void }) {
  const { t } = useI18n();
  const [text, setText] = useState(items.join('\n'));
  const save = useMutation({ mutationFn: async (next: string[] | null) => (await api<{ data: LetterheadData }>('/letterhead/induction-items', { method: 'PUT', body: { items: next } })).data, onSuccess: onSaved, onError });
  return (
    <section aria-label={t('lhd.indTitle')} className="rounded-xl border border-line p-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h3 className="text-[15px] font-bold text-ink">{t('lhd.indTitle')}</h3>
        {standard && <Badge>{t('lhd.indDefault')}</Badge>}
      </div>
      <p className="text-[13px] text-muted">{t('lhd.indHint')}</p>
      <label className="sr-only" htmlFor="induction-items">{t('lhd.indTitle')}</label>
      <textarea id="induction-items" rows={8} className="mt-2 w-full rounded-xl border border-line bg-surface p-3 text-[14px] text-ink" value={text} onChange={(e) => setText(e.target.value)} />
      <div className="mt-2 flex flex-wrap gap-2">
        <Button size="sm" loading={save.isPending} onClick={() => save.mutate(text.split('\n').map((l) => l.trim()).filter(Boolean))}>{t('lhd.indSave')}</Button>
        {!standard && <Button size="sm" variant="ghost" onClick={() => save.mutate(null)}>{t('lhd.indReset')}</Button>}
      </div>
    </section>
  );
}

function ImageSlot({ which, on, onDone, onError, signatory }: { which: 'logo' | 'signature'; on: boolean; onDone: (d: LetterheadData) => void; onError: (e: unknown) => void; signatory?: string }) {
  const { t } = useI18n();
  const input = useRef<HTMLInputElement>(null);
  const [pad, setPad] = useState<'draw' | 'type' | null>(null);
  const [rev, setRev] = useState(0); // 20 Dec 2026 (Srini): a new image shows at once, without reloading the page
  // 20 Dec 2026: a preview of what is on file, not just a "Replace" button.
  const preview = useQuery({ queryKey: ['letterhead-image', which, on, rev], enabled: on, staleTime: Infinity,
    queryFn: async () => URL.createObjectURL(await apiBlobGet(`/letterhead/images/${which}`)) });
  const up = useMutation({
    mutationFn: async (file: Blob) => {
      const body = new FormData();
      body.append('file', file, which === 'signature' ? 'signature.png' : (file as File).name ?? 'logo.png');
      return (await api<{ data: LetterheadData }>(`/letterhead/images/${which}`, { method: 'POST', body })).data;
    },
    onSuccess: (d) => { setPad(null); setRev((r) => r + 1); onDone(d); }, onError,
  });
  const rm = useMutation({ mutationFn: async () => (await api<{ data: LetterheadData }>(`/letterhead/images/${which}`, { method: 'DELETE' })).data, onSuccess: onDone, onError });
  return (
    <div className="rounded-xl border border-line p-4">
      <p className="text-[14px] font-semibold text-ink">{t(`lhd.${which}`)}</p>
      <p className="mt-0.5 text-[13px] text-muted">{t(on ? `lhd.${which}On` : `lhd.${which}Off`)}</p>
      <p className="mt-1 text-[12px] text-muted">{t(which === 'logo' ? 'lhd.logoSpec' : 'lhd.signatureSpec')}</p>
      {on && (
        <div className={`mt-3 flex h-24 items-center justify-center rounded-lg border border-line ${which === 'logo' ? 'bg-white' : 'bg-white'} p-2`}>
          {preview.data ? <img src={preview.data} alt={t(which === 'logo' ? 'lhd.logoPreview' : 'lhd.signaturePreview')} className="max-h-20 max-w-full object-contain" /> : <span className="text-[12px] text-muted">…</span>}
        </div>
      )}
      <input ref={input} type="file" accept="image/png,image/jpeg" className="sr-only" aria-label={t(`lhd.${which}Upload`)} onChange={(e) => { const f = e.target.files?.[0]; if (f) up.mutate(f); e.target.value = ''; }} />
      {pad ? <SignaturePad mode={pad} name={signatory ?? ''} busy={up.isPending} onDone={(png) => up.mutate(png)} onCancel={() => setPad(null)} /> : (
        <div className="mt-3 flex flex-wrap gap-2">
          <Button size="sm" variant="secondary" icon={<ImageUp className="size-4" />} loading={up.isPending} onClick={() => input.current?.click()}>{t(on ? 'lhd.replace' : 'lhd.upload')}</Button>
          {which === 'signature' && <Button size="sm" variant="secondary" icon={<PenLine className="size-4" />} onClick={() => setPad('draw')}>{t('lhd.draw')}</Button>}
          {which === 'signature' && <Button size="sm" variant="secondary" icon={<Type className="size-4" />} onClick={() => setPad('type')}>{t('lhd.type')}</Button>}
          {on && <Button size="sm" variant="ghost" icon={<Trash2 className="size-4" />} loading={rm.isPending} aria-label={t(`lhd.${which}Remove`)} onClick={() => rm.mutate()} />}
        </div>
      )}
    </div>
  );
}

function CentreForm({ centre, onSaved, onError }: { centre: CentreRow; onSaved: (d: LetterheadData) => void; onError: (e: unknown) => void }) {
  const { t } = useI18n();
  const [f, setF] = useState({ address: centre.address ?? '', phone: centre.phone ?? '', email: centre.email ?? '' });
  const save = useMutation({ mutationFn: async () => (await api<{ data: LetterheadData }>(`/letterhead/centres/${centre.id}`, { method: 'PUT', body: { address: f.address || null, phone: f.phone || null, email: f.email || null } })).data, onSuccess: onSaved, onError });
  return (
    <form className="rounded-xl border border-line p-4" aria-label={centre.name} onSubmit={(e) => { e.preventDefault(); save.mutate(); }}>
      <p className="text-[14px] font-semibold text-ink">{centre.name}</p>
      <div className="mt-2 grid gap-3 sm:grid-cols-[2fr_1fr_1fr]">
        <Field label={t('lhd.address')} value={f.address} onChange={(e) => setF({ ...f, address: e.target.value })} />
        <Field label={t('lhd.phone')} value={f.phone} onChange={(e) => setF({ ...f, phone: e.target.value })} />
        <Field label={t('lhd.email')} type="email" value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} />
      </div>
      <Button className="mt-3" size="sm" type="submit" loading={save.isPending}>{t('lhd.saveCentre', { name: centre.name })}</Button>
    </form>
  );
}

function WithdrawDrawer({ doc, onClose, onDone, onError }: { doc: Issued; onClose: () => void; onDone: (d: LetterheadData) => void; onError: (e: unknown) => void }) {
  const { t } = useI18n();
  const [reason, setReason] = useState('');
  const go = useMutation({ mutationFn: async () => (await api<{ data: LetterheadData }>(`/documents/issued/${doc.id}/withdraw`, { method: 'POST', body: { reason } })).data, onSuccess: onDone, onError });
  return (
    <Drawer open onClose={onClose} title={t('lhd.withdrawTitle', { number: doc.number })} subtitle={t('lhd.withdrawHint')}
      footer={<Button variant="danger" loading={go.isPending} disabled={reason.trim().length < 3} onClick={() => go.mutate()}>{t('lhd.withdraw')}</Button>}>
      <Field label={t('lhd.reason')} value={reason} onChange={(e) => setReason(e.target.value)} />
    </Drawer>
  );
}

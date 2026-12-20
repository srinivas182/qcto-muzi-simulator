import { lazy, Suspense, useMemo, useRef, useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Copy, Download, Eye, FileText, Send, Upload } from 'lucide-react';
import { PdfPreview } from '../../components/documents/PdfPreview';
import { Badge, Button, Card, Drawer, EmptyState, Field, PageHeader, Skeleton, inputClass, useToast } from '../../components/ui';
import { api, ApiError, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

const TemplateFields = lazy(() => import('./TemplateFields'));

type Version = { id: string; number: number; file_name: string; file_type: 'docx' | 'pdf'; note: string | null; starts_on: string | null; required_change: boolean; is_starter: boolean; published_at: string | null; fields_confirmed: boolean };
export type Template = {
  id: string; kind: string; title: string; body: string | null; route: 'qcto' | 'legacy' | null; status: 'draft' | 'published' | 'retired';
  official: boolean; mine: boolean; based_on_id: string | null; starter: boolean; live: Version | null; draft: Version | null; versions: Version[];
  suggestion: { status: 'pending' | 'accepted' | 'declined'; note: string | null; at: string | null; provider: string | null } | null;
};
type Library = { templates: Template[]; suggestions: Template[]; kinds: { official: string[]; provider: string[] } };

const BODIES = ['QCTO', 'MICT SETA', 'Services SETA', 'ETDP SETA', 'INSETA', 'BANKSETA', 'CETA', 'merSETA', 'W&RSETA'];

/**
 * U7-1a (Srini, 18 Dec 2026): the document template library. HQ (`scope="hq"`) uploads the official SETA and QCTO
 * forms as and when they arrive and answers providers' suggestions; a provider (`scope="provider"`) sees the
 * official forms, copies one to adapt, uploads its own documents and suggests a newer SETA form to HQ.
 */
export default function Templates({ scope }: { scope: 'hq' | 'provider' }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const base = scope === 'hq' ? '/platform/templates' : '/templates';
  const key = ['templates', scope];
  const q = useQuery({ queryKey: key, queryFn: async () => (await api<{ data: Library }>(base)).data });
  const [adding, setAdding] = useState(false);
  const fail = (e: unknown) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error');
  const act = useMutation({
    mutationFn: ({ path, body }: { path: string; body?: FormData | Record<string, unknown> }) => api(`${base}${path}`, { method: 'POST', body: body ?? {} }),
    onSuccess: (_r, v) => { toast(t(v.path.endsWith('/copy') ? 'dt.copied' : v.path.endsWith('/suggest') ? 'dt.suggestedOk' : 'dt.saved')); void qc.invalidateQueries({ queryKey: key }); },
    onError: fail,
  });
  const kindName = (k: string) => t(`dt.k.${k}` as 'dt.k.other');

  const lib = q.data;
  const official = useMemo(() => (lib?.templates ?? []).filter((x) => x.official), [lib]);
  const own = useMemo(() => (lib?.templates ?? []).filter((x) => !x.official), [lib]);
  const waiting = official.filter((x) => x.starter);

  return (
    <div className="sw-in space-y-5">
      <PageHeader title={t('dt.title')} lead={t(scope === 'hq' ? 'dt.leadHq' : 'dt.leadTp')}
        actions={<Button icon={<Upload className="size-4" />} onClick={() => setAdding(true)}>{t(scope === 'hq' ? 'dt.uploadOfficial' : 'dt.uploadOwn')}</Button>} />

      {q.isPending || !lib ? <Skeleton className="h-72 rounded-2xl" /> : (
        <>
          {scope === 'hq' && waiting.length > 0 && (
            <Card className="p-4" aria-label={t('dt.waiting', { n: waiting.length })}>
              <p className="text-[14px] font-bold text-ink">{t('dt.waiting', { n: waiting.length })}</p>
              <p className="mt-0.5 text-[13px] text-muted">{t('dt.waitingHint')}</p>
              <ul className="mt-2 flex flex-wrap gap-1.5">{waiting.map((x) => <li key={x.id}><Badge tone="warning">{x.title}</Badge></li>)}</ul>
            </Card>
          )}

          {scope === 'hq' && lib.suggestions.length > 0 && (
            <Card className="p-4" aria-label={t('dt.suggestions')}>
              <p className="text-[14px] font-bold text-ink">{t('dt.suggestions')}</p>
              <ul className="mt-2 divide-y divide-line">
                {lib.suggestions.map((s) => (
                  <li key={s.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                    <div className="text-[13px]">
                      <span className="font-semibold text-ink">{s.title}</span> · {kindName(s.kind)}{s.body ? ` · ${s.body}` : ''}
                      <span className="block text-muted">{t('dt.fromProvider', { provider: s.suggestion?.provider ?? '' })}{s.suggestion?.note ? ` — ${s.suggestion.note}` : ''}</span>
                    </div>
                    <div className="flex gap-2">
                      {s.versions[0] && <Button variant="ghost" size="sm" icon={<Download className="size-4" />} onClick={() => void downloadFile(`${base}/${s.id}/versions/${s.versions[0]!.id}/file`, s.versions[0]!.file_name)}>{t('dt.download')}</Button>}
                      <Button size="sm" onClick={() => act.mutate({ path: `/${s.id}/accept` })}>{t('dt.accept')}</Button>
                      <Button variant="ghost" size="sm" onClick={() => act.mutate({ path: `/${s.id}/decline` })}>{t('dt.decline')}</Button>
                    </div>
                  </li>
                ))}
              </ul>
            </Card>
          )}

          {scope === 'provider' && (
            <Section title={t('dt.ours')} empty={t('dt.oursEmpty')} items={own} base={base} kindName={kindName} act={act.mutate} scope={scope} />
          )}
          <Section title={t('dt.official')} empty={t('dt.officialEmpty')} items={official} base={base} kindName={kindName} act={act.mutate} scope={scope} />
        </>
      )}

      {lib && <AddDrawer open={adding} onClose={() => setAdding(false)} kinds={scope === 'hq' ? lib.kinds.official : [...lib.kinds.provider, ...lib.kinds.official]} kindName={kindName}
        onSave={(form) => act.mutate({ path: '', body: form }, { onSuccess: () => setAdding(false) })} busy={act.isPending} />}
    </div>
  );
}

type Act = (v: { path: string; body?: FormData | Record<string, unknown> }) => void;

function Section({ title, empty, items, base, kindName, act, scope }: { title: string; empty: string; items: Template[]; base: string; kindName: (k: string) => string; act: Act; scope: 'hq' | 'provider' }) {
  return (
    <Card className="p-0">
      <h2 className="border-b border-line px-4 py-3 text-[15px] font-bold text-ink">{title}</h2>
      {items.length === 0 ? <EmptyState icon={<FileText className="size-6" />} title={empty} /> : (
        <ul className="divide-y divide-line">{items.map((x) => <Row key={x.id} x={x} base={base} kindName={kindName} act={act} scope={scope} />)}</ul>
      )}
    </Card>
  );
}

function Row({ x, base, kindName, act, scope }: { x: Template; base: string; kindName: (k: string) => string; act: Act; scope: 'hq' | 'provider' }) {
  const { t } = useI18n();
  const file = useRef<HTMLInputElement>(null);
  const [required, setRequired] = useState(false);
  const [fieldsOf, setFieldsOf] = useState<Version | null>(null);
  const [previewing, setPreviewing] = useState(false);
  const upload = (f: File | undefined) => {
    if (!f) return;
    const form = new FormData();
    form.append('file', f);
    act({ path: `/${x.id}/versions`, body: form });
  };
  const status = x.status === 'retired' ? <Badge>{t('dt.retired')}</Badge>
    : x.starter ? <Badge tone="warning">{t('dt.starter')}</Badge>
      : x.live ? <Badge tone="success">{t('dt.live', { n: x.live.number })}</Badge> : <Badge>{t('dt.draftOnly')}</Badge>;
  return (
    <li className="flex flex-wrap items-start justify-between gap-3 px-4 py-3" aria-label={x.title}>
      <div className="min-w-0 text-[13px]">
        <p className="flex flex-wrap items-center gap-2"><span className="text-[14px] font-semibold text-ink">{x.title}</span>{status}
          {x.suggestion?.status === 'pending' && <Badge tone="brand">{t('dt.suggestedTag')}</Badge>}</p>
        <p className="mt-0.5 text-muted">{kindName(x.kind)}{x.body ? ` · ${x.body}` : ''}{x.route ? ` · ${t(x.route === 'qcto' ? 'dt.routeQcto' : 'dt.routeLegacy')}` : ''}
          {x.live?.starts_on ? ` · ${t('dt.since', { date: x.live.starts_on })}` : ''}</p>
        {x.draft && (
          <div className="mt-2 flex flex-wrap items-center gap-2 rounded-lg bg-surface-2 px-2.5 py-1.5">
            <span className="font-semibold text-ink">{t('dt.draftReady', { n: x.draft.number, file: x.draft.file_name })}</span>
            {x.mine && scope === 'hq' && (
              <label className="inline-flex items-center gap-1.5"><input type="checkbox" checked={required} onChange={(e) => setRequired(e.target.checked)} />{t('dt.required')}</label>
            )}
            {x.mine && <Button size="sm" variant={x.draft.fields_confirmed ? 'secondary' : 'primary'} onClick={() => setFieldsOf(x.draft)}>{t(x.draft.fields_confirmed ? 'dt.fieldsChecked' : 'dt.checkFields')}</Button>}
            {x.mine && <Button size="sm" disabled={!x.draft.fields_confirmed} title={x.draft.fields_confirmed ? undefined : t('dt.checkFirst')} onClick={() => act({ path: `/${x.id}/versions/${x.draft!.id}/publish`, body: { required_change: required } })}>{t('dt.publish')}</Button>}
          </div>
        )}
        {previewing && x.live && <PdfPreview path={`${base}/${x.id}/versions/${x.live.id}/preview`} title={x.title} filename={`sample-${x.kind}-v${x.live.number}.pdf`} onClose={() => setPreviewing(false)} />}
        {fieldsOf && <Suspense fallback={null}><TemplateFields base={base} templateId={x.id} versionId={fieldsOf.id} title={x.title} onClose={() => setFieldsOf(null)} /></Suspense>}
      </div>
      <div className="flex flex-wrap gap-1.5">
        {x.live && <Button variant="secondary" size="sm" icon={<Eye className="size-4" />} onClick={() => setPreviewing(true)}>{t('lhd.preview')}</Button>}
        {x.live && <Button variant="ghost" size="sm" onClick={() => setFieldsOf(x.live)}>{t('dt.fields')}</Button>}
        {x.live && <Button variant="ghost" size="sm" icon={<Download className="size-4" />} onClick={() => void downloadFile(`${base}/${x.id}/versions/${x.live!.id}/file`, x.live!.file_name)}>{t('dt.download')}</Button>}
        {x.mine && x.status !== 'retired' && <>
          <input ref={file} type="file" accept=".docx,.pdf" className="sr-only" aria-label={t('dt.newVersionOf', { title: x.title })} onChange={(e) => upload(e.target.files?.[0])} />
          <Button variant="ghost" size="sm" icon={<Upload className="size-4" />} onClick={() => file.current?.click()}>{t(x.starter ? 'dt.replaceStarter' : 'dt.newVersion')}</Button>
        </>}
        {scope === 'provider' && x.official && <Button variant="ghost" size="sm" icon={<Copy className="size-4" />} onClick={() => act({ path: `/${x.id}/copy` })}>{t('dt.copy')}</Button>}
        {scope === 'provider' && x.mine && x.live && x.suggestion?.status !== 'pending' && !['policy', 'poe_index', 'induction_pack', 'letter', 'other'].includes(x.kind) && (
          <Button variant="ghost" size="sm" icon={<Send className="size-4" />} onClick={() => act({ path: `/${x.id}/suggest` })}>{t('dt.suggest')}</Button>
        )}
        {x.mine && x.status !== 'retired' && !x.starter && <Button variant="ghost" size="sm" onClick={() => act({ path: `/${x.id}/retire` })}>{t('dt.retire')}</Button>}
      </div>
    </li>
  );
}

function AddDrawer({ open, onClose, kinds, kindName, onSave, busy }: { open: boolean; onClose: () => void; kinds: string[]; kindName: (k: string) => string; onSave: (f: FormData) => void; busy: boolean }) {
  const { t } = useI18n();
  const [kind, setKind] = useState(kinds[0] ?? '');
  const [title, setTitle] = useState('');
  const [body, setBody] = useState('');
  const [route, setRoute] = useState('');
  const [startsOn, setStartsOn] = useState('');
  const [note, setNote] = useState('');
  const [file, setFile] = useState<File | null>(null);
  const submit = (e: FormEvent) => {
    e.preventDefault();
    if (!file) return;
    const form = new FormData();
    for (const [k, v] of Object.entries({ kind, title: title.trim() || kindName(kind), body, route, starts_on: startsOn, note })) if (v) form.append(k, v);
    form.append('file', file);
    onSave(form);
  };
  return (
    <Drawer open={open} onClose={onClose} title={t('dt.addTitle')} subtitle={t('dt.addHint')}>
      <form className="space-y-4" onSubmit={submit}>
        <label className="block text-[13px] font-semibold text-ink">{t('dt.kind')}
          <select className={inputClass} value={kind} onChange={(e) => setKind(e.target.value)}>{kinds.map((k) => <option key={k} value={k}>{kindName(k)}</option>)}</select>
        </label>
        <Field label={t('dt.name')} value={title} placeholder={kindName(kind)} onChange={(e) => setTitle(e.target.value)} maxLength={160} />
        <Field label={t('dt.body')} value={body} list="dt-bodies" onChange={(e) => setBody(e.target.value)} hint={t('dt.bodyHint')} maxLength={80} />
        <datalist id="dt-bodies">{BODIES.map((b) => <option key={b} value={b} />)}</datalist>
        <label className="block text-[13px] font-semibold text-ink">{t('dt.route')}
          <select className={inputClass} value={route} onChange={(e) => setRoute(e.target.value)}>
            <option value="">{t('dt.routeBoth')}</option><option value="qcto">{t('dt.routeQcto')}</option><option value="legacy">{t('dt.routeLegacy')}</option>
          </select>
        </label>
        <Field label={t('dt.startsOn')} type="date" value={startsOn} onChange={(e) => setStartsOn(e.target.value)} hint={t('dt.startsHint')} />
        <Field label={t('dt.note')} value={note} onChange={(e) => setNote(e.target.value)} maxLength={500} />
        <Field label={t('dt.file')} type="file" accept=".docx,.pdf" hint={t('dt.fileHint')} onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
        <Button type="submit" disabled={!file || busy}>{t('dt.save')}</Button>
      </form>
    </Drawer>
  );
}

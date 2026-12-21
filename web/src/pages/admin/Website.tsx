import { useEffect, useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ExternalLink, ImagePlus, Monitor, Plus, Smartphone, Trash2 } from 'lucide-react';
import type { SiteDraft, SiteEditor, SiteLayout } from '@simuwork/core';
import { useSignedIn } from '../../app/access';
import { Badge, Button, Card, Field, inputClass, PageHeader, Skeleton, Switch, useToast, cx } from '../../components/ui';
import { api, apiText, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { relativeTime } from '../../lib/time';
import { PhotosCard, SectionsCard, THEMED, WordsCards } from './WebsiteSections';

const LAYOUTS: SiteLayout[] = ['jacaranda', 'editorial', 'vivid', 'corporate', 'night', 'bold', 'clean', 'warm'];
type Page = 'home' | 'programme' | 'apply' | 'employers' | 'about';

/**
 * Sprint 10.2: the website builder. Every change is saved as a draft after a short pause and shown in the live
 * preview (rendered by the server exactly as visitors will see it). Publish puts the draft live.
 */
export default function Website() {
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const session = useSignedIn();
  const q = useQuery({ queryKey: ['site'], queryFn: async () => (await api<{ data: SiteEditor }>('/site')).data });
  const [draft, setDraft] = useState<SiteDraft | null>(null);
  const [dirty, setDirty] = useState(false);
  const [page, setPage] = useState<Page>('home');
  const [device, setDevice] = useState<'phone' | 'desktop'>('phone');
  const [html, setHtml] = useState('');
  const [version, setVersion] = useState(0);

  useEffect(() => {
    if (q.data && draft === null) setDraft(q.data.draft);
  }, [q.data, draft]);

  const save = useMutation({
    mutationFn: async (d: SiteDraft) => (await api<{ data: SiteEditor }>('/site', { method: 'PUT', body: { draft: d } })).data,
    onSuccess: (data) => {
      qc.setQueryData(['site'], data);
      setDirty(false);
      setVersion((v) => v + 1);
    },
  });
  const publish = useMutation({
    mutationFn: async () => {
      if (draft && dirty) await save.mutateAsync(draft);
      return (await api<{ data: SiteEditor }>('/site/publish', { method: 'POST' })).data;
    },
    onSuccess: (data) => {
      qc.setQueryData(['site'], data);
      toast(t('wb.live'));
    },
  });

  // Save the draft a moment after the last change, then refresh the preview.
  useEffect(() => {
    if (!draft || !dirty) return;
    const id = setTimeout(() => save.mutate(draft), 800);
    return () => clearTimeout(id);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [draft, dirty]);

  useEffect(() => {
    if (!q.data) return;
    const ctl = new AbortController();
    apiText(`/site/preview?page=${page}&lang=${locale}`, ctl.signal).then(setHtml).catch(() => undefined);
    return () => ctl.abort();
  }, [q.data, page, version, locale]);

  if (q.isLoading || !draft || !q.data) return <div className="space-y-4"><Skeleton className="h-10 w-64" /><Skeleton className="h-96" /></div>;
  const editor = q.data;
  const change = (fn: (d: SiteDraft) => SiteDraft) => { setDraft((d) => (d ? fn(d) : d)); setDirty(true); };
  const err = save.error instanceof ApiError ? save.error : null;
  const host = typeof window !== 'undefined' ? window.location.origin : '';

  return (
    <div className="sw-in">
      <PageHeader
        title={t('nav.admin.website')}
        lead={t('wb.lead')}
        actions={(
          <div className="flex flex-wrap items-center gap-2">
            <span className="text-[13px] text-muted" aria-live="polite">{save.isPending ? t('wb.saving') : dirty ? '' : editor.changed ? t('wb.saved') : ''}</span>
            {editor.published && <a href={`${host}/`} target="_blank" rel="noopener" className="inline-flex h-10 items-center gap-2 rounded-xl border border-line bg-surface px-4 text-sm font-medium text-ink hover:bg-surface-2"><ExternalLink className="size-4" />{t('wb.view')}</a>}
            <Button loading={publish.isPending} disabled={!editor.changed && !dirty && editor.published} onClick={() => publish.mutate()}>{t('wb.publish')}</Button>
          </div>
        )}
      />
      <div className="mb-4 flex flex-wrap items-center gap-2">
        {editor.published ? <Badge tone="success">{t('wb.published', { when: relativeTime(editor.published_at!, locale) })}</Badge> : <Badge tone="warning">{t('wb.notPublished')}</Badge>}
        {editor.published && (editor.changed || dirty) && <span className="text-[13px] text-muted">{t('wb.unpublished')}</span>}
      </div>

      <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(360px,460px)]">
        <div className="space-y-5">
          <Card className="space-y-4 p-5">
            <Switch checked={draft.enabled} onChange={(v) => change((d) => ({ ...d, enabled: v }))} label={t('wb.on')} />
            <fieldset>
              <legend className="mb-2 text-[13px] font-semibold text-ink">{t('wb.layout')}</legend>
              <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                {LAYOUTS.map((l) => (
                  <button key={l} type="button" aria-pressed={draft.layout === l} onClick={() => change((d) => ({ ...d, layout: l }))}
                    className={cx('rounded-xl border-2 p-2 text-left transition', draft.layout === l ? 'border-[var(--brand-primary)]' : 'border-line hover:border-[var(--sw-muted)]')}>
                    {THEMED.includes(l) ? <img src={`/site-designs/${l}.jpg`} alt="" width={560} height={428} loading="lazy" className="aspect-[120/72] w-full rounded-md border border-line object-cover object-top" />
                      : <LayoutThumb layout={l} primary={session.tenant!.branding.primary} accent={session.tenant!.branding.accent} />}
                    <span className="mt-1.5 block text-[13px] font-semibold">{t(`wb.layout.${l}` as 'wb.layout.bold')}</span>
                  </button>
                ))}
              </div>
            </fieldset>
          </Card>

          <Card className="space-y-4 p-5">
            <h2 className="text-[15px] font-semibold">{t('wb.hero')}</h2>
            <Field label={t('wb.headline')} value={draft.hero.headline} maxLength={90} error={err?.field('hero.headline')} onChange={(e) => change((d) => ({ ...d, hero: { ...d.hero, headline: e.target.value } }))} />
            <Field label={t('wb.subline')} value={draft.hero.subline} maxLength={200} onChange={(e) => change((d) => ({ ...d, hero: { ...d.hero, subline: e.target.value } }))} />
            <HeroPicture url={draft.hero.image_url} onChange={(url) => change((d) => ({ ...d, hero: { ...d.hero, image_url: url } }))} />
          </Card>

          <Card className="space-y-3 p-5">
            <h2 className="text-[15px] font-semibold">{t('wb.programmes')}</h2>
            <p className="text-[13px] text-muted">{t('wb.programmesLead')}</p>
            {editor.offered.length === 0 && <p className="text-[14px]">{t('wb.noProgrammes')}</p>}
            {editor.offered.map((o) => {
              const p = draft.programmes.find((x) => x.code === o.code);
              const toggle = (on: boolean) => change((d) => ({ ...d, programmes: on ? [...d.programmes, { code: o.code, pitch: '', cost: '', intake: '', requirements: '' }] : d.programmes.filter((x) => x.code !== o.code) }));
              const put = (k: 'pitch' | 'cost' | 'intake' | 'requirements', v: string) => change((d) => ({ ...d, programmes: d.programmes.map((x) => (x.code === o.code ? { ...x, [k]: v } : x)) }));
              return (
                <div key={o.code} className="rounded-xl border border-line p-3">
                  <label className="flex items-center gap-2 font-semibold"><input type="checkbox" className="size-4" checked={!!p} onChange={(e) => toggle(e.target.checked)} />{o.title}</label>
                  {p && (
                    <div className="mt-3 grid gap-3 sm:grid-cols-2">
                      <div className="sm:col-span-2"><Field label={t('wb.pitch')} value={p.pitch} maxLength={240} onChange={(e) => put('pitch', e.target.value)} /></div>
                      <Field label={t('wb.cost')} value={p.cost} maxLength={60} onChange={(e) => put('cost', e.target.value)} />
                      <Field label={t('wb.intake')} value={p.intake} maxLength={60} onChange={(e) => put('intake', e.target.value)} />
                      <div className="sm:col-span-2"><Field label={t('wb.requirements')} value={p.requirements} maxLength={200} onChange={(e) => put('requirements', e.target.value)} /></div>
                    </div>
                  )}
                </div>
              );
            })}
            <div className="flex flex-wrap gap-x-6 gap-y-2 pt-1">
              <Switch checked={draft.show_simulators} onChange={(v) => change((d) => ({ ...d, show_simulators: v }))} label={t('wb.showSims')} />
              <Switch checked={draft.show_stats} onChange={(v) => change((d) => ({ ...d, show_stats: v }))} label={t('wb.showStats')} />
            </div>
          </Card>

          <Card className="space-y-3 p-5">
            <h2 className="text-[15px] font-semibold">{t('wb.taster')}</h2>
            <Switch checked={draft.taster?.enabled ?? true} onChange={(v) => change((d) => ({ ...d, taster: { ...d.taster, enabled: v, code: d.taster?.code ?? null } }))} label={t('wb.tasterOn')} />
            {(draft.taster?.enabled ?? true) && (editor.tasters?.length ?? 0) > 0 && (
              <label className="block text-[13px] font-semibold text-ink">{t('wb.tasterPick')}
                <select className={cx(inputClass, 'mt-1')} value={draft.taster?.code ?? ''} onChange={(e) => change((d) => ({ ...d, taster: { ...d.taster, enabled: true, code: e.target.value || null } }))}>
                  <option value="">{t('wb.tasterAuto')}</option>
                  {editor.tasters!.map((x) => <option key={x.code} value={x.code}>{`${x.title} · ${x.programme} · ${x.minutes} min`}</option>)}
                </select>
              </label>
            )}
            {(draft.taster?.enabled ?? true) && editor.offered.some((p) => editor.tasters?.some((x) => x.programme_code === p.code)) && (
              <div className="space-y-2">
                <p className="text-[13px] font-semibold text-ink">{t('wb.tasterPer')}</p>
                <p className="text-[12.5px] text-muted">{t('wb.tasterPerHelp')}</p>
                {editor.offered.map((p) => {
                  const mine = (editor.tasters ?? []).filter((x) => x.programme_code === p.code);
                  if (mine.length === 0) return null;
                  return (
                    <label key={p.code} className="block text-[13px] text-ink">{p.title}
                      <select className={cx(inputClass, 'mt-1')} value={draft.taster?.per?.[p.code] ?? ''}
                        onChange={(e) => change((d) => {
                          const per = { ...(d.taster?.per ?? {}) };
                          if (e.target.value) per[p.code] = e.target.value; else delete per[p.code];
                          return { ...d, taster: { enabled: true, code: d.taster?.code ?? null, per } };
                        })}>
                        <option value="">{t('wb.tasterAuto')}</option>
                        {mine.map((x) => <option key={x.code} value={x.code}>{`${x.title} · ${x.minutes} min`}</option>)}
                      </select>
                    </label>
                  );
                })}
              </div>
            )}
          </Card>

          {THEMED.includes(draft.layout) && <><SectionsCard draft={draft} change={change} /><PhotosCard draft={draft} change={change} /></>}
          <WordsCards draft={draft} change={change} />

          <Pairs title={t('wb.why')} rows={draft.why.map((w) => [w.title, w.text])} max={4} labels={[t('wb.whyTitle'), t('wb.whyText')]} limits={[60, 200]}
            onChange={(rows) => change((d) => ({ ...d, why: rows.map(([title, text]) => ({ title, text })) }))} />
          <Pairs title={t('wb.faqs')} rows={draft.faqs.map((f) => [f.q, f.a])} max={10} labels={[t('wb.q'), t('wb.a')]} limits={[160, 600]}
            onChange={(rows) => change((d) => ({ ...d, faqs: rows.map(([q2, a]) => ({ q: q2, a })) }))} />

          <Card className="space-y-4 p-5">
            <div><h2 className="text-[15px] font-semibold">{t('wb.trust')}</h2><p className="text-[13px] text-muted">{t('wb.trustHint')}</p></div>
            <div className="grid gap-4 sm:grid-cols-3">
              {(['accreditation', 'setas', 'bbbee'] as const).map((k) => (
                <Field key={k} label={t(`wb.trust.${k}`)} value={draft.trust?.[k] ?? ''} maxLength={k === 'setas' ? 120 : 60} error={err?.field(`trust.${k}`)}
                  onChange={(e) => change((d) => ({ ...d, trust: { accreditation: '', setas: '', bbbee: '', ...d.trust, [k]: e.target.value } }))} />
              ))}
            </div>
          </Card>

          <Card className="space-y-4 p-5">
            <h2 className="text-[15px] font-semibold">{t('wb.contact')}</h2>
            <div className="grid gap-4 sm:grid-cols-2">
              {(['phone', 'whatsapp', 'email', 'hours'] as const).map((k) => (
                <Field key={k} label={t(`wb.${k}`)} type={k === 'email' ? 'email' : k === 'hours' ? 'text' : 'tel'} value={draft.contact[k]} error={err?.field(`contact.${k}`)}
                  onChange={(e) => change((d) => ({ ...d, contact: { ...d.contact, [k]: e.target.value } }))} />
              ))}
              <div className="sm:col-span-2"><Field label={t('wb.address')} value={draft.contact.address} maxLength={200} onChange={(e) => change((d) => ({ ...d, contact: { ...d.contact, address: e.target.value } }))} /></div>
            </div>
          </Card>
          <p className="text-[13px] text-muted">{t('wb.footer')}</p>
        </div>

        <div className="xl:sticky xl:top-4 xl:self-start">
          <Card className="overflow-hidden">
            <div className="flex items-center gap-2 border-b border-line p-2">
              <span className="px-2 text-[13px] font-semibold">{t('wb.preview')}</span>
              <div className="ml-auto flex flex-wrap gap-1" role="group" aria-label={t('wb.preview')}>
                {(['home', 'programme', 'employers', 'about', 'apply'] as Page[]).map((p) => (
                  <Button key={p} size="sm" variant={page === p ? 'secondary' : 'ghost'} aria-pressed={page === p} onClick={() => setPage(p)} disabled={p === 'programme' && draft.programmes.length === 0}>{t(`wb.page.${p}`)}</Button>
                ))}
                <Button size="sm" variant="ghost" aria-label={device === 'phone' ? t('wb.device.desktop') : t('wb.device.phone')} onClick={() => setDevice((d) => (d === 'phone' ? 'desktop' : 'phone'))}>
                  {device === 'phone' ? <Monitor className="size-4" /> : <Smartphone className="size-4" />}
                </Button>
              </div>
            </div>
            <div className="flex justify-center bg-surface-2 p-3">
              <iframe title={t('wb.preview')} srcDoc={html} sandbox="" className={cx('h-[640px] rounded-lg border border-line bg-white', device === 'phone' ? 'w-[375px]' : 'w-full')} />
            </div>
          </Card>
        </div>
      </div>
    </div>
  );
}

function LayoutThumb({ layout, primary, accent }: { layout: SiteLayout; primary: string; accent: string }) {
  const bg = layout === 'night' ? '#121417' : layout === 'bold' || layout === 'jacaranda' || layout === 'vivid' ? primary : layout === 'warm' ? '#F3E6D3' : '#FFFFFF';
  const ink = layout === 'bold' || layout === 'jacaranda' || layout === 'vivid' || layout === 'night' ? '#FFFFFF' : '#14181F';
  return (
    <svg viewBox="0 0 120 72" className="w-full rounded-md border border-line" aria-hidden="true">
      <rect width="120" height="72" fill={layout === 'warm' ? '#FBF6EF' : '#FFFFFF'} />
      <rect width="120" height="38" fill={bg} />
      <rect x="10" y="10" width="52" height="6" rx={layout === 'warm' ? 3 : 1} fill={ink} />
      <rect x="10" y="20" width="38" height="3" rx="1.5" fill={ink} opacity=".6" />
      <rect x="10" y="27" width="22" height="7" rx={layout === 'warm' ? 3.5 : 1.5} fill={accent} />
      {[0, 1, 2].map((i) => <rect key={i} x={10 + i * 35} y="45" width="30" height="20" rx={layout === 'warm' ? 5 : 2} fill="#FFFFFF" stroke="#E3E6EB" />)}
    </svg>
  );
}

function HeroPicture({ url, onChange }: { url: string | null; onChange: (url: string | null) => void }) {
  const { t } = useI18n();
  const input = useRef<HTMLInputElement>(null);
  const upload = useMutation({
    mutationFn: async (file: File) => {
      const body = new FormData();
      body.append('file', file);
      return (await api<{ data: { url: string } }>('/site/images', { method: 'POST', body })).data.url;
    },
    onSuccess: onChange,
  });
  const error = upload.error instanceof ApiError ? upload.error.field('file') ?? upload.error.message : null;
  return (
    <div>
      <span className="mb-1.5 block text-[13px] font-semibold text-ink">{t('wb.picture')}</span>
      <div className="flex flex-wrap items-center gap-3">
        {url && <img src={url} alt="" className="h-16 w-28 rounded-lg border border-line object-cover" />}
        <input ref={input} type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" aria-label={t('wb.upload')}
          onChange={(e) => { const f = e.target.files?.[0]; if (f) upload.mutate(f); e.target.value = ''; }} />
        <Button variant="secondary" size="sm" icon={<ImagePlus className="size-4" />} loading={upload.isPending} onClick={() => input.current?.click()}>{t('wb.upload')}</Button>
        {url && <Button variant="ghost" size="sm" onClick={() => onChange(null)}>{t('wb.remove')}</Button>}
      </div>
      <p className={cx('mt-1.5 text-[13px]', error ? 'font-medium text-[#C92A2F]' : 'text-muted')} role={error ? 'alert' : undefined}>{error ?? t('wb.pictureHint')}</p>
    </div>
  );
}

function Pairs({ title, rows, max, labels, limits, onChange }: { title: string; rows: [string, string][]; max: number; labels: [string, string]; limits: [number, number]; onChange: (rows: [string, string][]) => void }) {
  const { t } = useI18n();
  const put = (i: number, j: 0 | 1, v: string) => onChange(rows.map((r, k) => (k === i ? (j === 0 ? [v, r[1]] : [r[0], v]) : r)));
  return (
    <Card className="space-y-3 p-5">
      <h2 className="text-[15px] font-semibold">{title}</h2>
      {rows.map((r, i) => (
        <div key={i} className="grid gap-2 rounded-xl border border-line p-3">
          <div className="flex items-end gap-2">
            <div className="flex-1"><Field label={labels[0]} value={r[0]} maxLength={limits[0]} onChange={(e) => put(i, 0, e.target.value)} /></div>
            <Button variant="ghost" size="sm" aria-label={t('wb.remove')} onClick={() => onChange(rows.filter((_, k) => k !== i))}><Trash2 className="size-4" /></Button>
          </div>
          <label className="text-[13px] font-semibold" htmlFor={`${title}-${i}`}>{labels[1]}</label>
          <textarea id={`${title}-${i}`} rows={2} value={r[1]} maxLength={limits[1]} onChange={(e) => put(i, 1, e.target.value)} className={cx(inputClass, 'h-auto py-2.5')} />
        </div>
      ))}
      {rows.length < max && <Button variant="secondary" size="sm" icon={<Plus className="size-4" />} onClick={() => onChange([...rows, ['', '']])}>{t('wb.add')}</Button>}
    </Card>
  );
}

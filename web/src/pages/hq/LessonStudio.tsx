import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { Link, useParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowDown, ArrowLeft, ArrowUp, BookOpen, CheckCircle2, Clapperboard, MonitorPlay, Image as ImageIcon, Languages, Loader2, Plus, Save, Sparkles, Trash2, Upload } from 'lucide-react';
import { EXPLAINER_ICONS, localiseBlocks, type ClassroomEstimate, type ClassroomScene, type ContentAssetItem, type ContentLocale, type LessonBlock, type LessonBlockType, type LessonI18n, type StudioActivityDetail } from '@simuwork/core';
import type { MessageKey } from '@simuwork/core/locales/en';
import { LessonView } from '../../components/lesson/LessonView';
import { Badge, Button, Card, cx, Drawer, inputClass, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { can, useSession } from '../../lib/session';
import { relativeTime } from '../../lib/time';

const LOCALES: ContentLocale[] = ['en', 'zu', 'xh', 'af'];
const TYPES: LessonBlockType[] = ['classroom', 'avatar', 'explainer', 'narration', 'text', 'mistakes', 'keypoints', 'cards', 'image', 'check', 'video', 'try'];
const newId = () => Math.random().toString(36).slice(2, 10).padEnd(8, '0');

function blank(type: LessonBlockType): LessonBlock {
  const id = newId();
  switch (type) {
    case 'text': return { id, type, body: '' };
    case 'keypoints': return { id, type, items: [''] };
    case 'image': return { id, type, asset_id: '', alt: '' };
    case 'narration': return { id, type, script: '', audio_asset_id: null };
    case 'video': return { id, type, asset_id: '', low_asset_id: null, text: '' };
    case 'check': return { id, type, prompt: '', options: ['', ''], answer: 0, explain: '', outcome: null };
    case 'try': return { id, type, activity_code: '' };
    case 'explainer': return { id, type, icons: ['idea', 'check'], captions: ['', ''], highlights: ['', ''] };
    case 'avatar': return { id, type, script: '', presenter: 'thandi', video_asset_id: null, low_asset_id: null };
    case 'cards': return { id, type, fronts: [''], backs: [''] };
    case 'mistakes': return { id, type, wrongs: [''], rights: [''], whys: [''] };
    case 'classroom': return { id, type, presenter: 'thandi', scenes: [], video_asset_id: null, seconds: null };
  }
}

const mins = (s: number) => Math.max(1, Math.round(s / 60));

const errorText = (e: unknown, fallback: string) => (e instanceof ApiError ? Object.values(e.errors).flat().join(' ') || e.message : fallback);

/** HQ Course Studio: edit a lesson's blocks, draft with AI, translate, review and publish — with a live phone preview. */
export default function LessonStudio() {
  const { id = '', code = '' } = useParams();
  const { t } = useI18n();
  // 13 Dec 2026: no reload when the window gets focus again, and the editor starts over only when the lesson itself
  // changed (a save, a publish, a new video), not on every refetch: that made the page jump and dropped unsaved edits.
  const detail = useQuery({ queryKey: ['studio-activity', id], queryFn: () => api<{ data: StudioActivityDetail }>(`/platform/activities/${id}`), refetchOnWindowFocus: false });
  if (!detail.data) return <div className="space-y-4"><Skeleton className="h-10 w-80" /><Skeleton className="h-[480px] rounded-2xl" /></div>;
  const a = detail.data.data;
  return <Editor key={`${a.id}:${a.status}:${a.content_version}:${JSON.stringify(a.draft)}`} code={code} a={a} t={t} />;
}

function Editor({ code, a, t }: { code: string; a: StudioActivityDetail; t: ReturnType<typeof useI18n>['t'] }) {
  const toast = useToast();
  const qc = useQueryClient();
  const { data: session } = useSession();
  const [blocks, setBlocks] = useState<LessonBlock[]>(a.draft.blocks);
  const [i18n, setI18n] = useState<LessonI18n>(a.draft.i18n);
  const [assets, setAssets] = useState<Record<string, ContentAssetItem>>(a.assets);
  const [locale, setLocale] = useState<ContentLocale>('en');
  const [adding, setAdding] = useState(false);
  const dirty = JSON.stringify(blocks) !== JSON.stringify(a.draft.blocks) || JSON.stringify(i18n) !== JSON.stringify(a.draft.i18n);
  const author = can(session, 'content.author');
  const reviewer = can(session, 'content.review');
  const publisher = can(session, 'content.publish');
  const scenarios = useMemo(() => Object.fromEntries(a.scenarios.map((s) => [s.code, s.title])), [a.scenarios]);

  const done = (r: { data: StudioActivityDetail }, msg?: string) => {
    qc.setQueryData(['studio-activity', a.id], r);
    void qc.invalidateQueries({ queryKey: ['studio-activities', code] });
    if (msg) toast(msg);
  };
  const call = useMutation({
    mutationFn: ({ path, body, method = 'POST' }: { path: string; body?: unknown; method?: 'POST' | 'PATCH'; msg?: string }) => api<{ data: StudioActivityDetail }>(`/platform/activities/${a.id}${path}`, { method, body }),
    onSuccess: (r, v) => done(r, v.msg),
    onError: (e) => toast(errorText(e, t('common.error')), 'error'),
  });
  // Presenter videos take minutes: their status is checked every 20 s while one is being made, and the lesson reloads
  // when it is ready (unless there are unsaved edits).
  const [making, setMaking] = useState(() => Object.values(a.videos ?? {}).some((v) => v?.status === 'making'));
  const videos = useQuery({
    queryKey: ['studio-videos', a.id], enabled: making, refetchInterval: 20_000,
    queryFn: async () => (await api<{ data: StudioActivityDetail }>(`/platform/activities/${a.id}`)).data.videos ?? {},
  });
  const status = videos.data ?? a.videos ?? {};
  useEffect(() => {
    if (!videos.data) return;
    const still = Object.values(videos.data).some((v) => v?.status === 'making');
    if (!still) {
      setMaking(false);
      if (!dirty) void qc.invalidateQueries({ queryKey: ['studio-activity', a.id] });
    }
  }, [videos.data]); // eslint-disable-line react-hooks/exhaustive-deps
  const avatar = useMutation({
    mutationFn: (blockId: string) => api(`/platform/activities/${a.id}/avatar`, { method: 'POST', body: { block_id: blockId } }),
    onSuccess: () => { toast(t('ls.avatarQueued')); setMaking(true); void videos.refetch(); },
    onError: (e) => toast(errorText(e, t('common.error')), 'error'),
  });
  const save = () => call.mutate({ path: '', method: 'PATCH', body: { blocks, i18n }, msg: t('ls.saved') });
  const guard = (fn: () => void) => () => (dirty ? toast(t('ls.saveFirst'), 'error') : fn());
  // 13 Dec 2026: "Make presenter video" saves unsaved edits first, so nobody is told to save and click again.
  const [savingFor, setSavingFor] = useState<string | null>(null);
  const makeVideo = async (blockId: string) => {
    const saved = dirty;
    if (saved) {
      setSavingFor(blockId);
      try {
        await api(`/platform/activities/${a.id}`, { method: 'PATCH', body: { blocks, i18n } });
      } catch (e) {
        toast(errorText(e, t('common.error')), 'error');
        return;
      } finally {
        setSavingFor(null);
      }
    }
    avatar.mutate(blockId, { onSuccess: () => { if (saved) void qc.invalidateQueries({ queryKey: ['studio-activity', a.id] }); } });
  };
  // 13 Dec 2026: the presenter's words drafted by AI from the lesson; the author reads and edits them before saving.
  const script = useMutation({
    mutationFn: ({ presenter }: { blockId: string; presenter: string }) => api<{ data: { script: string } }>(`/platform/activities/${a.id}/avatar-script`, { method: 'POST', body: { presenter } }),
    onSuccess: (r, v) => { setBlocks((all) => all.map((x) => (x.id === v.blockId && x.type === 'avatar' ? { ...x, script: r.data.script } : x))); toast(t('ls.aiScriptDone')); },
    onError: (e) => toast(errorText(e, t('common.error')), 'error'),
  });
  const writeScript = (b: LessonBlock) => {
    if (b.type !== 'avatar' || (b.script.trim() && !window.confirm(t('ls.aiScriptReplace')))) return;
    script.mutate({ blockId: b.id, presenter: b.presenter });
  };

  // V-1: the classroom video. "Write with AI" writes the whole script into the lesson (saved by the server);
  // "Make video" first shows the length, the HeyGen cost and the live balance, and only starts on Confirm.
  const classroom = blocks.find((x) => x.type === 'classroom');
  const writeClassroom = guard(() => {
    if (classroom?.type === 'classroom' && classroom.scenes.length > 0 && !window.confirm(t('ls.cv.replace'))) return;
    call.mutate({ path: '/classroom-script', body: { presenter: classroom?.type === 'classroom' ? classroom.presenter : 'thandi' }, msg: t('ls.cv.written') });
  });
  const writingClassroom = call.isPending && call.variables?.path === '/classroom-script';
  const [confirming, setConfirming] = useState<string | null>(null);
  const openClassroom = async (blockId: string) => {
    if (dirty) {
      setSavingFor(blockId);
      try { await api(`/platform/activities/${a.id}`, { method: 'PATCH', body: { blocks, i18n } }); } catch (e) { toast(errorText(e, t('common.error')), 'error'); return; } finally { setSavingFor(null); }
      void qc.invalidateQueries({ queryKey: ['studio-activity', a.id] });
    }
    setConfirming(blockId);
  };
  const classroomVideo = useMutation({
    mutationFn: (blockId: string) => api(`/platform/activities/${a.id}/classroom-video`, { method: 'POST', body: { block_id: blockId } }),
    onSuccess: () => { setConfirming(null); toast(t('ls.cv.queued')); setMaking(true); void videos.refetch(); },
    onError: (e) => toast(errorText(e, t('common.error')), 'error'),
  });

  const setBlock = (i: number, b: LessonBlock) => setBlocks((all) => all.map((x, j) => (j === i ? b : x)));
  const move = (i: number, d: -1 | 1) => setBlocks((all) => { const n = [...all]; const [x] = n.splice(i, 1); n.splice(i + d, 0, x!); return n; });
  const setTr = (blockId: string, field: string, value: string | string[]) =>
    setI18n((all) => ({ ...all, [locale]: { ...(all[locale as 'zu'] ?? {}), [blockId]: { ...(all[locale as 'zu']?.[blockId] ?? {}), [field]: value } } }));

  const review = a.draft.review[locale];
  const preview = localiseBlocks(blocks, i18n, locale);

  return (
    <div className="sw-in">
      <Link to={`/hq/programmes/${code}`} className="mb-3 inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('ls.back')}</Link>
      <div className="mb-5 flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <div>
          <p className="text-[12px] font-semibold uppercase tracking-wide text-muted">{a.code} · {a.outcomes.join(', ')}</p>
          <h1 className="mt-1 text-[26px] font-bold tracking-tight text-ink">{a.title}</h1>
          <div className="mt-2 flex flex-wrap gap-2">
            <Badge tone={a.status === 'published' ? 'success' : 'neutral'}>{t(a.status === 'published' ? 'cs.status.published' : 'cs.status.draft')}{a.status === 'published' ? ` · v${a.content_version}` : ''}</Badge>
            {a.has_draft && a.status === 'published' && <Badge tone="warning">{t('cs.status.changed')}</Badge>}
          </div>
        </div>
        <div className="flex flex-wrap gap-2">
          {author && a.ai_ready && locale === 'en' && <Button variant="secondary" icon={<Sparkles className="size-4" />} loading={call.isPending && call.variables?.path === '/ai-draft'} onClick={() => (blocks.length && !window.confirm(t('ls.aiReplace')) ? undefined : call.mutate({ path: '/ai-draft', msg: t('ls.aiDone') }))}>{t('ls.aiDraft')}</Button>}
          {author && a.ai_ready && locale === 'en' && <Button variant="secondary" icon={<MonitorPlay className="size-4" />} loading={call.isPending && call.variables?.path === '/classroom-script'} onClick={writeClassroom}>{t('ls.cv.write')}</Button>}
          {author && a.ai_ready && locale !== 'en' && <Button variant="secondary" icon={<Languages className="size-4" />} loading={call.isPending && call.variables?.path === '/translate'} onClick={guard(() => call.mutate({ path: '/translate', body: { locales: [locale] }, msg: t('ls.translated') }))}>{t('ls.aiTranslate')}</Button>}
          {author && <Button variant="secondary" icon={<Save className="size-4" />} disabled={!dirty} loading={call.isPending && call.variables?.method === 'PATCH'} onClick={save}>{t('common.save')}</Button>}
          {publisher && <Button icon={<Upload className="size-4" />} loading={call.isPending && call.variables?.path === '/publish'} onClick={guard(() => call.mutate({ path: '/publish', msg: t('ls.publishedMsg') }))}>{t('ls.publish')}</Button>}
        </div>
      </div>

      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div role="tablist" aria-label={t('ls.language')} className="inline-flex rounded-xl bg-surface-2 p-1">
          {LOCALES.map((l) => (
            <button key={l} role="tab" aria-selected={locale === l} onClick={() => setLocale(l)} className={cx('flex h-9 items-center gap-1.5 rounded-lg px-3.5 text-[13px] font-semibold transition', locale === l ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink')}>
              {t(`ls.lang.${l}` as MessageKey)}
              {a.review[l] === 'reviewed' ? <CheckCircle2 className="size-3.5 text-[#1E7A46]" /> : a.review[l] === 'ai' ? <Sparkles className="size-3.5 text-[#9A5B00]" /> : null}
            </button>
          ))}
        </div>
        {reviewer && (
          <label className="flex items-center gap-2 text-[13px] font-medium text-ink">
            <input type="checkbox" className="size-4 accent-[var(--brand-primary)]" checked={!!review?.by} disabled={dirty || (locale !== 'en' && !i18n[locale as 'zu'])}
              onChange={(e) => call.mutate({ path: '/review', body: { locale, reviewed: e.target.checked }, msg: e.target.checked ? t('ls.reviewedMsg') : undefined })} />
            {review?.by ? t('ls.reviewedBy', { name: review.by }) : t('ls.markReviewed')}
          </label>
        )}
      </div>
      {locale !== 'en' && <p className="mb-4 rounded-xl bg-surface-2 px-4 py-2.5 text-[13px] text-muted">{t('ls.translationNote')}</p>}
      {a.problems.length > 0 && !dirty && <div role="alert" className="mb-4 rounded-xl border border-[#F5C26B] bg-[#FFF7E6] px-4 py-3 text-[13px] text-[#7A4A00] dark:bg-[#9A5B00]/20 dark:text-[#F5C26B]"><p className="font-semibold">{t('ls.beforePublish')}</p><ul className="mt-1 list-disc pl-5">{a.problems.map((p) => <li key={p}>{p}</li>)}</ul></div>}

      <div className="grid gap-6 xl:grid-cols-[1fr_400px]">
        <div className="space-y-3">
          {locale === 'en' && (writingClassroom || classroom) && (
            <ClassroomGuide writing={writingClassroom} b={classroom?.type === 'classroom' ? classroom : undefined} video={classroom ? status[classroom.id] : undefined}
              assets={assets} busy={!!classroom && savingFor === classroom.id} readOnly={!author}
              onShow={() => document.getElementById(`block-${classroom?.id ?? ''}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' })}
              onMake={() => classroom && void openClassroom(classroom.id)} />
          )}
          {blocks.length === 0 && <Card className="p-8 text-center text-[14px] text-muted">{t(a.ai_ready ? 'ls.emptyAi' : 'ls.empty')}</Card>}
          {blocks.map((b, i) => (
            <Card key={b.id} id={`block-${b.id}`} className="scroll-mt-20 p-4">
              <div className="mb-3 flex items-center justify-between gap-2">
                <span className="text-[12px] font-bold uppercase tracking-wide text-muted">{i + 1}. {t(`ls.type.${b.type}` as MessageKey)}</span>
                {author && locale === 'en' && (
                  <span className="flex gap-1">
                    <IconButton label={t('ls.up')} disabled={i === 0} onClick={() => move(i, -1)}><ArrowUp className="size-4" /></IconButton>
                    <IconButton label={t('ls.down')} disabled={i === blocks.length - 1} onClick={() => move(i, 1)}><ArrowDown className="size-4" /></IconButton>
                    <IconButton label={t('ls.remove')} onClick={() => setBlocks((all) => all.filter((_, j) => j !== i))}><Trash2 className="size-4" /></IconButton>
                  </span>
                )}
              </div>
              {locale === 'en'
                ? <BlockEditor b={b} onChange={(x) => setBlock(i, x)} readOnly={!author} assets={assets} onAsset={(x) => setAssets((all) => ({ ...all, [x.id]: x }))} scenarios={a.scenarios} outcomes={a.outcome_details} onAvatar={(blockId) => void makeVideo(blockId)} video={status[b.id]}
                    videoBusy={savingFor === b.id || (avatar.isPending && avatar.variables === b.id)}
                    onScript={a.ai_ready ? () => (b.type === 'classroom' ? writeClassroom() : writeScript(b)) : undefined}
                    scripting={(script.isPending && script.variables?.blockId === b.id) || (b.type === 'classroom' && call.isPending && call.variables?.path === '/classroom-script')}
                    onClassroom={(blockId) => void openClassroom(blockId)} hasClassroom={!!classroom} />
                : <TranslationEditor b={b} tr={i18n[locale as 'zu']?.[b.id] ?? {}} onChange={(f, v) => setTr(b.id, f, v)} readOnly={!author} />}
            </Card>
          ))}
          <Material id={a.id} t={t} />
          {author && locale === 'en' && (adding ? (
            <Card className="flex flex-wrap gap-2 p-4">
              {/* A presenter intro opens the lesson, so it goes to the top; everything else is added at the end. */}
              {TYPES.map((ty) => <Button key={ty} size="sm" variant="secondary" onClick={() => { setBlocks((all) => (ty === 'avatar' ? [blank(ty), ...all] : [...all, blank(ty)])); setAdding(false); }}>{t(`ls.type.${ty}` as MessageKey)}</Button>)}
            </Card>
          ) : <Button variant="secondary" icon={<Plus className="size-4" />} onClick={() => setAdding(true)}>{t('ls.addBlock')}</Button>)}
          {author && dirty && (
            <div role="status" className="sticky bottom-3 z-10 flex items-center justify-between gap-3 rounded-xl border border-line bg-surface px-4 py-3 shadow-lg">
              <span className="text-[13px] font-semibold text-ink">{t('ls.unsaved')}</span>
              <Button size="sm" icon={<Save className="size-4" />} loading={call.isPending && call.variables?.method === 'PATCH'} onClick={save}>{t('common.save')}</Button>
            </div>
          )}
        </div>

        {confirming && <ClassroomConfirm activityId={a.id} blockId={confirming} onClose={() => setConfirming(null)} onConfirm={() => classroomVideo.mutate(confirming)} busy={classroomVideo.isPending} />}
        <div className="xl:sticky xl:top-20 xl:max-h-[calc(100vh-6rem)] xl:self-start xl:overflow-y-auto xl:overscroll-contain xl:pr-1">
          <p className="mb-2 text-center text-[12px] font-semibold uppercase tracking-wide text-muted">{t('ls.preview')}</p>
          <div className="mx-auto w-full max-w-[380px] rounded-[2.2rem] border-[10px] border-nav bg-surface p-4 shadow-xl">
            <div className="max-h-[640px] overflow-y-auto pr-1">
              <h2 className="mb-3 text-[19px] font-bold text-ink">{a.title}</h2>
              <LessonView blocks={preview} assets={assets} scenarios={scenarios} />
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}

function IconButton({ label, disabled, onClick, children }: { label: string; disabled?: boolean; onClick: () => void; children: ReactNode }) {
  return <button type="button" aria-label={label} title={label} disabled={disabled} onClick={onClick} className="flex size-8 items-center justify-center rounded-lg text-muted hover:bg-surface-2 hover:text-ink disabled:opacity-30">{children}</button>;
}

function Text({ label, value, onChange, rows, readOnly, placeholder }: { label: string; value: string; onChange: (v: string) => void; rows?: number; readOnly?: boolean; placeholder?: string }) {
  return (
    <label className="block">
      <span className="mb-1 block text-[12px] font-semibold text-ink">{label}</span>
      {rows ? <textarea rows={rows} value={value} readOnly={readOnly} placeholder={placeholder} onChange={(e) => onChange(e.target.value)} className={cx(inputClass, 'h-auto py-2.5 leading-relaxed')} />
        : <input value={value} readOnly={readOnly} placeholder={placeholder} onChange={(e) => onChange(e.target.value)} className={inputClass} />}
    </label>
  );
}

function Upload_({ kind, label, assetId, assets, onUploaded, readOnly }: { kind: 'image' | 'audio' | 'video'; label: string; assetId: string | null; assets: Record<string, ContentAssetItem>; onUploaded: (a: ContentAssetItem) => void; readOnly?: boolean }) {
  const { t } = useI18n();
  const toast = useToast();
  const up = useMutation({
    mutationFn: (file: File) => { const f = new FormData(); f.append('kind', kind); f.append('file', file); return api<{ data: ContentAssetItem }>('/platform/content-assets', { method: 'POST', body: f }); },
    onSuccess: (r) => onUploaded(r.data),
    onError: (e) => toast(errorText(e, t('common.error')), 'error'),
  });
  const current = assetId ? assets[assetId] : undefined;
  return (
    <div className="flex items-center gap-3">
      {kind === 'image' && (current ? <img src={current.url} alt="" className="size-14 rounded-lg object-cover" /> : <span className="flex size-14 items-center justify-center rounded-lg bg-surface-2 text-muted"><ImageIcon className="size-5" /></span>)}
      <div className="min-w-0 flex-1 text-[13px]"><p className="font-semibold text-ink">{label}</p><p className="truncate text-muted">{current ? `${current.name ?? ''} · ${Math.round(current.bytes / 1024)} KB` : t('ls.noFile')}</p></div>
      {!readOnly && (
        <label className={cx('inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-xl border border-line px-3 text-[13px] font-semibold text-ink hover:bg-surface-2', up.isPending && 'opacity-50')}>
          <Upload className="size-4" />{t(up.isPending ? 'ls.uploading' : 'ls.upload')}
          <input type="file" className="sr-only" accept={`${kind}/*`} onChange={(e) => { const f = e.target.files?.[0]; if (f) up.mutate(f); }} />
        </label>
      )}
    </div>
  );
}

function BlockEditor({ b, onChange, readOnly, assets, onAsset, scenarios, outcomes, onAvatar, video, videoBusy, onScript, scripting, onClassroom, hasClassroom }: {
  b: LessonBlock; onChange: (b: LessonBlock) => void; readOnly: boolean; assets: Record<string, ContentAssetItem>; onAsset: (a: ContentAssetItem) => void;
  scenarios: { code: string; title: string }[]; outcomes: { code: string; statement: string }[]; onAvatar?: (blockId: string) => void;
  video?: { status: 'making' | 'ready' | 'failed'; at: string; error?: string };
  videoBusy?: boolean; onScript?: () => void; scripting?: boolean; onClassroom?: (blockId: string) => void; hasClassroom?: boolean;
}) {
  const { t, locale } = useI18n();
  switch (b.type) {
    case 'classroom': return <ClassroomEditor b={b} onChange={onChange} readOnly={readOnly} assets={assets} video={video} busy={videoBusy} onScript={onScript} scripting={scripting} onMake={onClassroom} />;
    case 'avatar': return (
      <div className="space-y-3">
        <label className="block">
          <span className="mb-1 block text-[12px] font-semibold text-ink">{t('ls.f.presenter')}</span>
          <select value={b.presenter} disabled={readOnly} onChange={(e) => onChange({ ...b, presenter: e.target.value as 'thandi' | 'sipho' })} className={inputClass}>
            <option value="thandi">{t('av.name.thandi')}</option><option value="sipho">{t('av.name.sipho')}</option>
          </select>
        </label>
        <Text label={t('ls.f.presenterSays')} rows={4} value={b.script} readOnly={readOnly} onChange={(script) => onChange({ ...b, script })} />
        {!readOnly && onScript && <Button size="sm" variant="secondary" icon={<Sparkles className="size-4" />} loading={scripting} onClick={onScript}>{t('ls.aiScript')}</Button>}
        {video?.status === 'making'
          ? <p role="status" className="flex items-center gap-1.5 text-[12px] font-semibold text-brand"><Loader2 className="size-3.5 animate-spin" />{t('ls.avatarMaking', { since: relativeTime(video.at, locale) })}</p>
          : video?.status === 'failed'
            ? <p role="alert" className="text-[12px] font-semibold text-[#B42318]">{t('ls.avatarFailed', { reason: video.error ?? '' })}</p>
            : <p className="text-[12px] text-muted">{b.video_asset_id ? t('ls.avatarMade') : t('ls.avatarNarrator')}</p>}
        {hasClassroom && <p className="rounded-lg bg-surface-2 px-3 py-2 text-[12px] text-muted">{t('ls.cv.introNote')}</p>}
        {b.video_asset_id && assets[b.video_asset_id]?.url && <video src={assets[b.video_asset_id]!.url} controls preload="metadata" className="aspect-video w-full max-w-xl rounded-lg bg-black object-contain" aria-label={t('ls.avatarPreview')} />}
        {!readOnly && onAvatar && video?.status !== 'making' && <Button size="sm" variant="secondary" icon={<Clapperboard className="size-4" />} loading={videoBusy} disabled={!b.script.trim()} onClick={() => onAvatar(b.id)}>{t(b.video_asset_id ? 'ls.avatarRemake' : 'ls.avatarMake')}</Button>}
      </div>
    );
    case 'explainer': return (
      <div className="space-y-3">
        {b.captions.map((c, i) => (
          <div key={i} className="grid gap-2 rounded-xl border border-line p-3 sm:grid-cols-[150px_1fr_140px]">
            <select aria-label={t('ls.f.sceneIcon', { n: i + 1 })} value={b.icons[i] ?? 'idea'} disabled={readOnly} onChange={(e) => onChange({ ...b, icons: b.icons.map((x, j) => (j === i ? e.target.value as typeof x : x)) })} className={inputClass}>
              {EXPLAINER_ICONS.map((ic) => <option key={ic} value={ic}>{ic}</option>)}
            </select>
            <input aria-label={t('ls.f.sceneCaption', { n: i + 1 })} placeholder={t('ls.f.sceneCaption', { n: i + 1 })} value={c} readOnly={readOnly} maxLength={200} onChange={(e) => onChange({ ...b, captions: b.captions.map((x, j) => (j === i ? e.target.value : x)) })} className={inputClass} />
            <input aria-label={t('ls.f.sceneHighlight', { n: i + 1 })} placeholder={t('ls.f.highlight')} value={b.highlights[i] ?? ''} readOnly={readOnly} maxLength={40} onChange={(e) => onChange({ ...b, highlights: b.captions.map((_, j) => (j === i ? e.target.value : b.highlights[j] ?? '')) })} className={inputClass} />
          </div>
        ))}
        {!readOnly && b.captions.length < 6 && <Button size="sm" variant="ghost" icon={<Plus className="size-4" />} onClick={() => onChange({ ...b, icons: [...b.icons, 'idea'], captions: [...b.captions, ''], highlights: [...b.highlights, ''] })}>{t('ls.addScene')}</Button>}
      </div>
    );
    case 'cards': return (
      <div className="space-y-2">
        {b.fronts.map((f, i) => (
          <div key={i} className="grid gap-2 sm:grid-cols-2">
            <input aria-label={t('ls.f.cardFront', { n: i + 1 })} placeholder={t('ls.f.cardFront', { n: i + 1 })} value={f} readOnly={readOnly} maxLength={200} onChange={(e) => onChange({ ...b, fronts: b.fronts.map((x, j) => (j === i ? e.target.value : x)) })} className={inputClass} />
            <input aria-label={t('ls.f.cardBack', { n: i + 1 })} placeholder={t('ls.f.cardBack', { n: i + 1 })} value={b.backs[i] ?? ''} readOnly={readOnly} maxLength={300} onChange={(e) => onChange({ ...b, backs: b.fronts.map((_, j) => (j === i ? e.target.value : b.backs[j] ?? '')) })} className={inputClass} />
          </div>
        ))}
        {!readOnly && b.fronts.length < 12 && <Button size="sm" variant="ghost" icon={<Plus className="size-4" />} onClick={() => onChange({ ...b, fronts: [...b.fronts, ''], backs: [...b.backs, ''] })}>{t('ls.addCard')}</Button>}
      </div>
    );
    case 'mistakes': return (
      <div className="space-y-3">
        {b.wrongs.map((w, i) => (
          <div key={i} className="grid gap-2 rounded-xl border border-line p-3">
            <input aria-label={t('ls.f.wrong', { n: i + 1 })} placeholder={t('ls.f.wrong', { n: i + 1 })} value={w} readOnly={readOnly} maxLength={200} onChange={(e) => onChange({ ...b, wrongs: b.wrongs.map((x, j) => (j === i ? e.target.value : x)) })} className={inputClass} />
            <input aria-label={t('ls.f.right', { n: i + 1 })} placeholder={t('ls.f.right', { n: i + 1 })} value={b.rights[i] ?? ''} readOnly={readOnly} maxLength={200} onChange={(e) => onChange({ ...b, rights: b.wrongs.map((_, j) => (j === i ? e.target.value : b.rights[j] ?? '')) })} className={inputClass} />
            <input aria-label={t('ls.f.why', { n: i + 1 })} placeholder={t('ls.f.why', { n: i + 1 })} value={b.whys[i] ?? ''} readOnly={readOnly} maxLength={300} onChange={(e) => onChange({ ...b, whys: b.wrongs.map((_, j) => (j === i ? e.target.value : b.whys[j] ?? '')) })} className={inputClass} />
          </div>
        ))}
        {!readOnly && b.wrongs.length < 6 && <Button size="sm" variant="ghost" icon={<Plus className="size-4" />} onClick={() => onChange({ ...b, wrongs: [...b.wrongs, ''], rights: [...b.rights, ''], whys: [...b.whys, ''] })}>{t('ls.addMistake')}</Button>}
      </div>
    );
    case 'text': return <Text label={t('ls.f.body')} rows={5} value={b.body} readOnly={readOnly} onChange={(body) => onChange({ ...b, body })} />;
    case 'narration': return (
      <div className="space-y-3">
        <Text label={t('ls.f.script')} rows={3} value={b.script} readOnly={readOnly} onChange={(script) => onChange({ ...b, script })} />
        <Upload_ kind="audio" label={t('ls.f.audio')} assetId={b.audio_asset_id} assets={assets} readOnly={readOnly} onUploaded={(x) => { onAsset(x); onChange({ ...b, audio_asset_id: x.id }); }} />
      </div>
    );
    case 'keypoints': return (
      <div className="space-y-2">
        {b.items.map((it, i) => <Text key={i} label={t('ls.f.point', { n: i + 1 })} value={it} readOnly={readOnly} onChange={(v) => onChange({ ...b, items: b.items.map((x, j) => (j === i ? v : x)) })} />)}
        {!readOnly && b.items.length < 6 && <Button size="sm" variant="ghost" icon={<Plus className="size-4" />} onClick={() => onChange({ ...b, items: [...b.items, ''] })}>{t('ls.addPoint')}</Button>}
      </div>
    );
    case 'image': return (
      <div className="space-y-3">
        <Upload_ kind="image" label={t('ls.f.picture')} assetId={b.asset_id || null} assets={assets} readOnly={readOnly} onUploaded={(x) => { onAsset(x); onChange({ ...b, asset_id: x.id }); }} />
        <Text label={t('ls.f.alt')} value={b.alt} readOnly={readOnly} onChange={(alt) => onChange({ ...b, alt })} placeholder={t('ls.f.altPh')} />
      </div>
    );
    case 'video': return (
      <div className="space-y-3">
        <Upload_ kind="video" label={t('ls.f.video')} assetId={b.asset_id || null} assets={assets} readOnly={readOnly} onUploaded={(x) => { onAsset(x); onChange({ ...b, asset_id: x.id }); }} />
        <Upload_ kind="video" label={t('ls.f.videoLow')} assetId={b.low_asset_id} assets={assets} readOnly={readOnly} onUploaded={(x) => { onAsset(x); onChange({ ...b, low_asset_id: x.id }); }} />
        <Text label={t('ls.f.videoText')} rows={3} value={b.text} readOnly={readOnly} onChange={(text) => onChange({ ...b, text })} />
      </div>
    );
    case 'check': return (
      <div className="space-y-3">
        <Text label={t('ls.f.question')} value={b.prompt} readOnly={readOnly} onChange={(prompt) => onChange({ ...b, prompt })} />
        <fieldset className="space-y-2">
          <legend className="mb-1 text-[12px] font-semibold text-ink">{t('ls.f.answers')}</legend>
          {b.options.map((o, i) => (
            <div key={i} className="flex items-center gap-2">
              <input type="radio" name={`ans-${b.id}`} aria-label={t('ls.f.correct', { n: i + 1 })} checked={b.answer === i} disabled={readOnly} onChange={() => onChange({ ...b, answer: i })} className="size-4 accent-[var(--brand-primary)]" />
              <input value={o} readOnly={readOnly} aria-label={t('ls.f.answer', { n: i + 1 })} onChange={(e) => onChange({ ...b, options: b.options.map((x, j) => (j === i ? e.target.value : x)) })} className={inputClass} />
            </div>
          ))}
          {!readOnly && b.options.length < 5 && <Button size="sm" variant="ghost" icon={<Plus className="size-4" />} onClick={() => onChange({ ...b, options: [...b.options, ''] })}>{t('ls.addAnswer')}</Button>}
        </fieldset>
        <Text label={t('ls.f.hint')} rows={1} value={b.hint ?? ''} readOnly={readOnly} onChange={(hint) => onChange({ ...b, hint })} />
        <Text label={t('ls.f.explain')} rows={2} value={b.explain} readOnly={readOnly} onChange={(explain) => onChange({ ...b, explain })} />
        <label className="flex items-center gap-2 text-[13px] text-ink">
          <input type="checkbox" checked={b.bank === true} disabled={readOnly} onChange={(e) => onChange({ ...b, bank: e.target.checked })} className="size-4 accent-[var(--brand-primary)]" />
          {t('ls.f.bank')}
        </label>
        <label className="block">
          <span className="mb-1 block text-[12px] font-semibold text-ink">{t('ls.f.outcome')}</span>
          <select value={b.outcome ?? ''} disabled={readOnly} onChange={(e) => onChange({ ...b, outcome: e.target.value || null })} className={inputClass}>
            <option value="">—</option>
            {outcomes.map((o) => <option key={o.code} value={o.code}>{o.code} {o.statement.slice(0, 70)}</option>)}
          </select>
        </label>
      </div>
    );
    case 'try': return (
      <label className="block">
        <span className="mb-1 block text-[12px] font-semibold text-ink">{t('ls.f.simulator')}</span>
        <select value={b.activity_code} disabled={readOnly} onChange={(e) => onChange({ ...b, activity_code: e.target.value })} className={inputClass}>
          <option value="">{t('ls.f.choose')}</option>
          {scenarios.map((s) => <option key={s.code} value={s.code}>{s.code} — {s.title}</option>)}
        </select>
      </label>
    );
  }
}

const FIELDS: Record<LessonBlockType, string[]> = {
  text: ['body'], keypoints: ['items'], image: ['alt'], narration: ['script'], video: ['text'], check: ['prompt', 'options', 'hint', 'explain'], try: [],
  explainer: ['captions', 'highlights'], avatar: ['script'], cards: ['fronts', 'backs'], mistakes: ['wrongs', 'rights', 'whys'], classroom: [],
};

function TranslationEditor({ b, tr, onChange, readOnly }: { b: LessonBlock; tr: Record<string, string | string[]>; onChange: (field: string, v: string | string[]) => void; readOnly: boolean }) {
  const { t } = useI18n();
  const fields = FIELDS[b.type];
  if (fields.length === 0) return <p className="text-[13px] text-muted">{t('ls.nothingToTranslate')}</p>;
  const src = b as unknown as Record<string, string | string[]>;
  return (
    <div className="space-y-3">
      {fields.map((f) => {
        const source = src[f];
        if (source === undefined || source === '') return null; // optional field left empty in English (e.g. a check's hint)
        if (Array.isArray(source)) {
          const cur = (tr[f] as string[] | undefined) ?? [];
          return source.map((s, i) => (
            <div key={`${f}${i}`}>
              <p className="mb-1 text-[12px] text-muted">{s}</p>
              <input value={cur[i] ?? ''} readOnly={readOnly} aria-label={`${f} ${i + 1}`} onChange={(e) => { const n = [...source.map((_, j) => cur[j] ?? '')]; n[i] = e.target.value; onChange(f, n); }} className={inputClass} />
            </div>
          ));
        }
        return (
          <div key={f}>
            <p className="mb-1 text-[12px] text-muted">{source}</p>
            <textarea rows={Math.min(5, Math.ceil(source.length / 60) + 1)} value={(tr[f] as string | undefined) ?? ''} readOnly={readOnly} aria-label={f} onChange={(e) => onChange(f, e.target.value)} className={cx(inputClass, 'h-auto py-2.5')} />
          </div>
        );
      })}
    </div>
  );
}

/** SS-2: where the programme's own material teaches this lesson's outcomes (what an AI draft is given), for HQ. */
function Material({ id, t }: { id: string; t: ReturnType<typeof useI18n>['t'] }) {
  const [open, setOpen] = useState(false);
  const q = useQuery({ queryKey: ['studio-material', id], enabled: open, queryFn: () => api<{ data: { filename: string; kind: string; module: string | null; text: string }[] }>(`/platform/activities/${id}/material`) });
  const list = q.data?.data;
  return (
    <details className="rounded-2xl border border-line bg-surface" onToggle={(e) => setOpen((e.target as HTMLDetailsElement).open)}>
      <summary className="flex cursor-pointer items-center gap-2 px-4 py-3 text-[14px] font-semibold text-ink"><BookOpen className="size-4 text-brand" />{t('ls.material')}</summary>
      <div className="space-y-3 border-t border-line px-4 py-3">
        <p className="text-[12.5px] text-muted">{t('ls.materialLead')}</p>
        {!list && <Skeleton className="h-20" />}
        {list?.length === 0 && <p className="text-[13px] text-muted">{t('ls.materialNone')}</p>}
        {list?.map((e) => (
          <div key={e.filename}>
            <p className="text-[12.5px] font-semibold text-ink">{e.filename}</p>
            <p className="mt-1 max-h-60 overflow-y-auto whitespace-pre-line text-[13px] leading-relaxed text-muted">{e.text}</p>
          </div>
        ))}
      </div>
    </details>
  );
}

const SCENE_LAYOUTS: ClassroomScene['layout'][] = ['title', 'bullets', 'steps', 'mistakes', 'check'];

/** V-1: the classroom video's script, scene by scene: what the slide shows and what the presenter says. */
function ClassroomEditor({ b, onChange, readOnly, assets, video, busy, onScript, scripting, onMake }: {
  b: Extract<LessonBlock, { type: 'classroom' }>; onChange: (b: LessonBlock) => void; readOnly: boolean; assets: Record<string, ContentAssetItem>;
  video?: { status: 'making' | 'ready' | 'failed'; at: string; error?: string; cost?: number | null }; busy?: boolean; onScript?: () => void; scripting?: boolean; onMake?: (blockId: string) => void;
}) {
  const { t, locale } = useI18n();
  const set = (i: number, x: Partial<ClassroomScene>) => onChange({ ...b, scenes: b.scenes.map((s, j) => (j === i ? { ...s, ...x } : s)) });
  const words = b.scenes.reduce((n, s) => n + s.say.split(/\s+/).filter(Boolean).length, 0);
  const url = b.video_asset_id ? assets[b.video_asset_id]?.url : undefined;
  return (
    <div className="space-y-3">
      <p className="text-[13px] text-muted">{t('ls.cv.lead')}</p>
      <div className="flex flex-wrap items-end gap-3">
        <label className="block">
          <span className="mb-1 block text-[12px] font-semibold text-ink">{t('ls.f.presenter')}</span>
          <select value={b.presenter} disabled={readOnly} onChange={(e) => onChange({ ...b, presenter: e.target.value as 'thandi' | 'sipho' })} className={inputClass}>
            <option value="thandi">{t('av.name.thandi')}</option><option value="sipho">{t('av.name.sipho')}</option>
          </select>
        </label>
        {!readOnly && onScript && <Button size="sm" variant="secondary" icon={<Sparkles className="size-4" />} loading={scripting} onClick={onScript}>{t('ls.cv.write')}</Button>}
        {b.scenes.length > 0 && <span className="text-[12px] font-semibold text-muted">{t('ls.cv.size', { n: b.scenes.length, min: mins(words / 2.3) })}</span>}
      </div>
      {b.scenes.map((s, i) => (
        <details key={i} className="rounded-xl border border-line p-3" open={false}>
          <summary className="cursor-pointer text-[13px] font-semibold text-ink">{i + 1}. {s.kind === 'presenter' ? t('ls.cv.onCamera') : t('ls.cv.slide')} · {s.title}</summary>
          <div className="mt-3 space-y-2">
            <div className="grid gap-2 sm:grid-cols-2">
              <select aria-label={t('ls.cv.kind')} value={s.kind} disabled={readOnly} onChange={(e) => set(i, { kind: e.target.value as ClassroomScene['kind'] })} className={inputClass}>
                <option value="presenter">{t('ls.cv.onCamera')}</option><option value="slide">{t('ls.cv.slide')}</option>
              </select>
              <select aria-label={t('ls.cv.layout')} value={s.layout} disabled={readOnly} onChange={(e) => set(i, { layout: e.target.value as ClassroomScene['layout'] })} className={inputClass}>
                {SCENE_LAYOUTS.map((l) => <option key={l} value={l}>{t(`ls.cv.l.${l}` as MessageKey)}</option>)}
              </select>
            </div>
            <Text label={t('ls.cv.title')} value={s.title} readOnly={readOnly} onChange={(title) => set(i, { title })} />
            <Text label={t('ls.cv.points')} rows={4} value={s.points.map((p, j) => (s.details[j] ? `${p} | ${s.details[j]}` : p)).join('\n')} readOnly={readOnly}
              onChange={(v) => { const lines = v.split('\n').slice(0, 6); set(i, { points: lines.map((l) => l.split(' | ')[0] ?? ''), details: lines.map((l) => l.split(' | ')[1] ?? '') }); }} />
            <Text label={t('ls.cv.say')} rows={5} value={s.say} readOnly={readOnly} onChange={(say) => set(i, { say })} />
            {!readOnly && <Button size="sm" variant="ghost" icon={<Trash2 className="size-4" />} onClick={() => onChange({ ...b, scenes: b.scenes.filter((_, j) => j !== i) })}>{t('ls.cv.removeScene')}</Button>}
          </div>
        </details>
      ))}
      {video?.status === 'making'
        ? <p role="status" className="flex items-center gap-1.5 text-[12px] font-semibold text-brand"><Loader2 className="size-3.5 animate-spin" />{t('ls.cv.making', { since: relativeTime(video.at, locale) })}</p>
        : video?.status === 'failed'
          ? <p role="alert" className="text-[12px] font-semibold text-[#B42318]">{t('ls.avatarFailed', { reason: video.error ?? '' })}</p>
          : b.video_asset_id ? <p className="text-[12px] text-muted">{t('ls.cv.made', { min: mins(b.seconds ?? 0) })}{typeof video?.cost === 'number' ? ` ${t('ls.cv.cost', { cost: video.cost.toFixed(2) })}` : ''}</p> : null}
      {url && <video src={url} controls preload="metadata" className="aspect-video w-full max-w-2xl rounded-lg bg-black object-contain" aria-label={t('ls.type.classroom')} />}
      {!readOnly && onMake && video?.status !== 'making' && b.scenes.length > 0 && <Button size="sm" icon={<Clapperboard className="size-4" />} loading={busy} onClick={() => onMake(b.id)}>{t(b.video_asset_id ? 'ls.cv.remake' : 'ls.cv.make')}</Button>}
    </div>
  );
}

/** V-1: the check before a classroom video starts: length, HeyGen cost and the live HeyGen balance. */
function ClassroomConfirm({ activityId, blockId, onClose, onConfirm, busy }: { activityId: string; blockId: string; onClose: () => void; onConfirm: () => void; busy: boolean }) {
  const { t } = useI18n();
  // Read fresh every time the box opens: the balance may have changed since.
  const [opened] = useState(() => Date.now());
  const q = useQuery({ queryKey: ['classroom-estimate', activityId, blockId, opened], gcTime: 0, queryFn: async () => (await api<{ data: ClassroomEstimate }>(`/platform/activities/${activityId}/classroom-video?block_id=${blockId}`)).data });
  const e = q.data;
  const money = (n: number, cur = 'usd') => (cur === 'usd' ? `$${n.toFixed(2)}` : `${Math.round(n)} ${cur}`);
  return (
    <Drawer open onClose={onClose} title={t('ls.cv.confirmTitle')} subtitle={t('ls.cv.confirmLead')}
      footer={<div className="flex justify-end gap-2"><Button variant="secondary" onClick={onClose}>{t('common.cancel')}</Button><Button icon={<Clapperboard className="size-4" />} disabled={!e?.enough} loading={busy} onClick={onConfirm}>{t('ls.cv.confirm')}</Button></div>}>
      {q.isError ? <p role="alert" className="text-[14px] text-[#B42318]">{t('common.error')}</p> : !e ? <Skeleton className="h-48 rounded-xl" /> : (
        <div className="space-y-4">
          <dl className="grid grid-cols-2 gap-3">
            <div className="rounded-xl bg-surface-2 p-4"><dt className="text-[12px] font-semibold text-muted">{t('ls.cv.length')}</dt><dd className="mt-1 text-[22px] font-bold text-ink">{t('ls.cv.minutes', { min: mins(e.seconds) })}</dd>
              <dd className="text-[12px] text-muted">{t('ls.cv.split', { p: mins(e.presenter_seconds), s: mins(e.slide_seconds) })}</dd></div>
            <div className="rounded-xl bg-surface-2 p-4"><dt className="text-[12px] font-semibold text-muted">{t('ls.cv.estimate')}</dt><dd className="mt-1 text-[22px] font-bold text-ink">{money(e.cost)}</dd>
              <dd className="text-[12px] text-muted">{t('ls.cv.estimateNote')}</dd></div>
          </dl>
          <div className={cx('rounded-xl p-4 text-[14px]', e.enough ? 'bg-[#E7F6F0] text-[#0B5D47]' : 'bg-[#FDECEA] text-[#8A1C12]')} role={e.enough ? 'status' : 'alert'}>
            <p className="font-semibold">{e.balance ? t('ls.cv.balance', { amount: money(e.balance.amount, e.balance.currency) }) : t('ls.cv.noBalance')}</p>
            <p className="mt-1">{e.message ?? t('ls.cv.enough')}</p>
          </div>
        </div>
      )}
    </Drawer>
  );
}

/**
 * V-1b: the classroom video, step by step, at the top of the lesson, so nobody is lost: the script is being written,
 * then 1. script written, 2. check the scenes, 3. make the video (with the cost check), 4. ready to watch.
 */
function ClassroomGuide({ writing, b, video, assets, busy, readOnly, onShow, onMake }: {
  writing: boolean; b?: Extract<LessonBlock, { type: 'classroom' }>; video?: { status: 'making' | 'ready' | 'failed'; at: string; error?: string; cost?: number | null };
  assets: Record<string, ContentAssetItem>; busy: boolean; readOnly: boolean; onShow: () => void; onMake: () => void;
}) {
  const { t, locale } = useI18n();
  if (writing) {
    return (
      <Card role="status" className="flex items-center gap-3 border-brand/30 bg-brand/5 p-4">
        <Loader2 className="size-5 shrink-0 animate-spin text-brand" />
        <div><p className="text-[14px] font-bold text-ink">{t('ls.cv.g.writing')}</p><p className="text-[13px] text-muted">{t('ls.cv.g.writingLead')}</p></div>
      </Card>
    );
  }
  if (!b) return null;
  const words = b.scenes.reduce((n, s) => n + s.say.split(/\s+/).filter(Boolean).length, 0);
  const ready = !!b.video_asset_id && video?.status !== 'making';
  const step = video?.status === 'making' ? 3 : ready ? 4 : b.scenes.length > 0 ? 2 : 1;
  const url = b.video_asset_id ? assets[b.video_asset_id]?.url : undefined;
  const Step = ({ n, title, children }: { n: number; title: string; children?: ReactNode }) => (
    <li className={cx('flex gap-3 rounded-xl p-3', n === step ? 'bg-brand/5 ring-1 ring-brand/30' : '')}>
      <span className={cx('grid size-7 shrink-0 place-items-center rounded-full text-[13px] font-bold', n < step || (n === 4 && ready) ? 'bg-[#1E7A46] text-white' : n === step ? 'bg-brand text-white' : 'bg-surface-2 text-muted')}>
        {n < step || (n === 4 && ready) ? <CheckCircle2 className="size-4" /> : n}
      </span>
      <div className="min-w-0 flex-1"><p className={cx('text-[14px] font-semibold', n > step ? 'text-muted' : 'text-ink')}>{title}</p>{n === step || (n === 4 && ready) ? children : null}</div>
    </li>
  );
  return (
    <Card className="p-4" aria-label={t('ls.type.classroom')}>
      <p className="mb-2 flex items-center gap-2 text-[15px] font-bold text-ink"><MonitorPlay className="size-5 text-brand" />{t('ls.type.classroom')}</p>
      <ol className="space-y-1">
        <Step n={1} title={b.scenes.length ? t('ls.cv.g.s1done', { n: b.scenes.length, min: mins(words / 2.3) }) : t('ls.cv.g.s1')} />
        <Step n={2} title={t('ls.cv.g.s2')}>
          <p className="mt-1 text-[13px] text-muted">{t('ls.cv.g.s2Lead')}</p>
          <div className="mt-2 flex flex-wrap gap-2">
            <Button size="sm" variant="secondary" onClick={onShow}>{t('ls.cv.g.show')}</Button>
            {!readOnly && <Button size="sm" icon={<Clapperboard className="size-4" />} loading={busy} onClick={onMake}>{t('ls.cv.make')}</Button>}
          </div>
        </Step>
        <Step n={3} title={t('ls.cv.g.s3')}>
          {video?.status === 'making' && <p role="status" className="mt-1 flex items-center gap-1.5 text-[13px] font-semibold text-brand"><Loader2 className="size-3.5 animate-spin" />{t('ls.cv.making', { since: relativeTime(video.at, locale) })}</p>}
        </Step>
        <Step n={4} title={t('ls.cv.g.s4')}>
          {url && <video src={url} controls preload="metadata" className="mt-2 aspect-video w-full max-w-2xl rounded-lg bg-black object-contain" aria-label={t('ls.type.classroom')} />}
          {ready && <p className="mt-1 text-[12px] text-muted">{t('ls.cv.g.s4Lead')}</p>}
        </Step>
      </ol>
      {video?.status === 'failed' && <p role="alert" className="mt-2 rounded-lg bg-[#FDECEA] px-3 py-2 text-[13px] font-semibold text-[#8A1C12]">{t('ls.avatarFailed', { reason: video.error ?? '' })}</p>}
    </Card>
  );
}

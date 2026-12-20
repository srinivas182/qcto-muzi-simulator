import { useRef, useState } from 'react';
import { Link } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Copy, Link2, Loader2, Plus, Trash2, Upload } from 'lucide-react';
import { Badge, Button, Card, PageHeader, Skeleton, useToast, cx } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';

type Service = 'heygen' | 'synthesia';
type Who = 'thandi' | 'sipho';
type Side = { status: 'making' | 'ready' | 'failed' | 'upload'; url: string | null; uploaded: boolean };
type Trial = { id: string; title: string; script: string; presenter: Who; sides: Record<Service, Side>; choice: Service | null; comment: string | null };
type Topic = { title: string; script: string };
type Board = {
  trials: Trial[]; tally: Record<Service, number>; services: Record<Service, boolean>; link_expires: string | null;
  suggestions: (Topic & { presenter: Who })[];
};

const SERVICES: Service[] = ['heygen', 'synthesia'];
const NAME: Record<Service, string> = { heygen: 'HeyGen', synthesia: 'Synthesia' };
const MAX = 5;
const field = 'w-full rounded-lg border-[1.5px] border-line bg-surface px-3 py-2 text-[14px] text-ink focus:border-brand focus:outline-none';

/**
 * A3 "Presenter trial": the same lesson intros made at HeyGen and Synthesia, side by side. HQ shares a blind link
 * (video A and video B, no service names) so the prospect chooses by watching, then HQ switches to the winner.
 */
export default function PresenterTrial() {
  const { t } = useI18n();
  const q = useQuery({
    queryKey: ['presenter-trials'],
    queryFn: async () => (await api<{ data: Board }>('/platform/presenter-trials')).data,
    // While videos are being made, check every 15 seconds.
    refetchInterval: (query) => (query.state.data?.trials.some((x) => SERVICES.some((s) => x.sides[s].status === 'making')) ? 15_000 : false),
  });
  const b = q.data;
  return (
    <div className="mx-auto max-w-5xl">
      <PageHeader title={t('pt.title')} lead={t('pt.lead')} />
      {!b ? <Skeleton className="h-96 rounded-2xl" /> : (
        <>
          <Services services={b.services} />
          <Pick board={b} />
          <Compare trials={b.trials} />
          <Share board={b} />
        </>
      )}
    </div>
  );
}

function Step({ n, title, lead, children }: { n: number; title: string; lead: string; children: React.ReactNode }) {
  return (
    <Card className="mb-5 p-5 sm:p-6">
      <div className="mb-4 flex items-start gap-3">
        <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-nav text-[14px] font-bold text-white">{n}</span>
        <div><h2 className="text-[17px] font-bold text-ink">{title}</h2><p className="mt-0.5 text-[14px] text-muted">{lead}</p></div>
      </div>
      {children}
    </Card>
  );
}

function Services({ services }: { services: Record<Service, boolean> }) {
  const { t } = useI18n();
  return (
    <div className="mb-5 flex flex-wrap items-center gap-x-5 gap-y-2 text-[14px]">
      {SERVICES.map((s) => (
        <span key={s} className="inline-flex items-center gap-2 font-semibold text-ink">{NAME[s]}<Badge tone={services[s] ? 'success' : 'warning'}>{t(services[s] ? 'pt.ready' : 'pt.notReady')}</Badge></span>
      ))}
      <Link to="/hq/settings#avatar" className="text-[13px] font-semibold text-brand hover:underline">{t('pt.settings')}</Link>
      {!services.synthesia && <p className="basis-full text-[13px] text-muted">{t('pt.synNote')}</p>}
    </div>
  );
}

function Pick({ board }: { board: Board }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [chosen, setChosen] = useState<Topic[]>([]);
  const [own, setOwn] = useState<Topic>({ title: '', script: '' });
  const [presenter, setPresenter] = useState<Who>('thandi');
  const has = (x: Topic) => chosen.some((c) => c.script === x.script);
  const toggle = (x: Topic) => setChosen(has(x) ? chosen.filter((c) => c.script !== x.script) : chosen.length < MAX ? [...chosen, { title: x.title, script: x.script }] : chosen);
  const words = chosen.reduce((n, x) => n + x.script.split(/\s+/).filter(Boolean).length, 0);
  const minutes = Math.max(1, Math.ceil(words / 140));
  const make = useMutation({
    mutationFn: () => api<{ data: { trials: Trial[] } }>('/platform/presenter-trials', { method: 'POST', body: { presenter, topics: chosen } }),
    onSuccess: () => { setChosen([]); qc.invalidateQueries({ queryKey: ['presenter-trials'] }); toast(t('pt.started')); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const addOwn = () => { if (own.title.trim() && own.script.trim().length >= 20) { toggle({ title: own.title.trim(), script: own.script.trim() }); setOwn({ title: '', script: '' }); } };
  const ownTopics = chosen.filter((c) => !board.suggestions.some((s) => s.script === c.script));
  return (
    <Step n={1} title={t('pt.s1')} lead={t('pt.s1Lead', { max: MAX })}>
      <p className="mb-2 text-[13px] font-semibold text-ink">{t('pt.suggested')}</p>
      {board.suggestions.length === 0 ? <p className="mb-4 text-[14px] text-muted">{t('pt.noSuggestions')}</p> : (
        <ul className="mb-4 grid gap-2">
          {[...board.suggestions, ...ownTopics].map((x) => (
            <li key={x.script}>
              <label className={cx('flex cursor-pointer gap-3 rounded-xl border-[1.5px] p-3 transition', has(x) ? 'border-brand bg-brand-soft/40' : 'border-line hover:border-brand/40')}>
                <input type="checkbox" checked={has(x)} onChange={() => toggle(x)} className="mt-1 size-4 accent-[var(--color-brand)]" />
                <span className="min-w-0"><span className="block text-[14px] font-semibold text-ink">{x.title}</span><span className="line-clamp-2 text-[13px] text-muted">{x.script}</span></span>
              </label>
            </li>
          ))}
        </ul>
      )}
      <details className="mb-4 rounded-xl border border-line p-3">
        <summary className="cursor-pointer text-[13px] font-semibold text-ink">{t('pt.own')}</summary>
        <div className="mt-3 grid gap-2">
          <input aria-label={t('pt.topicTitle')} placeholder={t('pt.topicTitle')} maxLength={160} value={own.title} onChange={(e) => setOwn({ ...own, title: e.target.value })} className={field} />
          <textarea aria-label={t('pt.script')} placeholder={t('pt.script')} maxLength={900} rows={3} value={own.script} onChange={(e) => setOwn({ ...own, script: e.target.value })} className={field} />
          <div><Button size="sm" variant="secondary" icon={<Plus className="size-4" />} onClick={addOwn} disabled={chosen.length >= MAX}>{t('pt.add')}</Button></div>
        </div>
      </details>
      <div className="flex flex-wrap items-center gap-3">
        <label className="flex items-center gap-2 text-[14px] font-semibold text-ink">{t('pt.presenter')}
          <select value={presenter} onChange={(e) => setPresenter(e.target.value as Who)} className="h-10 rounded-lg border-[1.5px] border-line bg-surface px-3 text-[14px] font-normal text-ink focus:border-brand focus:outline-none">
            {(['thandi', 'sipho'] as const).map((p) => <option key={p} value={p}>{t(`av.name.${p}`)}</option>)}
          </select>
        </label>
        <Button onClick={() => make.mutate()} loading={make.isPending} disabled={chosen.length === 0 || !(board.services.heygen || board.services.synthesia)}>{t('pt.make', { n: chosen.length })}</Button>
        {chosen.length > 0 && <span className="text-[13px] text-muted">{t('pt.minutes', { min: minutes })}</span>}
      </div>
    </Step>
  );
}

function Compare({ trials }: { trials: Trial[] }) {
  const { t } = useI18n();
  return (
    <Step n={2} title={t('pt.s2')} lead={t('pt.s2Lead')}>
      {trials.length === 0 ? <p className="text-[14px] text-muted">{t('pt.empty')}</p> : <div className="grid gap-4">{trials.map((x) => <TrialRow key={x.id} trial={x} />)}</div>}
    </Step>
  );
}

function TrialRow({ trial }: { trial: Trial }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const done = (r: { data: { trials: Trial[] } }) => qc.setQueryData<Board>(['presenter-trials'], (b) => (b ? { ...b, trials: r.data.trials } : b));
  const onError = (e: unknown) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error');
  const upload = useMutation({
    mutationFn: ({ service, file }: { service: Service; file: File }) => { const body = new FormData(); body.append('service', service); body.append('file', file); return api<{ data: { trials: Trial[] } }>(`/platform/presenter-trials/${trial.id}/upload`, { method: 'POST', body }); },
    onSuccess: done, onError,
  });
  const remove = useMutation({ mutationFn: () => api<{ data: { trials: Trial[] } }>(`/platform/presenter-trials/${trial.id}`, { method: 'DELETE' }), onSuccess: done, onError });
  return (
    <div className="rounded-xl border border-line p-4">
      <div className="mb-3 flex flex-wrap items-start gap-2">
        <div className="min-w-0 flex-1"><p className="font-semibold text-ink">{trial.title}</p><p className="line-clamp-2 text-[13px] text-muted">{trial.script}</p></div>
        {trial.choice && <Badge tone="success"><CheckCircle2 className="size-3.5" />{t('pt.picked', { name: NAME[trial.choice] })}</Badge>}
        <Button size="sm" variant="ghost" icon={<Trash2 className="size-4" />} onClick={() => remove.mutate()} loading={remove.isPending} aria-label={t('pt.remove')} />
      </div>
      {trial.comment && <p className="mb-3 rounded-lg bg-surface-2 px-3 py-2 text-[13px] italic text-ink">“{trial.comment}”</p>}
      <div className="grid gap-4 sm:grid-cols-2">
        {SERVICES.map((s) => (
          <SideView key={s} name={NAME[s]} side={trial.sides[s]} picked={trial.choice === s} busy={upload.isPending && upload.variables?.service === s}
            onFile={(file) => upload.mutate({ service: s, file })} />
        ))}
      </div>
    </div>
  );
}

function SideView({ name, side, picked, busy, onFile }: { name: string; side: Side; picked: boolean; busy: boolean; onFile: (f: File) => void }) {
  const { t } = useI18n();
  const input = useRef<HTMLInputElement>(null);
  return (
    <div className={cx('rounded-xl border-[1.5px] p-3', picked ? 'border-[#0B7A5C]' : 'border-line')}>
      <p className="mb-2 flex items-center gap-2 text-[13px] font-semibold text-ink">{name}{side.uploaded && <Badge>{t('pt.uploaded')}</Badge>}</p>
      {side.status === 'ready' && side.url ? (
        <video src={side.url} controls preload="metadata" playsInline className="mx-auto aspect-[9/16] max-h-[380px] rounded-lg bg-black" />
      ) : (
        <div className="flex aspect-[9/16] max-h-[380px] flex-col items-center justify-center gap-3 rounded-lg bg-surface-2 p-4 text-center text-[13px] text-muted">
          {side.status === 'making' && <><Loader2 className="size-5 animate-spin" />{t('pt.making')}</>}
          {side.status === 'failed' && <span className="text-[#B42328]">{t('pt.failed')}</span>}
          {(side.status === 'upload' || side.status === 'failed') && (
            <>
              <input ref={input} type="file" accept="video/mp4" className="hidden" onChange={(e) => { const f = e.target.files?.[0]; if (f) onFile(f); e.target.value = ''; }} />
              <Button size="sm" variant="secondary" icon={<Upload className="size-4" />} loading={busy} onClick={() => input.current?.click()}>{t('pt.upload')}</Button>
            </>
          )}
        </div>
      )}
    </div>
  );
}

function Share({ board }: { board: Board }) {
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [url, setUrl] = useState<string | null>(null);
  const link = useMutation({
    mutationFn: () => api<{ data: { path: string; expires: string } }>('/platform/presenter-trials/link', { method: 'POST' }),
    onSuccess: (r) => { setUrl(`${window.location.origin}${r.data.path}`); qc.invalidateQueries({ queryKey: ['presenter-trials'] }); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const use = useMutation({
    mutationFn: (s: Service) => api('/platform/settings/avatar', { method: 'PUT', body: { provider: s } }),
    onSuccess: (_r, s) => { qc.invalidateQueries({ queryKey: ['settings-avatar'] }); toast(t('pt.using', { name: NAME[s] })); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const copy = async () => { if (!url) return; try { await navigator.clipboard.writeText(url); toast(t('pt.copied')); } catch { /* the field is selectable */ } };
  const picks = board.tally.heygen + board.tally.synthesia;
  return (
    <Step n={3} title={t('pt.s3')} lead={t('pt.s3Lead', { days: 14 })}>
      <div className="flex flex-wrap items-center gap-3">
        <Button icon={<Link2 className="size-4" />} onClick={() => link.mutate()} loading={link.isPending} disabled={board.trials.length === 0}>{t('pt.newLink')}</Button>
        {!url && board.link_expires && <span className="text-[13px] text-muted">{t('pt.expires', { date: new Date(board.link_expires).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'long' }) })}</span>}
      </div>
      {url && (
        <div className="mt-3">
          <div className="flex gap-2">
            <input readOnly value={url} onFocus={(e) => e.target.select()} className={cx(field, 'font-mono text-[13px]')} aria-label={t('pt.newLink')} />
            <Button variant="secondary" icon={<Copy className="size-4" />} onClick={copy}>{t('pt.copy')}</Button>
          </div>
          <p className="mt-1.5 text-[12px] text-muted">{t('pt.linkNote')}</p>
        </div>
      )}
      {picks > 0 && (
        <div className="mt-5 border-t border-line pt-4">
          <p className="mb-2 text-[13px] font-semibold text-ink">{t('pt.tally')}</p>
          <div className="flex flex-wrap items-center gap-3">
            {SERVICES.map((s) => (
              <div key={s} className="flex items-center gap-2">
                <span className="text-[15px] text-ink"><b className="text-[20px]">{board.tally[s]}</b> {NAME[s]}</span>
                {board.services[s] && <Button size="sm" variant={board.tally[s] >= picks / 2 ? 'primary' : 'secondary'} onClick={() => use.mutate(s)} loading={use.isPending && use.variables === s}>{t('pt.use', { name: NAME[s] })}</Button>}
              </div>
            ))}
          </div>
        </div>
      )}
    </Step>
  );
}

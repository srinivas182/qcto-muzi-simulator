import { useState, type RefObject } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, Flag, Globe, ImageIcon, MessageSquareWarning, RotateCcw, ShieldCheck } from 'lucide-react';
import type { ScenarioContent } from '@simuwork/core';
import { Badge, Button, Card, cx, useToast } from '../../components/ui';
import { api, API_BASE, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { can, useSession } from '../../lib/session';
import { snapshotIn } from '../../sim/snapshot';

/**
 * Sprint V1: subject experts validate each simulator from the gallery. They play it, report a problem at the step
 * they are on (with a picture of the 3D view if they choose), and validate it or ask for changes. MCS authors see
 * the reports and resolve them once fixed. Only an expert's own click validates: nothing is approved for them.
 */
export type ReviewStatus = 'not_reviewed' | 'in_review' | 'changes' | 'validated';
export interface SimReview { status: ReviewStatus; by: string | null; at: string | null; open: number }
/** C6a: how far an academy's website may show a simulator before enrolment (null: enrolled learners only). */
export type PreviewLevel = 'open' | 'free' | null;
interface Report { id: string; ref: string | null; body: string; author: string; at: string; resolved: boolean; resolved_by: string | null; shot: boolean }

const TONE: Record<ReviewStatus, 'neutral' | 'brand' | 'warning' | 'success'> = { not_reviewed: 'neutral', in_review: 'brand', changes: 'warning', validated: 'success' };

export function StatusBadge({ review }: { review: SimReview }) {
  const { t } = useI18n();
  return (
    <Badge tone={TONE[review.status]}>
      {review.status === 'validated' && <ShieldCheck className="size-3.5" />}
      {review.status === 'validated' && review.by ? t('svr.validatedBy', { by: review.by }) : t(`svr.s.${review.status}`)}
      {review.open > 0 && <span className="opacity-75">· {t('svr.openN', { n: review.open })}</span>}
    </Badge>
  );
}

/** One line per programme: how far the experts have got. */
export function ReviewProgress({ reviews }: { reviews: SimReview[] }) {
  const { t } = useI18n();
  if (reviews.length === 0) return null;
  const n = (s: ReviewStatus) => reviews.filter((r) => r.status === s).length;
  const done = n('validated');
  return (
    <div className="mb-3 rounded-xl border border-line bg-surface px-3.5 py-2.5">
      <div className="flex flex-wrap items-center justify-between gap-2 text-[13px]">
        <span className="font-semibold text-ink">{t('svr.progress', { done, n: reviews.length })}</span>
        <span className="text-muted">{t('svr.progressDetail', { changes: n('changes'), review: n('in_review'), none: n('not_reviewed') })}</span>
      </div>
      <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-surface-2" role="progressbar" aria-valuenow={done} aria-valuemin={0} aria-valuemax={reviews.length} aria-label={t('svr.progress', { done, n: reviews.length })}>
        <div className="h-full rounded-full bg-[#0B7A5C]" style={{ width: `${(done / reviews.length) * 100}%` }} />
      </div>
    </div>
  );
}

/** Which simulators to show in the gallery, by review status (HQ content staff only). */
export function StatusFilter({ value, onChange }: { value: ReviewStatus | null; onChange: (s: ReviewStatus | null) => void }) {
  const { t } = useI18n();
  const opts: (ReviewStatus | null)[] = [null, 'not_reviewed', 'in_review', 'changes', 'validated'];
  return (
    <div role="group" aria-label={t('svr.filter')} className="flex flex-wrap gap-2">
      {opts.map((s) => (
        <button key={s ?? 'all'} type="button" aria-pressed={value === s} onClick={() => onChange(s)}
          className={cx('rounded-full border px-3 py-1 text-[12px] font-medium', value === s ? 'border-ink bg-ink text-surface' : 'border-line bg-surface text-ink hover:border-ink')}>
          {s ? t(`svr.s.${s}`) : t('svr.anyStatus')}
        </button>
      ))}
    </div>
  );
}

/** The step a report points at, in words: "Step 3: Unplug the charger." */
const stepLabel = (content: ScenarioContent, ref: string | null, t: ReturnType<typeof useI18n>['t']) => {
  if (!ref?.startsWith('step:')) return t('svr.whole');
  const id = ref.slice(5);
  const i = content.steps.findIndex((s) => s.id === id);
  return i < 0 ? t('svr.whole') : t('svr.stepN', { n: i + 1, prompt: content.steps[i]!.prompt });
};

/** The review panel on a simulator's play page, and the "Report a problem" form used while playing. */
export function ReviewPanel({ id, content, step, root, running }: {
  id: string; content: ScenarioContent;
  /** The step the reviewer is on (while playing), or null. */
  step: string | null;
  /** Where the simulator is drawn, to take a picture of the 3D view. */
  root: RefObject<HTMLDivElement | null>;
  running: boolean;
}) {
  const { t } = useI18n();
  const toast = useToast();
  const { data: session } = useSession();
  const expert = can(session, 'content.review');
  const author = can(session, 'content.author') || can(session, 'content.publish');
  const qc = useQueryClient();
  const key = ['sim-review', id];
  const q = useQuery({ queryKey: key, queryFn: () => api<{ data: SimReview & { reports: Report[]; preview: PreviewLevel } }>(`/platform/simulators/${id}/review`) });
  const refresh = () => { void qc.invalidateQueries({ queryKey: key }); void qc.invalidateQueries({ queryKey: ['sim-gallery'] }); };
  const fail = (e: unknown) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error');

  const [form, setForm] = useState<{ step: string | null; body: string; shot: string | null; attach: boolean } | null>(null);
  const [note, setNote] = useState<string | null>(null);
  const openForm = () => {
    // Take the picture now, before the form covers anything.
    const shot = snapshotIn(root.current);
    setForm({ step: running ? step : null, body: '', shot, attach: shot !== null });
  };
  const send = useMutation({
    mutationFn: (f: NonNullable<typeof form>) => api(`/platform/simulators/${id}/reports`, { method: 'POST', body: { step: f.step, body: f.body.trim(), shot: f.attach ? f.shot : null } }),
    onSuccess: () => { setForm(null); toast(t('svr.reported')); refresh(); }, onError: fail,
  });
  const decide = useMutation({
    mutationFn: (d: { action: 'validate' } | { action: 'request-changes'; note: string }) =>
      api(`/platform/simulators/${id}/${d.action}`, { method: 'POST', body: d.action === 'validate' ? {} : { note: d.note.trim() || null } }),
    onSuccess: (_r, d) => { setNote(null); toast(t(d.action === 'validate' ? 'svr.validated' : 'svr.changesSent')); refresh(); }, onError: fail,
  });
  const level = useMutation({
    mutationFn: (to: PreviewLevel) => api(`/platform/simulators/${id}/preview`, { method: 'PUT', body: { level: to } }),
    onSuccess: () => { toast(t('svr.web.saved')); refresh(); }, onError: fail,
  });
  const resolve = useMutation({
    mutationFn: (r: Report) => api(`/platform/content-comments/${r.id}`, { method: 'PATCH', body: { resolved: !r.resolved } }),
    onSuccess: refresh, onError: fail,
  });

  const reportForm = form && (
    <form className="grid gap-2.5" onSubmit={(e) => { e.preventDefault(); if (form.body.trim().length >= 2) send.mutate(form); }}>
      <label className="grid gap-1 text-[13px] font-semibold text-ink">
        {t('svr.where')}
        <select value={form.step ?? ''} onChange={(e) => setForm({ ...form, step: e.target.value || null })}
          className="h-10 rounded-lg border-[1.5px] border-line bg-surface px-2 text-[14px] font-normal">
          <option value="">{t('svr.whole')}</option>
          {content.steps.map((s, i) => <option key={s.id} value={s.id}>{t('svr.stepN', { n: i + 1, prompt: s.prompt })}</option>)}
        </select>
      </label>
      <label className="grid gap-1 text-[13px] font-semibold text-ink">
        {t('svr.what')}
        <textarea value={form.body} onChange={(e) => setForm({ ...form, body: e.target.value })} rows={3} maxLength={2000} required autoFocus
          placeholder={t('svr.whatHint')} className="rounded-lg border-[1.5px] border-line bg-surface p-2.5 text-[14px] font-normal text-ink focus:border-brand focus:outline-none" />
      </label>
      {form.shot && (
        <label className="flex items-center gap-2.5 text-[13px] text-ink">
          <input type="checkbox" checked={form.attach} onChange={(e) => setForm({ ...form, attach: e.target.checked })} className="size-4 accent-[var(--color-brand)]" />
          <img src={form.shot} alt="" className="h-12 w-20 rounded-md object-cover" />
          {t('svr.attach')}
        </label>
      )}
      <div className="flex gap-2">
        <Button type="submit" size="sm" loading={send.isPending} disabled={form.body.trim().length < 2}>{t('svr.send')}</Button>
        <Button type="button" size="sm" variant="secondary" onClick={() => setForm(null)}>{t('common.cancel')}</Button>
      </div>
    </form>
  );

  // While playing: a slim bar above the simulator, so a problem is reported at the step it happens.
  if (running) {
    return (
      <div className="rounded-xl border border-brand/40 bg-brand-soft/50 px-3 py-2">
        {form ? reportForm : (
          <div className="flex flex-wrap items-center justify-between gap-2 text-[13px]">
            <span className="font-semibold text-ink">{t('svr.reviewing')}</span>
            <Button size="sm" variant="secondary" icon={<Flag className="size-4" />} onClick={openForm}>{t('svr.report')}</Button>
          </div>
        )}
      </div>
    );
  }

  const r = q.data?.data;
  if (!r) return null;
  const open = r.reports.filter((x) => !x.resolved);
  return (
    <Card className="space-y-4 p-5">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="flex items-center gap-2 text-[16px] font-bold text-ink"><ShieldCheck className="size-5 text-muted" />{t('svr.title')}</h2>
        <StatusBadge review={r} />
      </div>
      <p className="text-[13px] text-muted">{t(expert ? 'svr.leadExpert' : 'svr.leadAuthor')}</p>
      {form ? reportForm : <Button size="sm" variant="secondary" icon={<Flag className="size-4" />} onClick={openForm}>{t('svr.reportWhole')}</Button>}

      {r.reports.length > 0 && (
        <ul className="divide-y divide-line rounded-xl border border-line">
          {r.reports.map((x) => (
            <li key={x.id} className={cx('grid gap-1.5 p-3', x.resolved && 'opacity-60')}>
              <div className="flex flex-wrap items-center justify-between gap-2 text-[12px] text-muted">
                <span className="font-semibold text-ink">{stepLabel(content, x.ref, t)}</span>
                <span>{x.author} · {new Date(x.at).toLocaleDateString('en-ZA')}</span>
              </div>
              <p className="whitespace-pre-line text-[14px] text-ink">{x.body}</p>
              {x.shot && (
                <a href={`${API_BASE}/platform/review-shots/${x.id}`} target="_blank" rel="noreferrer" className="inline-flex w-fit items-center gap-1.5 text-[12px] font-semibold text-brand hover:underline">
                  <ImageIcon className="size-3.5" />{t('svr.picture')}
                </a>
              )}
              <div className="flex items-center gap-2">
                {x.resolved ? <Badge tone="success"><Check className="size-3.5" />{t('svr.fixed', { by: x.resolved_by ?? '' })}</Badge> : <Badge tone="warning"><MessageSquareWarning className="size-3.5" />{t('svr.open')}</Badge>}
                {(author || expert) && (
                  <button type="button" onClick={() => resolve.mutate(x)} className="text-[12px] font-semibold text-brand hover:underline">
                    {x.resolved ? t('svr.reopen') : t('svr.markFixed')}
                  </button>
                )}
              </div>
            </li>
          ))}
        </ul>
      )}

      {can(session, 'content.publish') && <WebsiteLevel value={r.preview} validated={r.status === 'validated'} busy={level.isPending} onChange={(to) => level.mutate(to)} />}

      {expert && (
        note !== null ? (
          <form className="grid gap-2" onSubmit={(e) => { e.preventDefault(); decide.mutate({ action: 'request-changes', note }); }}>
            <label className="grid gap-1 text-[13px] font-semibold text-ink">
              {t('svr.noteLabel')}
              <textarea value={note} onChange={(e) => setNote(e.target.value)} rows={2} maxLength={2000} autoFocus
                className="rounded-lg border-[1.5px] border-line bg-surface p-2.5 text-[14px] font-normal text-ink focus:border-brand focus:outline-none" />
            </label>
            <div className="flex gap-2">
              <Button type="submit" size="sm" loading={decide.isPending} disabled={open.length === 0 && note.trim() === ''}>{t('svr.sendBack')}</Button>
              <Button type="button" size="sm" variant="secondary" onClick={() => setNote(null)}>{t('common.cancel')}</Button>
            </div>
          </form>
        ) : (
          <div className="flex flex-wrap items-center gap-2 border-t border-line pt-4">
            <Button size="sm" icon={<ShieldCheck className="size-4" />} loading={decide.isPending} disabled={open.length > 0 || r.status === 'validated'}
              onClick={() => decide.mutate({ action: 'validate' })}>{t('svr.validate')}</Button>
            <Button size="sm" variant="secondary" icon={<RotateCcw className="size-4" />} onClick={() => setNote('')}>{t('svr.askChanges')}</Button>
            {open.length > 0 && <span className="text-[12px] text-muted">{t('svr.resolveFirst')}</span>}
          </div>
        )
      )}
    </Card>
  );
}

/**
 * C6a: HQ chooses whether the academies' websites offer this simulator before enrolment. Only a validated simulator
 * can be offered; each skill family allows one with no sign-up and two with free sign-up (the server says when full).
 */
function WebsiteLevel({ value, validated, busy, onChange }: { value: PreviewLevel; validated: boolean; busy: boolean; onChange: (to: PreviewLevel) => void }) {
  const { t } = useI18n();
  const options: { to: PreviewLevel; key: 'enrolled' | 'free' | 'open' }[] = [{ to: null, key: 'enrolled' }, { to: 'free', key: 'free' }, { to: 'open', key: 'open' }];
  return (
    <fieldset className="grid gap-2 border-t border-line pt-4" disabled={busy}>
      <legend className="flex items-center gap-2 text-[14px] font-bold text-ink"><Globe className="size-4 text-muted" />{t('svr.web.title')}</legend>
      <div role="radiogroup" aria-label={t('svr.web.title')} className="flex flex-wrap gap-2">
        {options.map((o) => {
          const on = value === o.to;
          const allowed = o.to === null || validated;
          return (
            <button key={o.key} type="button" role="radio" aria-checked={on} disabled={!allowed || on} onClick={() => onChange(o.to)}
              className={cx('rounded-full border px-3 py-1.5 text-[13px] font-medium', on ? 'border-brand bg-brand text-white' : 'border-line bg-surface text-ink hover:border-brand', !allowed && 'cursor-not-allowed opacity-50')}>
              {t(`svr.web.${o.key}`)}
            </button>
          );
        })}
      </div>
      <p className="text-[12px] text-muted">{t(validated ? 'svr.web.hint' : 'svr.web.notValidated')}</p>
    </fieldset>
  );
}

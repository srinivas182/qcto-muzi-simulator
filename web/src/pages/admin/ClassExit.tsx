import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Badge, Button, Card, cx, inputClass, useToast } from '../../components/ui';
import { api, ApiError, downloadFile } from '../../lib/api';
import type { MessageKey } from '@simuwork/core/locales/en';
import { VerificationCard } from '../../components/quality/VerificationCard';
import { SignatureTrailCard } from '../../components/quality/SignatureTrailCard';
import { MictPackCard } from '../../components/quality/MictPackCard';
import { MictSheetsCard } from '../../components/quality/MictSheetsCard';
import { useI18n } from '../../lib/i18n';
import { can, useSession } from '../../lib/session';

type Step = { key: string; done: boolean; done_on: string | null; reference: string | null };
type Row = { enrolment_id: string; learner: string; state: 'ready' | 'blocked' | 'exited' | 'left'; missing: string[]; steps: Step[]; termination_report: boolean | null };
type Exit = { class: string; route: 'qcto' | 'legacy' | null; ready: number; blocked: number; exited: number; left: number; learners: Row[] };
type Query = { id: string; summary: string; status: 'open' | 'closed'; due_on: string | null; late: boolean; owner: string | null; learner: string | null; closed_on: string | null; closing_note: string | null };

const tone = { ready: 'success', blocked: 'warning', exited: 'brand', left: 'neutral' } as const;
const errorOf = (e: unknown, fallback: string) => (e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : fallback);

/**
 * U7-5b: "Ready for exit" for one class. Each learner's file (what still blocks exit), the steps of the programme's
 * route in order, the exit verification application for legacy classes, and the SETA's open queries.
 */
export default function ClassExit({ cohortId, manage, bare = false }: { cohortId: string; manage: boolean; bare?: boolean }) {
  const Box = bare ? 'div' : Card;
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const { data: session } = useSession();
  const canExport = can(session, 'reports.export');
  const key = ['class-exit', cohortId];
  const q = useQuery({ queryKey: key, queryFn: async () => (await api<{ data: Exit }>(`/cohorts/${cohortId}/exit`)).data });
  const queries = useQuery({ queryKey: ['seta-queries', cohortId], queryFn: async () => (await api<{ data: Query[] }>(`/seta-queries?cohort_id=${cohortId}`)).data });
  const [form, setForm] = useState<{ id: string; key: string; done_on: string; reference: string } | null>(null);
  const [newQuery, setNewQuery] = useState({ summary: '', enrolment_id: '', due_on: '' });
  const [closing, setClosing] = useState<{ id: string; note: string } | null>(null);
  const refresh = () => { void qc.invalidateQueries({ queryKey: key }); void qc.invalidateQueries({ queryKey: ['seta-queries', cohortId] }); };
  const fail = (e: unknown) => toast(errorOf(e, t('common.error')), 'error');

  const step = useMutation({
    mutationFn: (f: NonNullable<typeof form>) => api(`/enrolments/${f.id}/exit-steps/${f.key}`, { method: 'PUT', body: { done_on: f.done_on, reference: f.reference || null } }),
    onSuccess: () => { toast(t('ext.recorded')); setForm(null); refresh(); }, onError: fail,
  });
  const verify = useMutation({
    mutationFn: async () => (await api<{ data: { id: string; number: string } }>(`/cohorts/${cohortId}/exit/verification`, { method: 'POST' })).data,
    onSuccess: (d) => void downloadFile(`/documents/${d.id}/file`, `${d.number}.pdf`), onError: fail,
  });
  const open = useMutation({
    mutationFn: () => api('/seta-queries', { method: 'POST', body: { cohort_id: cohortId, enrolment_id: newQuery.enrolment_id || null, summary: newQuery.summary, due_on: newQuery.due_on || null } }),
    onSuccess: () => { toast(t('ext.queryLogged')); setNewQuery({ summary: '', enrolment_id: '', due_on: '' }); refresh(); }, onError: fail,
  });
  const close = useMutation({
    mutationFn: (c: NonNullable<typeof closing>) => { const f = new FormData(); f.append('closing_note', c.note); return api(`/seta-queries/${c.id}/close`, { method: 'POST', body: f }); },
    onSuccess: () => { toast(t('ext.queryClosed')); setClosing(null); refresh(); }, onError: fail,
  });

  const x = q.data;
  if (!x) return null;
  const today = new Date().toISOString().slice(0, 10);
  const next = (r: Row) => r.steps.find((s) => !s.done);
  return (
    <>
    <Box className="p-5" aria-label={t('ext.title')}>
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        {!bare && <h2 className="text-[15px] font-bold text-ink">{t('ext.title')}</h2>}
        <span className="text-[13px] text-muted">{x.route ? t(`ext.route.${x.route}` as MessageKey) : t('ext.noRoute')}</span>
      </div>
      <p className="mt-1 text-[13px] text-ink">{t('ext.counts', { ready: x.ready, blocked: x.blocked, exited: x.exited })}</p>
      {manage && x.route === 'legacy' && x.ready + x.exited > 0 && (
        <Button className="mt-2" size="sm" variant="secondary" loading={verify.isPending} onClick={() => verify.mutate()}>{t('ext.verification')}</Button>
      )}

      <ul className="mt-3 divide-y divide-line text-[13px]">
        {x.learners.map((r) => {
          const n = next(r);
          return (
            <li key={r.enrolment_id} className="py-2" aria-label={r.learner}>
              <div className="flex flex-wrap items-center gap-2">
                <span className="font-semibold text-ink">{r.learner}</span>
                <Badge tone={tone[r.state]}>{t(`ext.state.${r.state}` as MessageKey)}</Badge>
                {r.state === 'left' && r.termination_report === false && <span className="text-[#8A5A00]">{t('ext.needsTermination')}</span>}
                {manage && r.state === 'ready' && n && n.key !== 'sor' && (
                  <Button size="sm" variant="ghost" className="ml-auto" onClick={() => setForm({ id: r.enrolment_id, key: n.key, done_on: today, reference: '' })}>{t('ext.record', { step: t(`ext.step.${n.key}` as MessageKey) })}</Button>
                )}
                {r.state === 'ready' && n?.key === 'sor' && <span className="ml-auto text-muted">{t('ext.issueSor')}</span>}
              </div>
              {r.missing.length > 0 && <p className="mt-1 text-[#8A5A00]">{t('ext.missing', { list: r.missing.map((m) => t(`ext.item.${m}` as MessageKey)).join(', ') })}</p>}
              {r.steps.length > 0 && r.state !== 'left' && (
                <ol className="mt-1 flex flex-wrap gap-1.5">
                  {r.steps.map((s) => <li key={s.key} className={cx('rounded-full px-2 py-0.5 text-[12px]', s.done ? 'bg-[#E6F4F0] text-[#0E7C66]' : 'bg-surface-2 text-muted')}>{t(`ext.step.${s.key}` as MessageKey)}{s.done_on ? ` · ${s.done_on}` : ''}</li>)}
                </ol>
              )}
              {form?.id === r.enrolment_id && (
                <div className="mt-2 flex flex-wrap items-end gap-2">
                  <label className="text-[12px] font-semibold text-ink">{t('ext.date')}<input type="date" max={today} className={cx(inputClass, 'mt-1 h-9 w-40')} value={form.done_on} onChange={(e) => setForm({ ...form, done_on: e.target.value })} /></label>
                  <label className="text-[12px] font-semibold text-ink">{t('ext.reference')}<input className={cx(inputClass, 'mt-1 h-9 w-48')} maxLength={120} value={form.reference} onChange={(e) => setForm({ ...form, reference: e.target.value })} /></label>
                  <Button size="sm" loading={step.isPending} onClick={() => step.mutate(form)}>{t('ext.save')}</Button>
                </div>
              )}
            </li>
          );
        })}
      </ul>

      <h3 className="mt-4 text-[14px] font-bold text-ink">{t('ext.queries')}</h3>
      <ul className="mt-1 divide-y divide-line text-[13px]">
        {(queries.data ?? []).length === 0 && <li className="py-2 text-muted">{t('ext.noQueries')}</li>}
        {(queries.data ?? []).map((qq) => (
          <li key={qq.id} className="py-2" aria-label={qq.summary}>
            <div className="flex flex-wrap items-center gap-2">
              <Badge tone={qq.status === 'closed' ? 'success' : qq.late ? 'danger' : 'warning'}>{t(qq.status === 'closed' ? 'ext.closed' : qq.late ? 'ext.late' : 'ext.open')}</Badge>
              <span className="text-ink">{qq.summary}</span>
              {qq.learner && <span className="text-muted">· {qq.learner}</span>}
              {qq.due_on && qq.status === 'open' && <span className="text-muted">· {t('ext.due', { date: qq.due_on })}</span>}
              {manage && qq.status === 'open' && <Button size="sm" variant="ghost" className="ml-auto" onClick={() => setClosing({ id: qq.id, note: '' })}>{t('ext.close')}</Button>}
            </div>
            {qq.closing_note && <p className="mt-1 text-muted">{qq.closing_note}</p>}
            {closing?.id === qq.id && (
              <div className="mt-2 flex flex-wrap items-end gap-2">
                <label className="flex-1 text-[12px] font-semibold text-ink">{t('ext.whatWasDone')}<input className={cx(inputClass, 'mt-1 h-9')} maxLength={1000} value={closing.note} onChange={(e) => setClosing({ ...closing, note: e.target.value })} /></label>
                <Button size="sm" disabled={closing.note.trim().length < 5} loading={close.isPending} onClick={() => close.mutate(closing)}>{t('ext.close')}</Button>
              </div>
            )}
          </li>
        ))}
      </ul>
      {manage && (
        <div className="mt-3 grid gap-2 sm:grid-cols-[1fr_12rem_10rem_auto]">
          <label className="text-[12px] font-semibold text-ink">{t('ext.querySummary')}<input className={cx(inputClass, 'mt-1 h-9')} maxLength={1000} value={newQuery.summary} onChange={(e) => setNewQuery({ ...newQuery, summary: e.target.value })} /></label>
          <label className="text-[12px] font-semibold text-ink">{t('ext.queryLearner')}
            <select className={cx(inputClass, 'mt-1 h-9')} value={newQuery.enrolment_id} onChange={(e) => setNewQuery({ ...newQuery, enrolment_id: e.target.value })}>
              <option value="">{t('ext.wholeClass')}</option>{x.learners.map((r) => <option key={r.enrolment_id} value={r.enrolment_id}>{r.learner}</option>)}
            </select></label>
          <label className="text-[12px] font-semibold text-ink">{t('ext.dueOn')}<input type="date" className={cx(inputClass, 'mt-1 h-9')} value={newQuery.due_on} onChange={(e) => setNewQuery({ ...newQuery, due_on: e.target.value })} /></label>
          <div className="flex items-end"><Button size="sm" disabled={newQuery.summary.trim().length < 5} loading={open.isPending} onClick={() => open.mutate()}>{t('ext.logQuery')}</Button></div>
        </div>
      )}
    </Box>
    <VerificationCard cohortId={cohortId} manage={manage} />
    <SignatureTrailCard cohortId={cohortId} manage={manage} />
    {canExport && <MictPackCard cohortId={cohortId} />}
    {canExport && <MictSheetsCard cohortId={cohortId} />}
    </>
  );
}

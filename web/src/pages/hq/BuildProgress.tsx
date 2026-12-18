import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Pause, Play, Square } from 'lucide-react';
import { Button, useToast, cx } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type ItemState = { outcome: string; kind: string; status: 'queued' | 'working' | 'done' | 'failed' | 'skipped'; code: string | null; attempts?: number; reason?: string | null };
export type BuildState = {
  status: 'running' | 'paused' | 'stopped' | 'done' | 'partial'; total: number; done: number; failed: number; items: ItemState[];
  at: string; by: string; spent?: number; estimate?: number; reason?: string | null;
};

/**
 * U6-0: a programme build as HQ watches it. "n of N items", what it has spent so far against its estimate, the last
 * problem (in words HQ can act on), and Pause, Resume and Stop. Shown on the Launch card, Build a programme and the
 * Generate panel; all three read the same query, so they always agree.
 */
export function BuildProgress({ code, canControl }: { code: string; canControl: boolean }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({
    queryKey: ['build', code],
    queryFn: async () => (await api<{ data: { progress: BuildState | null } }>(`/platform/programmes/${code}/build`)).data,
    refetchInterval: (query) => (query.state.data?.progress?.status === 'running' ? 5000 : false),
  });
  const act = useMutation({
    mutationFn: (action: 'pause' | 'resume' | 'stop') => api(`/platform/programmes/${code}/build/${action}`, { method: 'POST' }),
    onSuccess: () => { void qc.invalidateQueries({ queryKey: ['build', code] }); void qc.invalidateQueries({ queryKey: ['hq-readiness'] }); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const p = q.data?.progress;
  if (!p) return null;
  const made = p.done + p.failed;
  const retry = p.items.filter((i) => i.status === 'queued' && (i.attempts ?? 0) > 0).length;
  const problem = p.reason ?? [...p.items].reverse().find((i) => i.reason)?.reason ?? null;
  const live = p.status === 'running' || p.status === 'paused';
  const label = { running: t('bd.running'), paused: t('bq.paused'), stopped: t('bq.stopped'), done: t('bd.finished'), partial: t('bd.partial', { n: p.failed }) }[p.status];

  return (
    <div className="mt-3 rounded-xl border border-line p-3" aria-live="polite">
      <div className="flex flex-wrap items-center justify-between gap-2 text-[13px]">
        <span className={cx('font-semibold', p.status === 'paused' ? 'text-[#9A5B00] dark:text-[#F5C26B]' : 'text-ink')}>{label}</span>
        <span className="text-muted">
          {t('bd.progress', { done: made, total: p.total })}
          {p.spent !== undefined && ` · ${t('bq.spent', { zar: p.spent.toFixed(2), est: (p.estimate ?? 0).toFixed(2) })}`}
        </span>
      </div>
      <div className="mt-1.5 h-2 overflow-hidden rounded-full bg-surface-2" role="progressbar" aria-valuemin={0} aria-valuemax={p.total} aria-valuenow={made}>
        <div className={cx('h-full rounded-full transition-[width]', p.status === 'paused' ? 'bg-[#C98A1B]' : 'bg-brand')} style={{ width: `${Math.round((made / Math.max(1, p.total)) * 100)}%` }} />
      </div>
      {(problem || retry > 0) && (
        <p className="mt-2 text-[12px] text-muted">
          {problem && <>{t('bq.lastProblem', { reason: problem })} </>}
          {retry > 0 && t('bq.retrying', { n: retry })}
        </p>
      )}
      {canControl && live && (
        <div className="mt-2.5 flex flex-wrap gap-2">
          {p.status === 'running'
            ? <Button variant="secondary" size="sm" icon={<Pause className="size-4" />} loading={act.isPending && act.variables === 'pause'} onClick={() => act.mutate('pause')}>{t('bq.pause')}</Button>
            : <Button size="sm" icon={<Play className="size-4" />} loading={act.isPending && act.variables === 'resume'} onClick={() => act.mutate('resume')}>{t('bq.resume')}</Button>}
          <Button variant="ghost" size="sm" icon={<Square className="size-4" />} loading={act.isPending && act.variables === 'stop'}
            onClick={() => { if (window.confirm(t('bq.stopConfirm', { n: p.total - made }))) act.mutate('stop'); }}>{t('bq.stop')}</Button>
        </div>
      )}
    </div>
  );
}

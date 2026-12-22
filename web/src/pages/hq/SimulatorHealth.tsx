import { useState } from 'react';
import { Link } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { BookOpenText, CircleCheck, Flag, Lock, LockOpen, PencilLine, PlayCircle, TriangleAlert } from 'lucide-react';
import type { ScenarioContent } from '@simuwork/core';
import { Badge, Button, Card, PageHeader, Skeleton, Switch, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { can, useSession } from '../../lib/session';

type Sim = { id: string; code: string; title: string; content: ScenarioContent; version: number; edited: boolean; reports: number; /** SL-4 */ reading?: string[] };
type Health = { locked: boolean; programmes: { code: string; title: string; simulators: Sim[] }[] };
type Problem = { variant: string | null; step: string; problem: string };
type Result = { checked: number; bad: Record<string, Problem[]> };

/**
 * SC-1 (Srini, 21 Dec 2026: "can HQ run test and also learner can report simulator issue, which we capture and fix"):
 * every live simulator of every programme in one place. "Check all simulators" plays each one as learners get it
 * (every cause, the right move at every step) and lists any step a learner could not do; learners' open reports
 * and simulators changed in HQ show beside them; and the lock keeps simulators exactly as MCS built them.
 */
export default function SimulatorHealth() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const { data: session } = useSession();
  const q = useQuery({ queryKey: ['simulator-health'], queryFn: () => api<{ data: Health }>('/platform/simulator-health') });
  const [busy, setBusy] = useState(false);
  const [out, setOut] = useState<Result | null>(null);
  const lock = useMutation({
    mutationFn: (editing: boolean) => api<{ data: { locked: boolean } }>('/platform/simulator-health/editing', { method: 'PUT', body: { editing } }),
    onSuccess: (r) => { toast(t(r.data.locked ? 'shl.lockedNow' : 'shl.unlockedNow')); void qc.invalidateQueries({ queryKey: ['simulator-health'] }); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const data = q.data?.data;
  const all = data?.programmes.flatMap((p) => p.simulators) ?? [];
  const run = async () => {
    setBusy(true);
    try {
      // Fresh copies: what learners get right now.
      const [{ auditScenario }, fresh] = await Promise.all([import('../../sim/audit'), qc.fetchQuery({ queryKey: ['simulator-health'], queryFn: () => api<{ data: Health }>('/platform/simulator-health'), staleTime: 0 })]);
      const bad: Result['bad'] = {};
      const sims = fresh.data.programmes.flatMap((p) => p.simulators);
      for (const s of sims) {
        if (!Array.isArray((s.content as { steps?: unknown }).steps)) continue;
        let problems: Problem[];
        try { problems = auditScenario(s.content); } catch (e) { problems = [{ variant: null, step: '-', problem: `the simulator could not start (${(e as Error).message})` }]; }
        if (problems.length > 0) bad[s.id] = problems;
      }
      setOut({ checked: sims.length, bad });
    } finally { setBusy(false); }
  };
  const manager = can(session, 'settings.manage');
  const reports = all.reduce((n, s) => n + s.reports, 0);
  const edited = all.filter((s) => s.edited).length;
  const badCount = out ? Object.keys(out.bad).length : 0;
  const hard = all.filter((s) => (s.reading?.length ?? 0) > 0).length;

  return (
    <div className="sw-in">
      <PageHeader title={t('shl.title')} lead={t('shl.lead')} />
      {!data ? <Skeleton className="h-64 rounded-2xl" /> : (
        <div className="space-y-4">
          <Card className="flex flex-wrap items-center gap-4 p-5">
            {data.locked ? <Lock className="size-6 shrink-0 text-[#0B7A5C]" aria-hidden /> : <LockOpen className="size-6 shrink-0 text-[#B45309]" aria-hidden />}
            <div className="min-w-0 flex-1">
              <h2 className="text-[15px] font-bold text-ink">{t(data.locked ? 'shl.locked' : 'shl.unlocked')}</h2>
              <p className="text-[13px] text-muted">{t(data.locked ? 'shl.lockedBody' : 'shl.unlockedBody')}</p>
            </div>
            {manager && <Switch checked={!data.locked} disabled={lock.isPending} label={t('shl.allowEditing')} onChange={(on) => lock.mutate(on)} />}
          </Card>

          <Card className="p-5">
            <div className="flex flex-wrap items-start gap-3">
              <div className="min-w-0 flex-1">
                <h2 className="text-[15px] font-bold text-ink">{t('shl.checkTitle')}</h2>
                <p className="text-[13px] text-muted">{t('shl.checkLead', { n: all.length })}</p>
              </div>
              <Button icon={<PlayCircle className="size-4" />} loading={busy} onClick={() => void run()}>{t('shl.run')}</Button>
            </div>
            {out && (badCount === 0
              ? <p role="status" className="mt-3 flex items-center gap-2 rounded-xl bg-[#E8F7EF] px-3 py-2 text-[14px] font-semibold text-[#0E7C66]"><CircleCheck className="size-4" />{t('chk.allGood', { n: out.checked })}</p>
              : <p role="status" className="mt-3 flex items-center gap-2 rounded-xl bg-[#FFE8EC] px-3 py-2 text-[14px] font-semibold text-[#B42318]"><TriangleAlert className="size-4" />{t('chk.someBad', { bad: badCount, n: out.checked })}</p>)}
            <div className="mt-3 flex flex-wrap gap-2 text-[13px]">
              <Link to="/hq/feedback"><Badge tone={reports > 0 ? 'danger' : 'neutral'}><Flag className="size-3" />{t('shl.reportsN', { n: reports })}</Badge></Link>
              {edited > 0 && <Badge tone="warning"><PencilLine className="size-3" />{t('shl.editedN', { n: edited })}</Badge>}
              {/* SL-4: hard to read, or an action that does not fit its screen (picking up a note box). */}
              <Badge tone={hard > 0 ? 'warning' : 'success'}><BookOpenText className="size-3" />{t('shl.hardN', { n: hard })}</Badge>
            </div>
          </Card>

          {data.programmes.map((p) => {
            const rows = p.simulators.filter((s) => (out?.bad[s.id]?.length ?? 0) > 0 || s.reports > 0 || s.edited || (s.reading?.length ?? 0) > 0);
            const pBad = p.simulators.filter((s) => out?.bad[s.id]).length;
            return (
              <Card key={p.code} className="p-5" role="region" aria-label={p.title}>
                <div className="flex flex-wrap items-center gap-2">
                  <h2 className="min-w-0 flex-1 text-[15px] font-bold text-ink">{p.title}</h2>
                  <span className="text-[13px] text-muted">{t('shl.simsN', { n: p.simulators.length })}</span>
                  {p.simulators[0] && <Link to={`/hq/simulators/health/${p.simulators[0].id}`} className="text-[13px] font-semibold text-brand hover:underline">{t('shl.playAll')}</Link>}
                  {out && (pBad === 0 ? <Badge tone="success"><CircleCheck className="size-3" />{t('shl.allPass')}</Badge> : <Badge tone="danger"><TriangleAlert className="size-3" />{t('shl.badN', { n: pBad })}</Badge>)}
                </div>
                {rows.length > 0 && (
                  <ul className="mt-3 space-y-2">
                    {rows.map((s) => (
                      <li key={s.id} className="rounded-xl border border-line p-3">
                        <div className="flex flex-wrap items-center gap-2">
                          <Link to={`/hq/programmes/${p.code}/scenarios/${s.id}`} className="min-w-0 flex-1 font-semibold text-brand hover:underline">{s.code} · {s.title}</Link>
                          <span className="text-[12px] text-muted">v{s.version}</span>
                          <Link to={`/hq/simulators/health/${s.id}`} className="text-[13px] font-semibold text-brand hover:underline">{t('shl.play')}</Link>
                          {s.reports > 0 && <Link to="/hq/feedback"><Badge tone="danger"><Flag className="size-3" />{t('shl.reportsN', { n: s.reports })}</Badge></Link>}
                          {s.edited && <Badge tone="warning"><PencilLine className="size-3" />{t('shl.edited')}</Badge>}
                        </div>
                        {(s.reading?.length ?? 0) > 0 && (
                          <div className="mt-1 rounded-lg bg-[#FFF8EB] px-2.5 py-1.5 text-[13px] text-[#7A4B00]">
                            <p className="font-semibold">{t('shl.hard')}</p>
                            <ul className="mt-0.5 space-y-0.5">{s.reading!.map((x, i) => <li key={i}>{x}</li>)}</ul>
                          </div>
                        )}
                        {out?.bad[s.id] && <ul className="mt-1 space-y-0.5 text-[13px] text-ink">{out.bad[s.id]!.map((x, i) => <li key={i}>{t('chk.step', { step: x.step, variant: x.variant ?? '-' })}: {x.problem}</li>)}</ul>}
                      </li>
                    ))}
                  </ul>
                )}
              </Card>
            );
          })}
        </div>
      )}
    </div>
  );
}

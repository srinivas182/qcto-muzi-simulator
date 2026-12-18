import { lazy, Suspense, useEffect, useState } from 'react';
import { Link, useParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, ArrowLeft, Check, Plus, Trash2 } from 'lucide-react';
import { Badge, Button, Card, inputClass, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { can, useSession } from '../../lib/session';
import { useFlagText } from './Projects';
import type { Project, Tranche } from './projectTypes';

const ProjectCompanies = lazy(() => import('./ProjectCompanies'));
const InterviewBoard = lazy(() => import('./InterviewBoard'));
const ProjectContracts = lazy(() => import('./ProjectContracts'));
const StipendProofs = lazy(() => import('./StipendProofs'));
const ProjectReports = lazy(() => import('./ProjectReports'));

const EVIDENCE = ['agreements', 'registration', 'registers', 'stipend_proof', 'progress_report', 'results', 'exit_verification'];
type Row = { id?: string; name: string; amount: string; due_on: string; evidence: string[]; evidence_done: string[]; status: Tranche['status'] };

/**
 * One SETA project (U7-2a): what needs attention, the SETA's dates (tick when done), the tranches with their
 * evidence (counted from the records where possible, ticked by hand otherwise), and the classes in it.
 */
export default function ProjectDetail() {
  const { id = '' } = useParams();
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const { data: session } = useSession();
  const manage = can(session, 'projects.manage');
  const flagText = useFlagText();
  const key = ['project', id];
  const q = useQuery({ queryKey: key, queryFn: async () => (await api<{ data: Project }>(`/projects/${id}`)).data });
  const done = () => { toast(t('pj.saved')); void qc.invalidateQueries({ queryKey: key }); void qc.invalidateQueries({ queryKey: ['projects'] }); };
  const fail = (e: unknown) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error');
  const patch = useMutation({ mutationFn: (body: Record<string, unknown>) => api(`/projects/${id}`, { method: 'PATCH', body }), onSuccess: done, onError: fail });
  const assign = useMutation({ mutationFn: ({ cohort, project }: { cohort: string; project: string | null }) => api(`/cohorts/${cohort}/project`, { method: 'PUT', body: { project_id: project } }), onSuccess: done, onError: fail });
  const p = q.data;
  if (!p) return <Skeleton className="h-96 rounded-2xl" />;
  return (
    <div className="sw-in space-y-5">
      <Link to="/admin/projects" className="inline-flex items-center gap-1 text-[13px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('pj.title')}</Link>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-[26px] font-bold tracking-tight text-ink">{p.name}</h1>
          <p className="text-[14px] text-muted">{p.funding_seta}{p.contract_number ? ` · ${p.contract_number}` : ''} · {t(`pj.type.${p.type}`)} · {p.starts_on} – {p.ends_on}</p>
          <p className="text-[14px] text-muted">{p.programmes.map((x) => x.title).join(', ')}</p>
        </div>
        {manage && <Button variant="secondary" onClick={() => patch.mutate({ status: p.status === 'active' ? 'closed' : 'active' })}>{t(p.status === 'active' ? 'pj.close' : 'pj.reopen')}</Button>}
      </div>

      <Card className="p-4" aria-label={t('pj.attention')}>
        <p className="text-[15px] font-bold text-ink">{t('pj.ofTarget', { n: p.enrolled, target: p.intake_target })} · {p.centres.map((c) => `${c.name}: ${c.enrolled}`).join(' · ')}</p>
        {p.flags.length === 0 ? <p className="mt-1 text-[13px] text-[#0B7A5C]">{t('pj.onTrack')}</p> : (
          <ul className="mt-2 space-y-1 text-[13px]">{p.flags.map((f, i) => <li key={i} className="flex items-start gap-1.5 text-[#8A5A00]"><AlertTriangle className="mt-0.5 size-3.5 shrink-0" />{flagText(f)}</li>)}</ul>
        )}
      </Card>

      <Card className="p-4" aria-label={t('pj.dates')}>
        <h2 className="text-[15px] font-bold text-ink">{t('pj.dates')}</h2>
        <ul className="mt-2 divide-y divide-line text-[13px]">
          {p.sla.map((s) => (
            <li key={s.key} className="flex items-center justify-between gap-2 py-2">
              <span><span className="font-semibold text-ink">{s.label}</span> · {s.due_on}</span>
              {s.done_on ? <Badge tone="success"><Check className="size-3" />{t('pj.doneOn', { date: s.done_on })}</Badge>
                : manage ? <Button size="sm" variant="ghost" onClick={() => patch.mutate({ sla: p.sla.map((x) => (x.key === s.key ? { ...x, done_on: new Date().toISOString().slice(0, 10) } : x)) })}>{t('pj.markDone')}</Button> : <Badge>{t('pj.open')}</Badge>}
            </li>
          ))}
        </ul>
      </Card>

      <Tranches project={p} manage={manage} onSaved={done} onError={fail} />
      {manage && <Suspense fallback={null}><ProjectReports project={p} /></Suspense>}

      {manage && <Suspense fallback={null}><ProjectCompanies projectId={p.id} endsOn={p.ends_on} /></Suspense>}
      {manage && <Suspense fallback={null}><InterviewBoard projectId={p.id} company={false} /></Suspense>}
      {manage && <Suspense fallback={null}><ProjectContracts projectId={p.id} /></Suspense>}
      {can(session, 'stipends.manage') && <Suspense fallback={null}><StipendProofs projectId={p.id} company={false} /></Suspense>}

      <Card className="p-4" aria-label={t('pj.classes')}>
        <h2 className="text-[15px] font-bold text-ink">{t('pj.classes')}</h2>
        <p className="text-[13px] text-muted">{t('pj.classesHint')}</p>
        <ul className="mt-2 divide-y divide-line text-[13px]">
          {(p.available_classes ?? []).map((c) => (
            <li key={c.id} className="flex items-center justify-between gap-2 py-2">
              <span><span className="font-semibold text-ink">{c.name}</span> · {c.centre}</span>
              {manage && <Button size="sm" variant={c.in_project ? 'ghost' : 'secondary'} onClick={() => assign.mutate({ cohort: c.id, project: c.in_project ? null : p.id })}>{t(c.in_project ? 'pj.removeClass' : 'pj.addClass')}</Button>}
              {!manage && c.in_project && <Badge tone="success">{t('pj.inProject')}</Badge>}
            </li>
          ))}
          {(p.available_classes ?? []).length === 0 && <li className="py-2 text-muted">{t('pj.noClasses')}</li>}
        </ul>
      </Card>
    </div>
  );
}

function Tranches({ project, manage, onSaved, onError }: { project: Project; manage: boolean; onSaved: () => void; onError: (e: unknown) => void }) {
  const { t } = useI18n();
  const toRows = (p: Project): Row[] => p.tranches.map((x) => ({ id: x.id, name: x.name, amount: x.amount?.toString() ?? '', due_on: x.due_on ?? '', evidence: x.evidence.map((e) => e.key), evidence_done: x.evidence.filter((e) => !e.counted && e.done).map((e) => e.key), status: x.status }));
  const [rows, setRows] = useState<Row[]>(toRows(project));
  useEffect(() => setRows(toRows(project)), [project]);
  const save = useMutation({
    mutationFn: () => api(`/projects/${project.id}/tranches`, { method: 'PUT', body: { tranches: rows.map((r) => ({ ...r, amount: r.amount ? Number(r.amount) : null, due_on: r.due_on || null })) } }),
    onSuccess: onSaved, onError,
  });
  const set = (i: number, patch: Partial<Row>) => setRows((all) => all.map((r, j) => (j === i ? { ...r, ...patch } : r)));
  const evidence = (i: number, key: string) => project.tranches[i]?.evidence.find((e) => e.key === key);
  return (
    <Card className="p-4" aria-label={t('pj.tranches')}>
      <h2 className="text-[15px] font-bold text-ink">{t('pj.tranches')}</h2>
      <p className="text-[13px] text-muted">{t('pj.tranchesHint')}</p>
      <ol className="mt-3 space-y-3">
        {rows.map((r, i) => (
          <li key={r.id ?? `new-${i}`} className="rounded-xl border border-line p-3 text-[13px]" aria-label={r.name || t('pj.newTranche')}>
            <div className="flex flex-wrap items-center gap-2">
              <input aria-label={t('pj.trancheName')} className={`${inputClass} min-w-[14rem] flex-1`} disabled={!manage} value={r.name} onChange={(e) => set(i, { name: e.target.value })} />
              <input aria-label={t('pj.amount')} className={`${inputClass} w-32`} type="number" min={0} placeholder="R" disabled={!manage} value={r.amount} onChange={(e) => set(i, { amount: e.target.value })} />
              <input aria-label={t('pj.due')} className={`${inputClass} w-40`} type="date" disabled={!manage} value={r.due_on} onChange={(e) => set(i, { due_on: e.target.value })} />
              <select aria-label={t('pj.status')} className={`${inputClass} w-32`} disabled={!manage} value={r.status} onChange={(e) => set(i, { status: e.target.value as Row['status'] })}>
                {(['open', 'claimed', 'paid'] as const).map((s) => <option key={s} value={s}>{t(`pj.st.${s}`)}</option>)}
              </select>
              {manage && r.status === 'open' && <Button size="sm" variant="ghost" aria-label={t('pj.removeTranche')} icon={<Trash2 className="size-4" />} onClick={() => setRows((all) => all.filter((_, j) => j !== i))} />}
            </div>
            <ul className="mt-2 flex flex-wrap gap-2">
              {EVIDENCE.map((k) => {
                const on = r.evidence.includes(k);
                const ev = evidence(i, k);
                return (
                  <li key={k} className={on ? 'rounded-lg bg-surface-2 px-2 py-1' : 'rounded-lg px-2 py-1 text-muted'}>
                    <label className="inline-flex items-center gap-1.5">
                      <input type="checkbox" disabled={!manage} checked={on} onChange={() => set(i, { evidence: on ? r.evidence.filter((x) => x !== k) : [...r.evidence, k] })} />{t(`pj.ev.${k}` as 'pj.ev.results')}
                    </label>
                    {on && ev?.counted && <span className="ml-1.5 font-semibold">{ev.count}/{ev.of}</span>}
                    {on && !ev?.counted && (
                      <label className="ml-1.5 inline-flex items-center gap-1"><input type="checkbox" disabled={!manage} checked={r.evidence_done.includes(k)} onChange={() => set(i, { evidence_done: r.evidence_done.includes(k) ? r.evidence_done.filter((x) => x !== k) : [...r.evidence_done, k] })} />{t('pj.ready')}</label>
                    )}
                  </li>
                );
              })}
            </ul>
          </li>
        ))}
      </ol>
      {manage && (
        <div className="mt-3 flex gap-2">
          <Button variant="ghost" icon={<Plus className="size-4" />} onClick={() => setRows([...rows, { name: '', amount: '', due_on: '', evidence: [], evidence_done: [], status: 'open' }])}>{t('pj.addTranche')}</Button>
          <Button onClick={() => save.mutate()} disabled={save.isPending}>{t('pj.saveTranches')}</Button>
        </div>
      )}
    </Card>
  );
}

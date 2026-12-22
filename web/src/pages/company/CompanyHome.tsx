import { lazy, Suspense, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, Briefcase } from 'lucide-react';
import { Badge, Button, Card, EmptyState, Field, PageHeader, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { PhoneInput } from '../../components/PhoneInput';

const InterviewBoard = lazy(() => import('../admin/InterviewBoard'));
const StipendProofs = lazy(() => import('../admin/StipendProofs'));

type Item = { project_id: string; project: string; company: string; ends_on: string; learners: number };
type Learner = { enrolment_id: string; name: string; class: string; centre: string; status: string; placement: { site: string | null; mentor_name: string; mentor_phone: string; starts_on: string; mentor_over: boolean } | null };
type Portal = { access: { ends_on: string; days_left: number }; company: { name: string }; project: { id: string; name: string; funding_seta: string; mentor_ratio: number }; learners: Learner[] };

/**
 * U7-2b: a contracting company's back office (phone friendly): its learners on each SETA project it can see, and
 * placing each with a site and mentor. Access ends on the date the training provider set.
 */
export default function CompanyHome() {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['company'], queryFn: async () => (await api<{ data: Item[] }>('/company')).data, retry: false });
  const [picked, setPicked] = useState<string | null>(null);
  const items = q.data ?? [];
  const current = picked ?? items[0]?.project_id ?? null;
  return (
    <div className="sw-in space-y-4">
      <PageHeader title={t('cmp.portal')} lead={t('cmp.portalLead')} />
      {q.isError ? <Card className="p-5 text-[14px] text-ink" role="alert">{q.error instanceof ApiError ? q.error.message : t('common.error')}</Card>
        : q.isPending ? <Skeleton className="h-48 rounded-2xl" />
          : items.length === 0 ? <Card><EmptyState icon={<Briefcase className="size-6" />} title={t('cmp.none')} /></Card> : (
            <>
              {items.length > 1 && (
                <div className="flex flex-wrap gap-2">{items.map((i) => <Button key={i.project_id} size="sm" variant={i.project_id === current ? 'primary' : 'secondary'} onClick={() => setPicked(i.project_id)}>{i.project}</Button>)}</div>
              )}
              {current && <ProjectLearners id={current} />}
              {current && <Suspense fallback={null}><InterviewBoard projectId={current} company /></Suspense>}
              {current && <Suspense fallback={null}><StipendProofs projectId={current} company /></Suspense>}
            </>
          )}
    </div>
  );
}

function ProjectLearners({ id }: { id: string }) {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['company', id], queryFn: async () => (await api<{ data: Portal }>(`/company/projects/${id}`)).data });
  const p = q.data;
  if (!p) return <Skeleton className="h-48 rounded-2xl" />;
  return (
    <Card className="p-4" aria-label={p.project.name}>
      <p className="text-[16px] font-bold text-ink">{p.company.name} · {p.project.name}</p>
      <p className="text-[13px] text-muted">{p.project.funding_seta} · {t('cmp.accessLeft', { date: p.access.ends_on, n: p.access.days_left })}</p>
      <ul className="mt-3 space-y-3">{p.learners.map((l) => <LearnerRow key={l.enrolment_id} projectId={id} l={l} />)}</ul>
      {p.learners.length === 0 && <p className="mt-3 text-[13px] text-muted">{t('cmp.noLearners')}</p>}
    </Card>
  );
}

function LearnerRow({ projectId, l }: { projectId: string; l: Learner }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const [f, setF] = useState({ site: l.placement?.site ?? '', mentor_name: l.placement?.mentor_name ?? '', mentor_phone: l.placement?.mentor_phone ?? '', starts_on: l.placement?.starts_on ?? new Date().toISOString().slice(0, 10) });
  const save = useMutation({
    mutationFn: () => api<{ data: { warning: string | null } }>(`/company/projects/${projectId}/learners/${l.enrolment_id}/placement`, { method: 'PUT', body: f }),
    onSuccess: (r) => { toast(r.data.warning ?? t('cmp.placed'), r.data.warning ? 'error' : undefined); setOpen(false); void qc.invalidateQueries({ queryKey: ['company', projectId] }); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  return (
    <li className="rounded-xl border border-line p-3 text-[13px]" aria-label={l.name}>
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div><p className="font-semibold text-ink">{l.name}</p><p className="text-muted">{l.class} · {l.centre}</p></div>
        {l.placement ? <Badge tone={l.placement.mentor_over ? 'warning' : 'success'}>{l.placement.mentor_over && <AlertTriangle className="size-3" />}{t('cmp.placedWith', { mentor: l.placement.mentor_name })}</Badge> : <Badge tone="warning">{t('cmp.notPlaced')}</Badge>}
      </div>
      {open ? (
        <form className="mt-2 grid gap-2 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); save.mutate(); }}>
          <Field label={t('cmp.site')} value={f.site} onChange={(e) => setF({ ...f, site: e.target.value })} />
          <Field label={t('cmp.mentor')} value={f.mentor_name} onChange={(e) => setF({ ...f, mentor_name: e.target.value })} required />
          <PhoneInput id={`cmp-mentor-phone-${l.enrolment_id}`} label={t('cmp.mentorPhone')} countryLabel={t('auth.country')} value={f.mentor_phone} onChange={(full) => setF({ ...f, mentor_phone: full })} />
          <Field label={t('cmp.starts')} type="date" value={f.starts_on} onChange={(e) => setF({ ...f, starts_on: e.target.value })} required />
          <div className="flex gap-2 sm:col-span-2"><Button type="submit" disabled={save.isPending}>{t('cmp.save')}</Button><Button variant="ghost" onClick={() => setOpen(false)}>{t('common.cancel')}</Button></div>
        </form>
      ) : <Button className="mt-2" size="sm" variant="secondary" onClick={() => setOpen(true)}>{t(l.placement ? 'cmp.change' : 'cmp.place')}</Button>}
    </li>
  );
}

import { lazy, Suspense, useMemo, useState } from 'react';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CalendarClock, Download, FileUser, Mail, Megaphone, MessageCircle, Phone, Search, UserPlus } from 'lucide-react';
import { OpeningsDrawer } from '../../components/applications/OpeningsDrawer';
import { Link } from 'react-router';
import { APPLICATION_STATUSES, whatsappLink, type ApplicationsPage, type ApplicationStatus, type SiteApplication } from '@simuwork/core';
import type { MessageKey } from '@simuwork/core/locales/en';
import { useSignedIn } from '../../app/access';
import { Badge, Button, Card, Drawer, EmptyState, inputClass, PageHeader, Skeleton, useToast, cx } from '../../components/ui';
import { api, ApiError, downloadFile } from '../../lib/api';
import { PdfPreview } from '../../components/documents/PdfPreview';
import { InterviewNotes } from '../../components/interviews/InterviewNotes';
import { useI18n } from '../../lib/i18n';
import { relativeTime } from '../../lib/time';

const TONE: Record<ApplicationStatus, 'brand' | 'warning' | 'success' | 'neutral' | 'danger'> = { new: 'brand', contacted: 'warning', accepted: 'success', waitlist: 'neutral', declined: 'danger' };
const localPhone = (p: string) => (/^\+27\d{9}$/.test(p) ? `0${p.slice(3, 5)} ${p.slice(5, 8)} ${p.slice(8)}` : p);
const DAY = 86_400_000;
const InterviewBoard = lazy(() => import('./InterviewBoard'));

/** Sprint 10.3: applications from the provider's website, worked through as a simple pipeline. */
export default function Applications() {
  const { t, locale } = useI18n();
  const [status, setStatus] = useState<ApplicationStatus | ''>('');
  const [term, setTerm] = useState('');
  const [open, setOpen] = useState<string | null>(null);
  const [times, setTimes] = useState(false); // OB-5: the academy's own interview times
  const [openings, setOpenings] = useState(false); // OB-7: learnership openings
  const [opening, setOpening] = useState('');
  const params = new URLSearchParams({ ...(status ? { status } : {}), ...(term.trim() ? { q: term.trim() } : {}), ...(opening ? { opening } : {}) }).toString();
  const q = useQuery({ queryKey: ['applications', params], queryFn: () => api<ApplicationsPage>(`/applications${params ? `?${params}` : ''}`), placeholderData: keepPreviousData });
  const total = useMemo(() => (q.data ? Object.values(q.data.counts).reduce((a, b) => a + b, 0) : 0), [q.data]);
  const current = q.data?.data.find((a) => a.id === open) ?? null;

  return (
    <div className="sw-in">
      <PageHeader title={t('nav.admin.applications')} lead={t('apl.lead')}
        actions={<>
          <Button variant="secondary" icon={<Megaphone className="size-4" />} onClick={() => setOpenings(true)}>{t('opn.button')}</Button>
          <Button variant="secondary" icon={<CalendarClock className="size-4" />} onClick={() => setTimes(true)}>{t('ivs.openTimes')}</Button>
          <Button variant="secondary" icon={<Download className="size-4" />} onClick={() => downloadFile(`/applications.csv${status ? `?status=${status}` : ''}`, 'applications.csv')}>{t('apl.csv')}</Button>
        </>} />
      {times && (
        <Drawer open onClose={() => setTimes(false)} title={t('ivs.academyTitle')}>
          <Suspense fallback={<Skeleton className="h-40 rounded-xl" />}><InterviewBoard company={false} bare /></Suspense>
        </Drawer>
      )}
      {openings && <OpeningsDrawer onClose={() => setOpenings(false)} onShow={(id) => { setOpening(id); setOpenings(false); }} />}
      {(q.data?.counts.new ?? 0) > 0 && status !== 'new' && (
        <button type="button" onClick={() => setStatus('new')} className="mb-4 flex w-full items-center gap-3 rounded-xl border border-[#F04438]/30 bg-[#FEF3F2] px-4 py-3 text-left text-[14px] font-semibold text-[#B42318]">
          <span className="inline-flex min-w-6 items-center justify-center rounded-full bg-[#F04438] px-2 text-[12px] font-bold leading-6 text-white">{q.data!.counts.new}</span>
          {t('apl.toCall', { n: q.data!.counts.new })}
        </button>
      )}
      <div className="mb-4 flex flex-wrap items-center gap-2" role="tablist">
        {(['', ...APPLICATION_STATUSES] as const).map((s) => (
          <button key={s || 'all'} role="tab" aria-selected={status === s} onClick={() => setStatus(s)}
            className={cx('rounded-full border px-3 py-1.5 text-[13px] font-semibold', status === s ? 'border-[var(--brand-primary)] bg-brand-soft text-brand' : 'border-line text-muted hover:bg-surface-2')}>
            {s ? t(`apl.status.${s}`) : t('apl.all')} {s === 'new' && (q.data?.counts.new ?? 0) > 0
              ? <span className="ml-0.5 inline-flex min-w-5 items-center justify-center rounded-full bg-[#F04438] px-1.5 text-[11px] font-bold leading-5 text-white">{q.data!.counts.new}</span>
              : <span className="opacity-70">{q.data ? (s ? q.data.counts[s] : total) : ''}</span>}
          </button>
        ))}
        {(q.data?.openings ?? []).length > 0 && (
          <select aria-label={t('opn.filter')} value={opening} onChange={(e) => setOpening(e.target.value)} className={cx(inputClass, 'ml-auto w-full sm:w-64')}>
            <option value="">{t('opn.filterAll')}</option>{q.data!.openings!.map((o) => <option key={o.id} value={o.id}>{o.title}</option>)}
          </select>
        )}
        <label className="relative ml-auto w-full sm:w-72">
          <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
          <input value={term} onChange={(e) => setTerm(e.target.value)} placeholder={t('apl.search')} aria-label={t('apl.search')} className={cx(inputClass, 'pl-9')} />
        </label>
      </div>

      {q.isLoading ? <Skeleton className="h-64" /> : q.data!.data.length === 0 ? (
        <EmptyState icon={<UserPlus className="size-6" />} title={t('apl.empty')} body={t('apl.emptyBody')} />
      ) : (
        <Card className="divide-y divide-line">
          {q.data!.data.map((a) => {
            const waiting = a.status === 'new' ? Math.floor((Date.now() - new Date(a.created_at).getTime()) / DAY) : 0;
            return (
              <button key={a.id} onClick={() => setOpen(a.id)} className="flex w-full flex-wrap items-center gap-3 p-4 text-left hover:bg-surface-2">
                <div className="min-w-0 flex-1">
                  <div className="font-semibold">{a.first_names} {a.surname}</div>
                  <div className="text-[13px] text-muted">{a.programme.title} · {t('apl.applied', { when: relativeTime(a.created_at, locale) })}</div>
                  {/* OB-13 (Varad #16): the details you can search by, on the row itself */}
                  <div className="mt-1 flex flex-wrap gap-x-4 gap-y-0.5 text-[12.5px] text-muted">
                    <span className="font-mono">{t('apl.idShort')} •••• {a.id_last4}</span>
                    <span className="inline-flex items-center gap-1"><Phone className="size-3" aria-hidden />{localPhone(a.phone)}</span>
                    {a.email && <span className="inline-flex min-w-0 items-center gap-1 truncate"><Mail className="size-3 shrink-0" aria-hidden /><span className="truncate">{a.email}</span></span>}
                  </div>
                </div>
                {a.opening && <Badge tone="brand"><Megaphone className="size-3" />{a.opening.title}</Badge>}
                {a.cv_shared && <Badge tone="success"><FileUser className="size-3" />{t('opn.cvShared')}</Badge>}
                {waiting >= 2 && <Badge tone="warning">{t('apl.waiting', { n: waiting })}</Badge>}
                <Badge tone={TONE[a.status]}>{t(`apl.status.${a.status}`)}</Badge>
              </button>
            );
          })}
        </Card>
      )}
      {current && <ApplicationDrawer app={current} classes={q.data!.classes} onClose={() => setOpen(null)} />}
      <FreeSignups />
    </div>
  );
}

function ApplicationDrawer({ app, classes, onClose }: { app: SiteApplication; classes: ApplicationsPage['classes']; onClose: () => void }) {
  const { t } = useI18n();
  // OB-11 (Varad #7): the words the applicant chose on the form, not the stored code (e.g. "taster").
  const label = (prefix: string, code: string) => { const k = prefix + code; const w = t(k as MessageKey); return w === k ? code.replace(/_/g, ' ') : w; };
  const toast = useToast();
  const qc = useQueryClient();
  const session = useSignedIn();
  const [note, setNote] = useState(app.note ?? '');
  const mine = classes.filter((c) => c.programme === app.programme.code);
  const [cohort, setCohort] = useState(mine[0]?.id ?? '');
  const [invite, setInvite] = useState<string | null>(null);
  const refresh = () => qc.invalidateQueries({ queryKey: ['applications'] });
  const move = useMutation({
    mutationFn: (body: { status: ApplicationStatus; note?: string }) => api(`/applications/${app.id}`, { method: 'PATCH', body }),
    onSuccess: refresh,
  });
  const accept = useMutation({
    mutationFn: () => api<{ invite_url: string | null; learner_id: string; contract_id?: string | null; contract_missing?: string[] }>(`/applications/${app.id}/accept`, { method: 'POST', body: { cohort_id: cohort } }),
    onSuccess: (r) => { setInvite(r.invite_url); toast(t(acceptedKey(r))); refresh(); },
  });
  const academy = session.tenant!.branding.display_name;
  const hello = t('apl.waHello', { name: app.first_names, academy, programme: app.programme.title });
  const error = (accept.error ?? move.error) instanceof ApiError ? ((accept.error ?? move.error) as ApiError) : null;

  return (
    <Drawer open onClose={onClose} title={`${app.first_names} ${app.surname}`} subtitle={app.ref ? `${app.programme.title} · ${app.ref}` : app.programme.title}>
      <div className="space-y-5">
        <div className="flex flex-wrap gap-2">
          <a href={`tel:${app.phone}`} className="inline-flex h-10 items-center gap-2 rounded-xl border border-line px-4 text-sm font-medium hover:bg-surface-2"><Phone className="size-4" />{t('apl.call')}</a>
          <a href={whatsappLink(app.phone, hello)} target="_blank" rel="noopener" className="inline-flex h-10 items-center gap-2 rounded-xl bg-[#1f9d55] px-4 text-sm font-semibold text-white"><MessageCircle className="size-4" />{t('apl.whatsapp')}</a>
        </div>
        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-[14px]">
          <dt className="text-muted">{t('apl.id')}</dt><dd>•••• {app.id_last4}</dd>
          <dt className="text-muted">{t('wb.phone')}</dt><dd>{app.phone}</dd>
          {app.email && <><dt className="text-muted">{t('wb.email')}</dt><dd>{app.email}</dd></>}
          {app.centre && <><dt className="text-muted">{t('apl.centre')}</dt><dd>{app.centre}</dd></>}
          {app.start && <><dt className="text-muted">{t('apl.start')}</dt><dd>{/^\d{4}-\d{2}-\d{2}$/.test(app.start) ? new Date(app.start).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : app.start}</dd></>}
          {app.highest_grade && <><dt className="text-muted">{t('apl.grade')}</dt><dd>{label('apl.gr.', app.highest_grade)}</dd></>}
          {app.heard_from && <><dt className="text-muted">{t('apl.heard')}</dt><dd>{label('apl.hf.', app.heard_from)}</dd></>}
        </dl>
        <IdentityChecks app={app} />
        <InterviewInvite app={app} />

        {app.status === 'accepted' || accept.isSuccess ? (
          <div className="space-y-3 rounded-xl bg-[#E6F6F1] p-4 text-[#0B7A5C]">
            <p className="font-semibold">{t(accept.data ? acceptedKey(accept.data) : 'apl.accepted')}</p>
            {accept.data?.contract_id && <p>{t('ctr.started')}</p>}
            {(accept.data?.contract_missing ?? []).length > 0 && <p className="text-[#8A5A00]">{t('ctr.missing', { list: (accept.data?.contract_missing ?? []).join(', ') })}</p>}
            {invite && <a href={whatsappLink(app.phone, invite)} target="_blank" rel="noopener" className="inline-flex items-center gap-2 font-semibold underline"><MessageCircle className="size-4" />{t('apl.shareInvite')}</a>}
            {(app.learner_id ?? accept.data?.learner_id) && <Link to={`/admin/learners?open=${app.learner_id ?? accept.data?.learner_id}`} className="block font-semibold underline">{t('apl.openLearner')}</Link>}
          </div>
        ) : (
          <>
            <div className="space-y-2">
              <label htmlFor="apl-class" className="text-[13px] font-semibold">{t('apl.accept')}</label>
              {mine.length === 0 ? <p className="text-[14px] text-muted">{t('apl.noClass')}</p> : (
                <div className="flex gap-2">
                  <select id="apl-class" value={cohort} onChange={(e) => setCohort(e.target.value)} className={cx(inputClass, 'flex-1')}>
                    {mine.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                  </select>
                  <Button loading={accept.isPending} disabled={!cohort} onClick={() => accept.mutate()}>{t('apl.accept')}</Button>
                </div>
              )}
            </div>
            <div>
              <span className="mb-1.5 block text-[13px] font-semibold">{t('apl.move')}</span>
              <div className="flex flex-wrap gap-2">
                {(['new', 'contacted', 'waitlist', 'declined'] as const).map((s) => (
                  <Button key={s} size="sm" variant={app.status === s ? 'secondary' : 'ghost'} aria-pressed={app.status === s} disabled={move.isPending} onClick={() => move.mutate({ status: s })}>{t(`apl.status.${s}`)}</Button>
                ))}
              </div>
            </div>
            <div className="space-y-2">
              <label htmlFor="apl-note" className="text-[13px] font-semibold">{t('apl.note')}</label>
              <textarea id="apl-note" rows={3} maxLength={1000} value={note} onChange={(e) => setNote(e.target.value)} className={cx(inputClass, 'h-auto py-2.5')} />
              <Button size="sm" variant="secondary" disabled={note === (app.note ?? '')} loading={move.isPending} onClick={() => move.mutate({ status: app.status === 'new' ? 'contacted' : app.status, note })}>{t('apl.saveNote')}</Button>
            </div>
          </>
        )}
        {error && <p role="alert" className="text-[13px] font-medium text-[#C92A2F]">{error.field('cohort_id') ?? error.message}</p>}
      </div>
    </Drawer>
  );
}

interface FreeSignup { id: string; name: string; email: string; confirmed: boolean; programme: { code: string; title: string; slug: string }; jobs: number; best: number | null; signed_up_at: string; last_seen_at: string }

/**
 * C6b: visitors who signed up free on the Try page to play more jobs. Each is a lead: how far they got, and a ready
 * email inviting them to apply. Shown once there is at least one; deleted 12 months after the last visit (POPIA).
 */
function FreeSignups() {
  const { t, locale } = useI18n();
  const q = useQuery({ queryKey: ['preview-signups'], queryFn: () => api<{ data: FreeSignup[] }>('/preview-signups') });
  const list = q.data?.data ?? [];
  if (list.length === 0) return null;
  return (
    <section aria-labelledby="apl-fs" className="mt-8">
      <h2 id="apl-fs" className="text-[18px] font-bold text-ink">{t('apl.fs.title')} <span className="text-muted">{list.length}</span></h2>
      <p className="mb-3 mt-1 text-[14px] text-muted">{t('apl.fs.lead')}</p>
      <Card className="divide-y divide-line">
        {list.map((f) => {
          const invite = `mailto:${f.email}?subject=${encodeURIComponent(t('apl.fs.inviteSubject', { programme: f.programme.title }))}&body=${encodeURIComponent(t('apl.fs.inviteBody', { name: f.name, url: `${window.location.origin}/apply/${f.programme.slug}?from=preview` }))}`;
          return (
            <div key={f.id} className="flex flex-wrap items-center gap-3 p-4">
              <div className="min-w-0 flex-1">
                <div className="font-semibold">{f.name} <span className="font-normal text-muted">· {f.email}</span></div>
                <div className="text-[13px] text-muted">{f.programme.title} · {t('apl.fs.played', { n: f.jobs })}{f.best !== null ? ` · ${t('apl.fs.best', { score: f.best })}` : ''} · {t('apl.fs.seen', { when: relativeTime(f.last_seen_at, locale) })}</div>
              </div>
              <Badge tone={f.confirmed ? 'success' : 'neutral'}>{t(f.confirmed ? 'apl.fs.confirmed' : 'apl.fs.unconfirmed')}</Badge>
              <a href={invite} className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-line px-3 text-[13px] font-semibold text-ink hover:border-brand"><Mail className="size-4" />{t('apl.fs.invite')}</a>
            </div>
          );
        })}
      </Card>
    </section>
  );
}

/** U7-3a: what the applicant proved: ID read from its photo, names matching it, the certified copy's age. */
function IdentityChecks({ app }: { app: SiteApplication }) {
  const { t } = useI18n();
  const c = app.checks ?? {};
  // 20 Dec 2026 (Srini: "it says View, but it downloads"): opens on the page, with a download button.
  const [viewing, setViewing] = useState<null | { which: 'id' | 'certified' | 'cv'; title: string }>(null);
  const view = (which: 'id' | 'certified' | 'cv', title: string) => setViewing({ which, title });
  return (
    <div className="space-y-2 rounded-xl border border-line p-3 text-[13px]" aria-label={t('apl.checks')}>
      <p className="font-semibold text-ink">{t('apl.checks')}</p>
      <ul className="flex flex-wrap gap-1.5">
        <li><Badge tone={c.id_read ? 'success' : 'warning'}>{t(c.id_read ? 'apl.idRead' : app.id_type === 'passport' ? 'apl.idPassport' : 'apl.idTyped')}</Badge></li>
        {c.names_match !== undefined && <li><Badge tone={c.names_match ? 'success' : 'warning'}>{t(c.names_match ? 'apl.namesMatch' : 'apl.namesUnchecked')}</Badge></li>}
        {c.certified && <li><Badge tone={c.certified === 'ok' ? 'success' : 'warning'}>{t(c.certified === 'ok' ? 'apl.certOk' : 'apl.certWarn', { date: app.certified_on ?? '' })}</Badge></li>}
        {!app.has_certified_copy && <li><Badge>{t('apl.certNone')}</Badge></li>}
        {c.existing_learner && <li><Badge tone="warning">{t('apl.existing')}</Badge></li>}
      </ul>
      <div className="flex flex-wrap gap-3">
        {app.has_id_document && <button type="button" className="font-semibold text-brand hover:underline" onClick={() => view('id', t(app.certified_same ? 'apl.viewIdCopy' : 'apl.viewId'))}>{t(app.certified_same ? 'apl.viewIdCopy' : 'apl.viewId')}</button>}
        {app.has_certified_copy && !app.certified_same && <button type="button" className="font-semibold text-brand hover:underline" onClick={() => view('certified', t('apl.viewCertified'))}>{t('apl.viewCertified')}</button>}
        {app.has_cv && <button type="button" className="font-semibold text-brand hover:underline" onClick={() => view('cv', t('apl.viewCv'))}>{t('apl.viewCv')}</button>}
      </div>
      {viewing && <PdfPreview path={`/applications/${app.id}/documents/${viewing.which}${viewing.which === 'cv' ? '?as=pdf' : ''}`} title={viewing.title} filename={`${viewing.which}-${app.id_last4}`} subtitle={`${app.first_names} ${app.surname}`} onClose={() => setViewing(null)} />}
    </div>
  );
}

/** U7-3b: invite the applicant to an invite-only interview (with a project's company, or the provider itself). */
function InterviewInvite({ app }: { app: SiteApplication }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [project, setProject] = useState('');
  const [company, setCompany] = useState('');
  const projects = useQuery({ queryKey: ['projects'], retry: false, queryFn: async () => (await api<{ data: { projects: { id: string; name: string; status: string }[] } }>('/projects')).data.projects });
  const companies = useQuery({ queryKey: ['project-companies', project], enabled: project !== '', queryFn: async () => (await api<{ data: { companies: { id: string; name: string }[] } }>(`/projects/${project}/companies`)).data.companies });
  const board = useQuery({ queryKey: ['interviews', project ? `/projects/${project}` : ''], enabled: !company, retry: false,
    queryFn: async () => (await api<{ data: { free: number } }>(`${project ? `/projects/${project}` : ''}/interviews`)).data });
  const [times, setTimes] = useState(false);
  const invite = useMutation({
    mutationFn: () => api<{ data: { channel: string } }>(`/applications/${app.id}/interview`, { method: 'POST', body: { project_id: project || null, company_id: company || null } }),
    onSuccess: () => { toast(t('ivs.invited')); void qc.invalidateQueries({ queryKey: ['applications'] }); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const iv = app.interview;
  return (
    <div className="space-y-2 rounded-xl border border-line p-3 text-[13px]" aria-label={t('ivs.interview')}>
      <p className="font-semibold text-ink">{t('ivs.interview')}</p>
      {iv && <p>{t(`ivs.s.${iv.status}` as 'ivs.s.invited')}{iv.company ? ` · ${iv.company}` : ''}{iv.starts_at ? ` · ${new Date(iv.starts_at).toLocaleString('en-ZA', { dateStyle: 'medium', timeStyle: 'short' })}` : ''}{iv.screening ? ` · ${t('ivs.screeningShort', { score: iv.screening })}` : ''}{iv.outcome ? ` · ${t(`ivs.o.${iv.outcome}` as 'ivs.o.appointed')}` : ''}</p>}
      {iv?.id && <InterviewNotes notes={iv.notes ?? []} average={iv.average ?? null} post={`/interviews/${iv.id}/notes`} company={false} hasCompany={iv.company !== null} />}
      {(!iv || iv.status === 'invited') && (
        <div className="flex flex-wrap items-end gap-2">
          {(projects.data ?? []).length > 0 && (
            <select aria-label={t('ivs.project')} className={inputClass + ' w-56'} value={project} onChange={(e) => { setProject(e.target.value); setCompany(''); }}>
              <option value="">{t('ivs.noProject')}</option>{(projects.data ?? []).filter((p) => p.status === 'active').map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
            </select>
          )}
          {project && (companies.data ?? []).length > 0 && (
            <select aria-label={t('ivs.company')} className={inputClass + ' w-48'} value={company} onChange={(e) => setCompany(e.target.value)}>
              <option value="">{t('ivs.byUs')}</option>{(companies.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select>
          )}
          <Button size="sm" variant="secondary" loading={invite.isPending} onClick={() => invite.mutate()}>{t(iv ? 'ivs.reinvite' : 'ivs.invite')}</Button>
        </div>
      )}
      {(!iv || iv.status === 'invited') && !company && board.data?.free === 0 && (
        <p role="status" className="flex flex-wrap items-center gap-2 rounded-lg bg-[#FFF4E0] p-2 text-[#8A5A00]">{t('ivs.noFree')}
          <button type="button" className="font-semibold underline" aria-expanded={times} onClick={() => setTimes(true)}>{t('ivs.addTime')}</button></p>
      )}
      {/* OB-11 (Varad #8): the new-time form opens right here, first and in view, not at the bottom of the list. */}
      {times && <Suspense fallback={<Skeleton className="h-40 rounded-xl" />}><div className="border-t border-line pt-3"><InterviewBoard company={false} projectId={project || undefined} bare addFirst /></div></Suspense>}
    </div>
  );
}

/** The invitation waits for the contract when the class is in a SETA project: say which of the three happened. */
function acceptedKey(r: { invite_url: string | null; contract_id?: string | null; contract_missing?: string[] }): 'apl.accepted' | 'apl.acceptedContract' | 'apl.acceptedBlocked' {
  if ((r.contract_missing ?? []).length > 0) return 'apl.acceptedBlocked';
  return r.contract_id ? 'apl.acceptedContract' : 'apl.accepted';
}

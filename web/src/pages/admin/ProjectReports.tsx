import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Badge, Button, Card, cx, inputClass, useToast } from '../../components/ui';
import { api, ApiError, downloadFile } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import type { Project } from './projectTypes';
import { intlLocale } from '@simuwork/core';

type Doc = { id: string; number: string; subject: string | null; status: 'draft' | 'final'; missing: string[]; created_at: string | null };

/**
 * U7-5a: monitoring reports filled from live records on the SETA's template (draft first, then final), and the
 * claim pack per tranche once its evidence is complete.
 */
export default function ProjectReports({ project }: { project: Project }) {
  const { t, locale } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const key = ['project-reports', project.id];
  const docs = useQuery({ queryKey: key, queryFn: async () => (await api<{ data: Doc[] }>(`/projects/${project.id}/reports`)).data });
  const [open, setOpen] = useState<string | null>(null);
  const [issues, setIssues] = useState('');
  const [error, setError] = useState<string | null>(null);
  const reports = project.sla.filter((s) => /^report_\d+$/.test(s.key));
  const make = useMutation({
    mutationFn: (v: { key: string; final: boolean }) => api<{ data: Doc }>(`/projects/${project.id}/reports`, { method: 'POST', body: { key: v.key, final: v.final, issues: issues || null } }),
    onSuccess: (r, v) => {
      toast(t(v.final ? 'prp.madeFinal' : 'prp.madeDraft'));
      void qc.invalidateQueries({ queryKey: key });
      if (v.final) { setOpen(null); setIssues(''); void qc.invalidateQueries({ queryKey: ['project', project.id] }); }
      void downloadFile(`/projects/${project.id}/reports/${r.data.id}/file`, `${r.data.number}.pdf`);
    },
    onError: (e) => setError(e instanceof ApiError ? (e.errors.missing ? t('prp.missing', { list: e.errors.missing.join(', ') }) : Object.values(e.errors)[0]?.[0] ?? e.message) : t('common.error')),
  });
  const pack = useMutation({
    mutationFn: (id: string) => downloadFile(`/projects/${project.id}/tranches/${id}/claim-pack`, 'claim-pack.zip'),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['project', project.id] }),
    onError: () => toast(t('prp.packFailed'), 'error'),
  });
  const of = (k: string) => (docs.data ?? []).filter((d) => d.subject === k);

  return (
    <Card className="p-4" aria-label={t('prp.title')}>
      <h2 className="text-[15px] font-bold text-ink">{t('prp.title')}</h2>
      <p className="text-[13px] text-muted">{t('prp.hint')}</p>
      <ul className="mt-2 divide-y divide-line text-[13px]">
        {reports.map((s) => (
          <li key={s.key} className="py-2" aria-label={s.label}>
            <div className="flex flex-wrap items-center gap-2">
              <span className="font-semibold text-ink">{s.label}</span><span className="text-muted">{s.due_on}</span>
              {s.done_on ? <Badge tone="success">{t('pj.doneOn', { date: s.done_on })}</Badge> : s.due_on < new Date().toISOString().slice(0, 10) ? <Badge tone="danger">{t('prp.late')}</Badge> : null}
              <span className="ml-auto flex gap-1">
                <Button size="sm" variant="ghost" loading={make.isPending && make.variables?.key === s.key && !make.variables.final} onClick={() => { setError(null); make.mutate({ key: s.key, final: false }); }}>{t('prp.draft')}</Button>
                <Button size="sm" variant="ghost" aria-expanded={open === s.key} onClick={() => setOpen(open === s.key ? null : s.key)}>{t('prp.final')}</Button>
              </span>
            </div>
            {of(s.key).length > 0 && (
              <ul className="mt-1 flex flex-wrap gap-2">
                {of(s.key).map((d) => (
                  <li key={d.id}><button type="button" className="font-semibold text-brand hover:underline" onClick={() => void downloadFile(`/projects/${project.id}/reports/${d.id}/file`, `${d.number}.pdf`)}>
                    {d.number} · {t(d.status === 'final' ? 'prp.isFinal' : 'prp.isDraft')}{d.created_at ? ` · ${new Date(d.created_at).toLocaleDateString(intlLocale(locale))}` : ''}</button></li>
                ))}
              </ul>
            )}
            {open === s.key && (
              <div className="mt-2 space-y-2">
                <label className="block"><span className="text-[13px] font-semibold text-ink">{t('prp.issues')}</span>
                  <textarea className={cx(inputClass, 'mt-1 min-h-20 py-2')} maxLength={3000} value={issues} onChange={(e) => setIssues(e.target.value)} /></label>
                <Button size="sm" loading={make.isPending && make.variables?.final === true} onClick={() => { setError(null); make.mutate({ key: s.key, final: true }); }}>{t('prp.makeFinal')}</Button>
              </div>
            )}
          </li>
        ))}
      </ul>
      {error && <p role="alert" className="mt-2 text-[13px] text-[#C92A2F]">{error}</p>}

      <h3 className="mt-4 text-[14px] font-bold text-ink">{t('prp.packs')}</h3>
      <ul className="mt-1 divide-y divide-line text-[13px]">
        {project.tranches.map((tr) => {
          const missing = tr.evidence.filter((e) => !e.done).length;
          return (
            <li key={tr.id} className="flex flex-wrap items-center gap-2 py-2" aria-label={tr.name}>
              <span className="font-semibold text-ink">{tr.name}</span>
              {tr.pack_downloaded_at && <span className="text-muted">{t('prp.packMade', { date: new Date(tr.pack_downloaded_at).toLocaleDateString(intlLocale(locale)) })}</span>}
              <span className="ml-auto">
                {tr.ready ? <Button size="sm" loading={pack.isPending && pack.variables === tr.id} onClick={() => pack.mutate(tr.id)}>{t('prp.pack')}</Button>
                  : <span className="text-muted">{t('prp.packWaiting', { n: missing })}</span>}
              </span>
            </li>
          );
        })}
      </ul>
    </Card>
  );
}

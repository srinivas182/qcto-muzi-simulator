import { useEffect, useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ExternalLink, ImagePlus } from 'lucide-react';
import { Button, Card, cx, Field, inputClass, PageHeader, Skeleton, Switch, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Page = { show: boolean; about: string; hours: string; whatsapp: string; photo: string | null };
type Row = { id: string; name: string; url: string; page: Page };

/**
 * WT-4 (Srini, 21 Dec 2026: "each center pages that center update content"): every centre's own page on the academy
 * website. A centre manager sees and edits only their own centres; the address, phone and programmes are added by the
 * platform.
 */
export default function CentreSite() {
  const { t, needStaff } = useI18n();
  useEffect(() => { needStaff(); }, [needStaff]);
  const q = useQuery({ queryKey: ['centre-pages'], queryFn: async () => (await api<{ data: Row[] }>('/centre-pages')).data });
  return (
    <div className="sw-in">
      <PageHeader title={t('wd.cp.title')} lead={t('wd.cp.lead')} />
      {q.isLoading ? <Skeleton className="h-64" /> : (q.data ?? []).length === 0 ? <Card className="p-6 text-[15px] text-muted">{t('wd.cp.none')}</Card>
        : <div className="space-y-5">{q.data!.map((c) => <CentreCard key={c.id} row={c} />)}</div>}
    </div>
  );
}

function CentreCard({ row }: { row: Row }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [page, setPage] = useState<Page>(row.page);
  const input = useRef<HTMLInputElement>(null);
  const save = useMutation({
    mutationFn: async () => (await api<{ data: Page }>(`/centre-pages/${row.id}`, { method: 'PUT', body: page })).data,
    onSuccess: (p) => { setPage(p); toast(t('wd.cp.saved')); void qc.invalidateQueries({ queryKey: ['centre-pages'] }); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const upload = useMutation({
    mutationFn: async (file: File) => {
      const body = new FormData();
      body.append('file', file);
      return (await api<{ data: { url: string } }>(`/centre-pages/${row.id}/photo`, { method: 'POST', body })).data.url;
    },
    onSuccess: (url) => setPage((p) => ({ ...p, photo: url })),
  });
  const err = save.error instanceof ApiError ? save.error : null;
  const upErr = upload.error instanceof ApiError ? upload.error.field('file') ?? upload.error.message : null;
  return (
    <Card className="space-y-4 p-5">
      <div className="flex flex-wrap items-center gap-3">
        <h2 className="mr-auto text-[17px] font-semibold text-ink">{row.name}</h2>
        <a href={row.url} target="_blank" rel="noopener" className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-line px-3 text-[14px] font-medium text-ink hover:bg-surface-2"><ExternalLink className="size-4" aria-hidden />{t('wd.cp.view')}</a>
      </div>
      <div className="flex items-center gap-3"><Switch checked={page.show} onChange={(v) => setPage({ ...page, show: v })} label={t('wd.cp.show')} /><span className="text-[14px] text-ink">{t('wd.cp.show')}</span></div>
      <label className="block text-[13px] font-semibold text-ink" htmlFor={`cp-about-${row.id}`}>{t('wd.cp.about')}</label>
      <textarea id={`cp-about-${row.id}`} rows={5} maxLength={1200} className={cx(inputClass, 'h-auto py-2.5')} value={page.about} onChange={(e) => setPage({ ...page, about: e.target.value })} />
      <div className="grid gap-4 sm:grid-cols-2">
        <Field label={t('wd.cp.hours')} value={page.hours} maxLength={100} onChange={(e) => setPage({ ...page, hours: e.target.value })} />
        <Field label={t('wd.cp.whatsapp')} type="tel" value={page.whatsapp} maxLength={20} error={err?.field('whatsapp')} onChange={(e) => setPage({ ...page, whatsapp: e.target.value })} />
      </div>
      <div>
        <span className="block text-[13px] font-semibold text-ink">{t('wd.cp.photo')}</span>
        <div className="mt-2 flex flex-wrap items-center gap-2">
          {page.photo && <img src={page.photo} alt="" className="h-16 w-28 rounded-lg border border-line object-cover" />}
          <input ref={input} type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" aria-label={`${t('wb.upload')}: ${t('wd.cp.photo')}`}
            onChange={(e) => { const f = e.target.files?.[0]; if (f) upload.mutate(f); e.target.value = ''; }} />
          <Button variant="secondary" size="sm" icon={<ImagePlus className="size-4" />} loading={upload.isPending} onClick={() => input.current?.click()}>{t('wb.upload')}</Button>
          {page.photo && <Button variant="ghost" size="sm" onClick={() => setPage({ ...page, photo: null })}>{t('wb.remove')}</Button>}
        </div>
        {(upErr || err?.field('photo')) && <p className="mt-1.5 text-[13px] font-medium text-[#C92A2F]" role="alert">{upErr ?? err?.field('photo')}</p>}
      </div>
      <div className="flex justify-end"><Button loading={save.isPending} onClick={() => save.mutate()}>{t('wd.cp.save')}</Button></div>
    </Card>
  );
}

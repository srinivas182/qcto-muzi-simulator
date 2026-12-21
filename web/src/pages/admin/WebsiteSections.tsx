import { useRef } from 'react';
import { useMutation } from '@tanstack/react-query';
import { ArrowDown, ArrowUp, ImagePlus } from 'lucide-react';
import type { SiteDraft, SiteLayout, SitePhotoSlot, SiteSectionKey } from '@simuwork/core';
import { SITE_PHOTO_SLOTS, SITE_SECTIONS } from '@simuwork/core';
import type { MessageKey } from '@simuwork/core/locales/en';
import { Button, Card, cx, Field, inputClass, Switch } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/** WT-3: the photo-led designs have a picture each (the same ones as at sign-up). */
export const THEMED: SiteLayout[] = ['jacaranda', 'editorial', 'vivid', 'corporate', 'night'];

type Change = (fn: (d: SiteDraft) => SiteDraft) => void;

/** WT-3: the order of the home page sections, and which are shown. The hero always comes first. */
export function SectionsCard({ draft, change }: { draft: SiteDraft; change: Change }) {
  const { t } = useI18n();
  const rows = draft.sections && draft.sections.length > 0 ? draft.sections : SITE_SECTIONS.map((key) => ({ key, on: true }));
  const set = (next: { key: SiteSectionKey; on: boolean }[]) => change((d) => ({ ...d, sections: next }));
  const move = (i: number, by: -1 | 1) => {
    const next = [...rows];
    const [r] = next.splice(i, 1);
    next.splice(i + by, 0, r!);
    set(next);
  };
  return (
    <Card className="space-y-3 p-5">
      <div><h2 className="text-[15px] font-semibold">{t('wb.sections')}</h2><p className="text-[13px] text-muted">{t('wb.sectionsLead')}</p></div>
      <ol className="divide-y divide-line rounded-xl border border-line" aria-label={t('wb.sections')}>
        {rows.map((r, i) => {
          const label = t(`wb.sec.${r.key}` as MessageKey);
          return (
            <li key={r.key} className={cx('flex items-center gap-2 px-3 py-2', !r.on && 'opacity-60')}>
              <span className="w-6 text-[12px] font-semibold text-muted">{i + 1}</span>
              <span className="flex-1 text-[14px] font-medium text-ink">{label}</span>
              <Button variant="ghost" size="sm" className="min-h-10 min-w-10" aria-label={t('wb.moveUp', { name: label })} disabled={i === 0} onClick={() => move(i, -1)}><ArrowUp className="size-4" /></Button>
              <Button variant="ghost" size="sm" className="min-h-10 min-w-10" aria-label={t('wb.moveDown', { name: label })} disabled={i === rows.length - 1} onClick={() => move(i, 1)}><ArrowDown className="size-4" /></Button>
              <Switch checked={r.on} onChange={(v) => set(rows.map((x) => (x.key === r.key ? { ...x, on: v } : x)))} label={t('wb.show', { name: label })} />
            </li>
          );
        })}
      </ol>
      {draft.sections && draft.sections.length > 0 && <Button variant="ghost" size="sm" onClick={() => change((d) => ({ ...d, sections: [] }))}>{t('wb.sectionsReset')}</Button>}
    </Card>
  );
}

/** WT-3: the academy's own pictures; each empty slot keeps the design's default photo. */
export function PhotosCard({ draft, change }: { draft: SiteDraft; change: Change }) {
  const { t } = useI18n();
  return (
    <Card className="space-y-4 p-5">
      <div><h2 className="text-[15px] font-semibold">{t('wb.photos')}</h2><p className="text-[13px] text-muted">{t('wb.photosLead')}</p></div>
      <div className="grid gap-4 sm:grid-cols-2">
        {SITE_PHOTO_SLOTS.map((slot) => (
          <PhotoPicker key={slot} label={t(`wb.photo.${slot}` as MessageKey)} url={draft.photos?.[slot] ?? null}
            onChange={(url) => change((d) => {
              const photos: Partial<Record<SitePhotoSlot, string>> = { ...(d.photos ?? {}) };
              if (url) photos[slot] = url; else delete photos[slot];
              return { ...d, photos };
            })} />
        ))}
      </div>
    </Card>
  );
}

function PhotoPicker({ label, url, onChange }: { label: string; url: string | null; onChange: (url: string | null) => void }) {
  const { t } = useI18n();
  const input = useRef<HTMLInputElement>(null);
  const upload = useMutation({
    mutationFn: async (file: File) => {
      const body = new FormData();
      body.append('file', file);
      return (await api<{ data: { url: string } }>('/site/images', { method: 'POST', body })).data.url;
    },
    onSuccess: onChange,
  });
  const error = upload.error instanceof ApiError ? upload.error.field('file') ?? upload.error.message : null;
  return (
    <div className="rounded-xl border border-line p-3">
      <span className="block text-[13px] font-semibold text-ink">{label}</span>
      <div className="mt-2 flex flex-wrap items-center gap-2">
        {url ? <img src={url} alt="" className="h-14 w-24 rounded-lg border border-line object-cover" /> : <span className="text-[12.5px] text-muted">{t('wb.photoDefault')}</span>}
        <input ref={input} type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" aria-label={`${t('wb.upload')}: ${label}`}
          onChange={(e) => { const f = e.target.files?.[0]; if (f) upload.mutate(f); e.target.value = ''; }} />
        <Button variant="secondary" size="sm" icon={<ImagePlus className="size-4" />} loading={upload.isPending} onClick={() => input.current?.click()}>{t('wb.upload')}</Button>
        {url && <Button variant="ghost" size="sm" onClick={() => onChange(null)}>{t('wb.remove')}</Button>}
      </div>
      {error && <p className="mt-1.5 text-[13px] font-medium text-[#C92A2F]" role="alert">{error}</p>}
    </div>
  );
}

/** WT-3: the academy's own words for employers (home section and /employers) and its about page. Empty keeps the starter text. */
export function WordsCards({ draft, change }: { draft: SiteDraft; change: Change }) {
  const { t } = useI18n();
  const emp = draft.employers ?? { headline: '', text: '', points: [] };
  const about = draft.about ?? { headline: '', text: '' };
  const setEmp = (v: Partial<typeof emp>) => change((d) => ({ ...d, employers: { ...emp, ...v } }));
  const setAbout = (v: Partial<typeof about>) => change((d) => ({ ...d, about: { ...about, ...v } }));
  return (
    <>
      <Card className="space-y-3 p-5">
        <div><h2 className="text-[15px] font-semibold">{t('wb.employers')}</h2><p className="text-[13px] text-muted">{t('wb.wordsLead')}</p></div>
        <Field label={t('wb.empHeadline')} value={emp.headline} maxLength={90} onChange={(e) => setEmp({ headline: e.target.value })} />
        <Field label={t('wb.empText')} value={emp.text} maxLength={300} onChange={(e) => setEmp({ text: e.target.value })} />
        <label className="block text-[13px] font-semibold text-ink" htmlFor="wb-emp-points">{t('wb.points')}</label>
        <textarea id="wb-emp-points" rows={4} className={cx(inputClass, 'h-auto py-2.5')} value={emp.points.join('\n')}
          onChange={(e) => setEmp({ points: e.target.value.split('\n').slice(0, 6) })} />
        <p className="text-[12.5px] text-muted">{t('wb.pointsHint')}</p>
      </Card>
      <Card className="space-y-3 p-5">
        <div><h2 className="text-[15px] font-semibold">{t('wb.about')}</h2><p className="text-[13px] text-muted">{t('wb.aboutLead')}</p></div>
        <Field label={t('wb.aboutHeadline')} value={about.headline} maxLength={90} onChange={(e) => setAbout({ headline: e.target.value })} />
        <label className="block text-[13px] font-semibold text-ink" htmlFor="wb-about-text">{t('wb.aboutText')}</label>
        <textarea id="wb-about-text" rows={6} maxLength={2000} className={cx(inputClass, 'h-auto py-2.5')} value={about.text} onChange={(e) => setAbout({ text: e.target.value })} />
      </Card>
    </>
  );
}

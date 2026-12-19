import { useEffect, useRef, useState, type MouseEvent } from 'react';
import { ChevronLeft, ChevronRight, MousePointerClick, Plus, Trash2 } from 'lucide-react';
import { Button, cx, inputClass } from '../../components/ui';
import { apiBlobGet } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

export type Place = { page: number; x: number; y: number; w: number; h: number };
export type PlacedField = { id: string; label: string; source: string | null; place: Place | null; isNew?: boolean };

/**
 * SF-2: a flat PDF form's pages with the fields placed on them. Pick a field, then click where its value goes; or
 * "Place a new field", choose what fills it and click its spot. Positions are in PDF points (the page picture is
 * 72 dpi, so one pixel of it is one point), scaled to the width of the drawer.
 */
export function TemplatePages({ pageUrl, pages, fields, dictionary, editable, onMove, onAdd, onRemove }: {
  pageUrl: (n: number) => string; pages: { w: number; h: number }[]; fields: PlacedField[]; dictionary: { key: string; label: string }[]; editable: boolean;
  onMove: (id: string, place: Place) => void; onAdd: (source: string, place: Place, tick: boolean) => void; onRemove: (id: string) => void;
}) {
  const { t } = useI18n();
  const [page, setPage] = useState(1);
  const [img, setImg] = useState<string | null>(null);
  const [picked, setPicked] = useState<string | null>(null);
  const [adding, setAdding] = useState<string | null>(null); // the source a new field will have
  const [tick, setTick] = useState(false); // SF-3d: the new field is a tick box
  const box = useRef<HTMLDivElement>(null);
  const size = pages[page - 1] ?? { w: 595, h: 842 };

  useEffect(() => {
    let url: string | null = null;
    let live = true;
    setImg(null);
    apiBlobGet(pageUrl(page)).then((b) => { if (live) { url = URL.createObjectURL(b); setImg(url); } }).catch(() => undefined);
    return () => { live = false; if (url) URL.revokeObjectURL(url); };
  }, [page, pageUrl]);

  const scale = () => (box.current?.clientWidth || size.w) / size.w;
  const click = (e: MouseEvent<HTMLDivElement>) => {
    if (!editable || (!picked && !adding)) return;
    const r = e.currentTarget.getBoundingClientRect();
    const s = scale();
    const x = Math.round(((e.clientX - r.left) / s) * 10) / 10;
    const y = Math.round(((e.clientY - r.top) / s - 6) * 10) / 10;
    if (adding) {
      onAdd(adding, tick ? { page, x, y, w: 20, h: 12 } : { page, x, y, w: 180, h: 12 }, tick);
      setAdding(null);
    } else if (picked) {
      const f = fields.find((x2) => x2.id === picked);
      onMove(picked, { page, x, y, w: f?.place?.w ?? 180, h: f?.place?.h ?? 12 });
    }
  };
  const onPage = fields.filter((f) => f.place?.page === page);
  const chosen = fields.find((f) => f.id === picked);

  return (
    <section aria-label={t('dt.pagesTitle')} className="space-y-2">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <span className="flex items-center gap-1 text-[13px] font-semibold text-ink">
          <Button variant="ghost" size="sm" aria-label={t('dt.prevPage')} disabled={page <= 1} icon={<ChevronLeft className="size-4" />} onClick={() => setPage(page - 1)} />
          {t('dt.pageOf', { n: page, total: pages.length })}
          <Button variant="ghost" size="sm" aria-label={t('dt.nextPage')} disabled={page >= pages.length} icon={<ChevronRight className="size-4" />} onClick={() => setPage(page + 1)} />
        </span>
        {editable && (
          <span className="flex flex-wrap items-center gap-2">
            <select aria-label={t('dt.newFieldFrom')} className={`${inputClass} h-9 max-w-[14rem] text-[13px]`} value={adding ?? ''} onChange={(e) => { setAdding(e.target.value || null); setPicked(null); }}>
              <option value="">{t('dt.placeNew')}</option>
              {dictionary.map((o) => <option key={o.key} value={o.key}>{o.label}</option>)}
            </select>
            <label className="inline-flex items-center gap-1.5 text-[13px] text-ink"><input type="checkbox" checked={tick} onChange={(e) => setTick(e.target.checked)} />{t('dt.placeTick')}</label>
            {chosen && <Button variant="ghost" size="sm" icon={<Trash2 className="size-4" />} onClick={() => { onRemove(chosen.id); setPicked(null); }}>{t('dt.removeField')}</Button>}
          </span>
        )}
      </div>
      {editable && (
        <p className="flex items-center gap-1.5 text-[12px] text-muted"><MousePointerClick className="size-3.5" aria-hidden />
          {adding ? t('dt.clickToPlace') : chosen ? t('dt.clickToMove', { label: chosen.label }) : t('dt.pickToMove')}
        </p>
      )}
      <div ref={box} role="presentation" onClick={click} className={cx('relative w-full overflow-hidden rounded-lg border border-line bg-white', editable && (adding || picked) && 'cursor-crosshair')}
        style={{ aspectRatio: `${size.w} / ${size.h}` }}>
        {img && <img src={img} alt={t('dt.pageAlt', { n: page })} className="absolute inset-0 size-full select-none" draggable={false} />}
        {onPage.map((f) => (
          <button key={f.id} type="button" aria-label={t('dt.placedField', { label: f.label })} aria-pressed={picked === f.id}
            onClick={(e) => { e.stopPropagation(); if (editable) { setPicked(picked === f.id ? null : f.id); setAdding(null); } }}
            className={cx('absolute truncate rounded-sm border px-0.5 text-left text-[9px] leading-none', picked === f.id ? 'border-brand bg-brand/25 text-ink' : f.isNew ? 'border-[#0B7A5C] bg-[#0B7A5C]/15 text-ink' : 'border-[#1d4ed8]/60 bg-[#1d4ed8]/10 text-ink')}
            style={{ left: `${(f.place!.x / size.w) * 100}%`, top: `${(f.place!.y / size.h) * 100}%`, width: `${(f.place!.w / size.w) * 100}%`, height: `${(Math.max(9, f.place!.h) / size.h) * 100}%` }}>
            {f.label}
          </button>
        ))}
      </div>
      {editable && <p className="text-[12px] text-muted"><Plus className="mr-1 inline size-3" aria-hidden />{t('dt.placeTip')}</p>}
    </section>
  );
}

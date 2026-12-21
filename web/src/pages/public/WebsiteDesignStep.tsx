import { useEffect, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Check, Eye, Monitor, Smartphone, X } from 'lucide-react';
import type { MessageKey } from '@simuwork/core/locales/en';
import { Button, cx, Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/** WT-2: the photo-led website designs an academy can choose at sign-up, in the order they are shown. */
export const DESIGNS = ['jacaranda', 'editorial', 'vivid', 'corporate', 'night'] as const;
export type Design = (typeof DESIGNS)[number];
export interface WebsiteChoice { layout: Design; primary: string; accent: string }

/** Main colours that keep white text readable (WCAG AA), and highlight colours. */
const MAIN = ['#4B45D6', '#5B2A86', '#0B5D4B', '#0E4D92', '#9B1C31', '#1F2937'];
const ACCENT = ['#F2B33D', '#E9C46A', '#F07A5A', '#2BB3A3', '#8ED1FC', '#C9A24B'];

/** A design that suits the programmes chosen: coding and security look best dark, business crisp, hands-on bold. */
export function recommendDesign(codes: string[]): Design {
  const has = (...words: string[]) => codes.some((c) => words.some((w) => c.includes(w)));
  if (has('javascript', 'python', 'development', 'cyber', 'data')) return 'night';
  if (has('outsourcing', 'preneur')) return 'corporate';
  if (has('repair', 'drone', 'robot')) return 'vivid';
  return 'jacaranda';
}

export const defaultChoice = (codes: string[]): WebsiteChoice => ({ layout: recommendDesign(codes), primary: MAIN[0]!, accent: ACCENT[0]! });

export function WebsiteDesignStep({ name, programmes, value, onChange }: { name: string; programmes: string[]; value: WebsiteChoice; onChange: (v: WebsiteChoice) => void }) {
  const { t } = useI18n();
  const [preview, setPreview] = useState<Design | null>(null);
  const recommended = recommendDesign(programmes);
  return (
    <div className="space-y-6">
      <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label={t('onb.step.website')}>
        {DESIGNS.map((d) => {
          const on = value.layout === d;
          return (
            <li key={d} className={cx('overflow-hidden rounded-2xl border-2 bg-surface transition', on ? 'border-[#4B45D6] shadow-[0_12px_30px_-18px_rgba(75,69,214,.8)]' : 'border-line')}>
              <button type="button" className="relative block w-full text-left" aria-pressed={on} onClick={() => onChange({ ...value, layout: d })}>
                <img src={`/site-designs/${d}.jpg`} alt="" width={560} height={428} loading="lazy" className="aspect-[560/428] w-full object-cover object-top" />
                {d === recommended && <span className="absolute left-3 top-3 rounded-full bg-[#F2B33D] px-3 py-1 text-[12px] font-bold text-[#1A1423]">{t('wd.recommended')}</span>}
                {on && <span className="absolute right-3 top-3 grid size-8 place-items-center rounded-full bg-[#4B45D6] text-white"><Check className="size-4" aria-hidden /></span>}
                <span className="block px-4 pt-3 text-[16px] font-bold text-ink">{t(`wd.n.${d}` as MessageKey)}</span>
                <span className="block px-4 text-[13px] text-muted">{t(`wd.d.${d}` as MessageKey)}</span>
              </button>
              <div className="flex gap-2 p-4 pt-3">
                <Button size="sm" variant="secondary" className="min-h-11 flex-1" onClick={() => setPreview(d)}><Eye className="size-4" aria-hidden />{t('wd.preview')}</Button>
                <Button size="sm" variant={on ? 'primary' : 'ghost'} className="min-h-11 flex-1" aria-pressed={on} onClick={() => onChange({ ...value, layout: d })}>{on ? t('wd.selected') : t('wd.choose')}</Button>
              </div>
            </li>
          );
        })}
      </ul>

      <fieldset className="rounded-2xl border border-line bg-surface p-4 sm:p-5">
        <legend className="px-1 text-[15px] font-bold text-ink">{t('wd.colours')}</legend>
        <Swatches label={t('wd.main')} colours={MAIN} value={value.primary} onPick={(c) => onChange({ ...value, primary: c })} />
        <Swatches label={t('wd.accent')} colours={ACCENT} value={value.accent} onPick={(c) => onChange({ ...value, accent: c })} />
        <p className="mt-3 text-[13px] text-muted">{t('wd.later')}</p>
      </fieldset>

      {preview && <PreviewDialog name={name} programmes={programmes} choice={{ ...value, layout: preview }} onClose={() => setPreview(null)}
        onNext={() => setPreview(DESIGNS[(DESIGNS.indexOf(preview) + 1) % DESIGNS.length]!)} onUse={() => { onChange({ ...value, layout: preview }); setPreview(null); }} />}
    </div>
  );
}

function Swatches({ label, colours, value, onPick }: { label: string; colours: string[]; value: string; onPick: (c: string) => void }) {
  return (
    <div className="mt-3" role="radiogroup" aria-label={label}>
      <p className="text-[13px] font-semibold text-ink">{label}</p>
      <div className="mt-2 flex flex-wrap gap-2">
        {colours.map((c) => (
          <button key={c} type="button" role="radio" aria-checked={value === c} aria-label={c} onClick={() => onPick(c)}
            className={cx('grid size-11 place-items-center rounded-full border-2', value === c ? 'border-ink' : 'border-transparent')}>
            <span className="block size-8 rounded-full" style={{ background: c }} />
          </button>
        ))}
      </div>
    </div>
  );
}

function PreviewDialog({ name, programmes, choice, onClose, onNext, onUse }: { name: string; programmes: string[]; choice: WebsiteChoice; onClose: () => void; onNext: () => void; onUse: () => void }) {
  const { t } = useI18n();
  const [device, setDevice] = useState<'computer' | 'phone'>(() => (typeof window !== 'undefined' && window.innerWidth < 700 ? 'phone' : 'computer'));
  const [page, setPage] = useState<'home' | 'programme'>('home');
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose(); };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [onClose]);
  const html = useQuery({
    queryKey: ['website-preview', name, programmes.join(','), choice.layout, choice.primary, choice.accent, page], retry: false, staleTime: 60_000,
    queryFn: async () => (await api<{ data: { html: string } }>('/signup/website-preview', { method: 'POST', body: { name: name || 'Your Academy', programmes, page, website: choice } })).data.html,
  });
  const tab = (on: boolean) => cx('min-h-10 rounded-lg px-3 text-[13px] font-semibold', on ? 'bg-white text-ink shadow-sm' : 'text-white/80');
  return (
    <div role="dialog" aria-modal="true" aria-label={`${t('wd.preview')}: ${t(`wd.n.${choice.layout}` as MessageKey)}`} className="fixed inset-0 z-50 flex flex-col bg-[#0B0A24]">
      <div className="flex flex-wrap items-center gap-2 px-3 py-2 text-white sm:px-5">
        <strong className="mr-auto text-[15px]">{t(`wd.n.${choice.layout}` as MessageKey)}</strong>
        <div className="flex rounded-xl bg-white/10 p-1" role="group" aria-label={t('wd.preview')}>
          <button type="button" className={tab(page === 'home')} aria-pressed={page === 'home'} onClick={() => setPage('home')}>{t('wd.home')}</button>
          <button type="button" className={tab(page === 'programme')} aria-pressed={page === 'programme'} disabled={programmes.length === 0} onClick={() => setPage('programme')}>{t('wd.programme')}</button>
        </div>
        <div className="hidden rounded-xl bg-white/10 p-1 sm:flex" role="group">
          <button type="button" className={tab(device === 'computer')} aria-pressed={device === 'computer'} onClick={() => setDevice('computer')}><Monitor className="mr-1 inline size-4" aria-hidden />{t('wd.computer')}</button>
          <button type="button" className={tab(device === 'phone')} aria-pressed={device === 'phone'} onClick={() => setDevice('phone')}><Smartphone className="mr-1 inline size-4" aria-hidden />{t('wd.phone')}</button>
        </div>
        <button type="button" className="grid size-10 place-items-center rounded-lg hover:bg-white/10" aria-label={t('wd.close')} onClick={onClose}><X className="size-5" aria-hidden /></button>
      </div>
      <div className="flex min-h-0 flex-1 justify-center overflow-hidden px-2 sm:px-5">
        {html.data ? (
          <iframe title={t('wd.preview')} srcDoc={html.data} sandbox="allow-same-origin" className={cx('h-full rounded-t-xl bg-white', device === 'phone' ? 'w-full max-w-[390px]' : 'w-full')} />
        ) : html.isError ? <p className="self-center text-[15px] text-white" role="alert">{t('wd.error')}</p>
          : <div className="w-full max-w-5xl pt-2" aria-label={t('wd.loading')}><Skeleton className="h-full min-h-[60vh] rounded-t-xl" /></div>}
      </div>
      <div className="flex gap-2 border-t border-white/10 bg-[#0B0A24] p-3 sm:justify-end sm:px-5">
        <Button variant="secondary" className="min-h-12 flex-1 sm:flex-none" onClick={onNext}>{t('wd.next')}</Button>
        <Button className="min-h-12 flex-1 sm:flex-none" onClick={onUse}>{t('wd.use')}</Button>
      </div>
    </div>
  );
}

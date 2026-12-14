/**
 * P2a-2: what the learner's code drives, so right and wrong are visible: a till receipt (fixed lines, the code's
 * result as the total) or a board (the code's result as rows, or one big value). Shown after each run.
 */
import { MonitorPlay } from 'lucide-react';
import type { WorkbenchPreview } from '@simuwork/core';
import { useI18n } from '../../lib/i18n';

/** `got` is the run's result as the device shows it (JSON text, or an error). */
export function Preview({ preview, got }: { preview: WorkbenchPreview; got: string | null }) {
  const { t } = useI18n();
  let value: unknown = undefined;
  let error: string | null = null;
  if (got !== null) {
    if (/^[A-Z]\w*Error: /.test(got)) error = got;
    else if (got !== 'undefined') { try { value = JSON.parse(got) as unknown; } catch { value = got; } }
  }
  const text = (v: unknown) => (typeof v === 'string' ? v : typeof v === 'number' ? String(v) : JSON.stringify(v));

  return (
    <section className="overflow-hidden rounded-2xl border border-line bg-surface" aria-label={t('code.preview')}>
      <h2 className="flex h-11 items-center gap-2 border-b border-line px-4 text-[13.5px] font-bold text-ink">
        <MonitorPlay className="size-4" />{t('code.preview')}<span className="ml-auto text-[12px] font-medium text-muted">{t('code.previewLead')}</span>
      </h2>
      {got === null ? <p className="p-4 text-[13.5px] text-muted">{t('code.previewEmpty')}</p> : preview.kind === 'receipt' ? (
        <div className="flex justify-center bg-surface-2 p-4">
          <div className="w-60 rounded bg-white px-4 py-3 font-mono text-[12.5px] leading-relaxed text-[#12152b] shadow-[0_6px_18px_-10px_rgb(0_0_0/0.35)]">
            <p className="text-center font-bold">{preview.title}</p>
            <div className="my-1.5 border-t border-dashed border-[#bbb]" />
            {preview.lines.map((l) => <p key={l.label} className="flex"><span>{l.label}</span><span className="ml-auto">{l.value}</span></p>)}
            <div className="my-1.5 border-t border-dashed border-[#bbb]" />
            <p className="flex text-[14px] font-bold"><span>{t('code.total')}</span><span className="ml-auto">{error ? '#####' : value === undefined ? '—' : `R ${text(value)}`}</span></p>
            {error && <p className="mt-1 text-[11.5px] text-[#B42318]">{error}</p>}
          </div>
        </div>
      ) : (
        <div className="bg-[#0c2b2f] p-4 text-[#e8fbf7]">
          <p className="mb-2 text-[12px] font-bold text-[#8fd3c7]">{preview.title}</p>
          {error ? <p className="rounded-lg bg-[#5b1f2a] px-3 py-2 font-mono text-[12.5px] text-[#ffb3bf]">{error}</p>
            : Array.isArray(value) ? (value.length === 0 ? <p className="text-[13px] text-[#8fd3c7]">{t('code.previewNothing')}</p>
              : <ul className="space-y-1.5">{value.map((v, i) => <li key={i} className="rounded-lg bg-[#164047] px-3 py-2 text-[14px]">{text(v)}</li>)}</ul>)
            : <p className="font-mono text-[34px] font-bold tabular-nums leading-tight">{value === undefined ? '—' : text(value)}</p>}
        </div>
      )}
    </section>
  );
}

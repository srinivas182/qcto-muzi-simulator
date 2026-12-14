/**
 * P2b-2: the survey notebook. Text cells explain the job, given cells hold the field data, and the learner writes
 * or fixes their own cells. Running a cell always runs every cell above it from a clean start, so what is shown is
 * what the code gives.
 */
import { lazy, Suspense, useImperativeHandle, useRef, type Ref } from 'react';
import { Loader2, Lock, Play } from 'lucide-react';
import type { NotebookCell } from '@simuwork/core';
import { cx } from '../../components/ui';
import { useI18n } from '../../lib/i18n';
import type { EditorHandle } from './Editor';
import { Plan } from './Plan';
import type { CellOutput } from './python';

const Editor = lazy(() => import('./Editor'));

export function Notebook({ cells, sources, onSource, outputs, ran, busy, disabled, onRunTo, activeRef }: {
  cells: NotebookCell[]; sources: string[]; onSource: (i: number, v: string) => void;
  /** Outputs of the code cells that ran, in order; `ran` is how many code cells the last run covered. */
  outputs: CellOutput[] | null; ran: number; busy: boolean; disabled: boolean;
  onRunTo: (codeIndex: number) => void; activeRef: Ref<EditorHandle>;
}) {
  const { t } = useI18n();
  const editors = useRef<(EditorHandle | null)[]>([]);
  const active = useRef(0);
  // The on-screen keys type into the cell the learner last used.
  useImperativeHandle(activeRef, () => ({
    insert: (text: string) => editors.current[active.current]?.insert(text),
    focus: () => editors.current[active.current]?.focus(),
  }), []);
  let codeIndex = -1;
  let editIndex = -1;
  return (
    <div className="min-h-0 flex-1 space-y-3 overflow-auto bg-[#F3F4F8] p-3 dark:bg-[#0f1226]">
      {cells.map((c, i) => {
        if (c.kind === 'text') {
          return <div key={i} className="space-y-2 px-1 text-[14px] leading-relaxed text-ink">{c.text.split('\n\n').map((para, j) => <p key={j}>{para}</p>)}</div>;
        }
        const ci = ++codeIndex;
        const ei = c.edit ? ++editIndex : -1;
        const out = outputs && ci < outputs.length ? outputs[ci] : null;
        const notRun = outputs !== null && ci < ran && ci >= outputs.length;
        return (
          <div key={i} className={cx('overflow-clip rounded-xl border', c.edit ? 'border-brand/60' : 'border-[#262b52]/30')}>
            <div className="flex h-9 items-center gap-2 bg-[#161a36] px-2.5 text-[12px] text-[#aab0d6]">
              <span className="font-mono">[{ci + 1}]</span>
              {c.edit ? <span className="font-semibold text-[#a9a5ff]">{t('code.nb.yours')}</span> : <span className="flex items-center gap-1"><Lock className="size-3.5" />{t('code.nb.given')}</span>}
              <span className="flex-1" />
              <button type="button" disabled={busy || disabled} onClick={() => onRunTo(ci)} aria-label={t('code.nb.runTo', { n: ci + 1 })}
                className="flex h-7 items-center gap-1 rounded-md px-2 font-semibold text-white hover:bg-white/10 disabled:opacity-40">
                {busy ? <Loader2 className="size-3.5 animate-spin" /> : <Play className="size-3.5" />}{t('code.nb.run')}
              </button>
            </div>
            {c.edit ? (
              <div className="h-[260px] overflow-clip bg-[#0f1226]" onFocusCapture={() => { active.current = ei; }}>
                <Suspense fallback={<div className="grid h-full place-items-center text-[#7d84ad]"><Loader2 className="size-5 animate-spin" /></div>}>
                  <Editor ref={(h) => { editors.current[ei] = h; }} value={sources[ei] ?? c.source} onChange={(v) => onSource(ei, v)} onRun={() => onRunTo(ci)} mark={null}
                    label={t('code.nb.cell', { n: ci + 1 })} language="python" />
                </Suspense>
              </div>
            ) : <pre className="max-h-56 overflow-auto bg-[#0f1226] p-3 font-mono text-[12.5px] leading-relaxed text-[#c3c8e8]">{c.source}</pre>}
            {(out || notRun) && (
              <div className="space-y-2 border-t border-line bg-surface p-3 text-[13px]" aria-live="polite">
                {notRun && <p className="text-muted">{t('code.nb.notRun')}</p>}
                {out?.logs.length ? <pre className="whitespace-pre-wrap font-mono text-[12.5px] text-ink">{out.logs.join('\n')}</pre> : null}
                {out?.shown.map((s, k) => s.kind === 'plot' ? <Plan key={k} title={s.title} points={s.points} lines={s.lines} /> : (
                  <div key={k} className="overflow-auto">
                    <table className="w-full border-collapse font-mono text-[12.5px]">
                      {s.headers && <thead><tr>{s.headers.map((h) => <th key={h} className="border-b border-line px-2 py-1 text-left font-semibold text-ink">{h}</th>)}</tr></thead>}
                      <tbody>{s.rows.map((r, ri) => <tr key={ri}>{r.map((v, vi) => <td key={vi} className="border-b border-line px-2 py-1 text-ink">{String(v)}</td>)}</tr>)}</tbody>
                    </table>
                  </div>
                ))}
                {out?.value != null && <p className="font-mono text-[12.5px] text-ink"><span className="text-muted">{t('code.nb.out')} </span>{out.value}</p>}
                {out?.error && <p className="rounded-lg bg-[#FDECEA] px-2.5 py-1.5 font-mono text-[12.5px] text-[#B42318]">{out.error}</p>}
                {out && !out.error && !out.logs.length && !out.shown.length && out.value == null && <p className="text-muted">{t('code.nb.done')}</p>}
              </div>
            )}
          </div>
        );
      })}
    </div>
  );
}

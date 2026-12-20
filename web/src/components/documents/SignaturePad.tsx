import { useEffect, useRef, useState } from 'react';
import { Button } from '../ui';
import { useI18n } from '../../lib/i18n';

const W = 600;
const H = 200;

/**
 * Draw (finger, pen or mouse) or type a signature; the result is a transparent PNG, uploaded like any signature
 * image (20 Dec 2026: "not always upload").
 */
export function SignaturePad({ mode, name, busy, onDone, onCancel }: { mode: 'draw' | 'type'; name: string; busy: boolean; onDone: (png: Blob) => void; onCancel: () => void }) {
  const { t } = useI18n();
  const canvas = useRef<HTMLCanvasElement>(null);
  const drawing = useRef(false);
  const [drawn, setDrawn] = useState(false);
  const [typed, setTyped] = useState(name);

  const ctx = () => canvas.current?.getContext('2d') ?? null;
  const clear = () => { ctx()?.clearRect(0, 0, W, H); setDrawn(false); };
  useEffect(() => {
    if (mode !== 'type') return;
    const c = ctx();
    if (!c) return;
    c.clearRect(0, 0, W, H);
    c.fillStyle = '#14213D';
    c.textBaseline = 'middle';
    let size = 72;
    const font = (n: number) => `italic ${n}px "Segoe Script", "Brush Script MT", "Snell Roundhand", "Apple Chancery", cursive`;
    c.font = font(size);
    while (size > 28 && c.measureText(typed).width > W - 40) { size -= 4; c.font = font(size); }
    c.fillText(typed, 20, H / 2);
  }, [mode, typed]);

  const at = (e: React.PointerEvent<HTMLCanvasElement>) => {
    const r = e.currentTarget.getBoundingClientRect();
    return [((e.clientX - r.left) / r.width) * W, ((e.clientY - r.top) / r.height) * H] as const;
  };
  const save = () => canvas.current?.toBlob((b) => { if (b) onDone(b); }, 'image/png');

  return (
    <div className="mt-3 space-y-3">
      {mode === 'type' && <input aria-label={t('lhd.typeName')} value={typed} onChange={(e) => setTyped(e.target.value.slice(0, 60))}
        className="h-10 w-full rounded-lg border border-line bg-surface px-3 text-[14px] text-ink focus:border-brand focus:outline-none" />}
      <canvas ref={canvas} width={W} height={H} aria-label={t(mode === 'draw' ? 'lhd.drawHere' : 'lhd.typedPreview')}
        className="h-[120px] w-full touch-none rounded-xl border border-dashed border-line bg-white"
        onPointerDown={mode === 'draw' ? (e) => { const c = ctx(); if (!c) return; e.currentTarget.setPointerCapture(e.pointerId); drawing.current = true; const [x, y] = at(e); c.beginPath(); c.moveTo(x, y); } : undefined}
        onPointerMove={mode === 'draw' ? (e) => { const c = ctx(); if (!c || !drawing.current) return; const [x, y] = at(e); c.lineWidth = 3.2; c.lineCap = 'round'; c.lineJoin = 'round'; c.strokeStyle = '#14213D'; c.lineTo(x, y); c.stroke(); setDrawn(true); } : undefined}
        onPointerUp={() => { drawing.current = false; }} />
      <div className="flex flex-wrap gap-2">
        <Button size="sm" loading={busy} disabled={mode === 'draw' ? !drawn : typed.trim().length < 2} onClick={save}>{t('lhd.useSignature')}</Button>
        {mode === 'draw' && <Button size="sm" variant="ghost" onClick={clear}>{t('lhd.clear')}</Button>}
        <Button size="sm" variant="ghost" onClick={onCancel}>{t('common.cancel')}</Button>
      </div>
    </div>
  );
}

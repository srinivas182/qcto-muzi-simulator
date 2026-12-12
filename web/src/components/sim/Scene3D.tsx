import { registerSnapshot } from '../../sim/snapshot';
import { useEffect, useRef, useState } from 'react';
import type { SimEffect } from '@simuwork/core';
import { loadSceneDef } from '../../sim/scenes/load';
import { loadsModels, medianFrameMs, onWifi, type Quality } from '../../sim/quality';
import { dataSaver } from '../../lib/attempts';
import { SceneView } from '../../sim/view';
import { useI18n } from '../../lib/i18n';

/** `?fps` in the address shows the measured frame rate and level, for checking on a real phone (Sprint W1.5). */
const showFps = (): boolean => { try { return new URLSearchParams(window.location.search).has('fps'); } catch { return false; } };

/** The 3D view of a simulator on the web (loaded only when a simulator opens). */
export default function Scene3D({ sceneId, scene, holding, effect, onTap, label, quality = 'simple', onFrames, closer = false, focusBack = 0, onFocus, guide = null, showMe = 0 }: {
  sceneId: string; scene: Record<string, string>; holding: string | null; effect: { kind: SimEffect; key: number } | null;
  onTap: (id: string) => void; label: string; quality?: Quality;
  /** Frame times of the opening move, to step down on a slow phone. */
  onFrames?: (frameMs: number[]) => void;
  /** "Look closer" is on: the next tap zooms to that part instead of using it. */
  closer?: boolean;
  /** Bump to fly back to the whole bench. */
  focusBack?: number;
  /** The part the camera zoomed to, or null when back at the bench. */
  onFocus?: (id: string | null) => void;
  /** Guided mode (W8): the part to use next, outlined in amber. */
  guide?: string | null;
  /** Bump to fly the camera to the guided part ("Show me"). */
  showMe?: number;
}) {
  const canvas = useRef<HTMLCanvasElement>(null);
  const world = useRef<SceneView | null>(null);
  const tap = useRef(onTap);
  const frames = useRef(onFrames);
  const focused = useRef(onFocus);
  const first = useRef({ scene, holding });
  const latest = useRef({ closer, guide });
  useEffect(() => { latest.current = { closer, guide }; }, [closer, guide]);
  const [fps, setFps] = useState<number | null>(null);
  const { t } = useI18n();
  // W5.2: AR on phones that support it (checked once; no download until it starts).
  const [arOk, setArOk] = useState(false);
  const [ar, setAr] = useState<'off' | 'finding' | 'placed'>('off');
  const overlay = useRef<HTMLDivElement>(null);
  const arEnd = useRef<(() => void) | null>(null);
  useEffect(() => { let live = true; void import('../../sim/ar').then((m) => m.arSupported()).then((ok) => { if (live) setArOk(ok); }); return () => { live = false; }; }, []);
  const startAr = () => {
    if (!world.current || !overlay.current) return;
    setAr('finding');
    world.current.startAr(overlay.current, () => setAr('placed'), () => { setAr('off'); arEnd.current = null; })
      .then((h) => { arEnd.current = h.end; }, () => setAr('off'));
  };
  useEffect(() => () => arEnd.current?.(), []);
  useEffect(() => { tap.current = onTap; frames.current = onFrames; focused.current = onFocus; }, [onTap, onFrames, onFocus]);

  useEffect(() => {
    let live = true;
    let stop: (() => void) | undefined;
    // C4: the scene's definition loads on its own, so the view starts a moment later than the page.
    void loadSceneDef(sceneId).then((def) => {
      if (!live || !def || !canvas.current) return;
      const loadModel = loadsModels(quality, dataSaver.get(), onWifi())
        ? async (url: string) => {
          const [{ GLTFLoader }, { MeshoptDecoder }] = await Promise.all([
            import('three/examples/jsm/loaders/GLTFLoader.js'), import('three/examples/jsm/libs/meshopt_decoder.module.js'),
          ]);
          return (await new GLTFLoader().setMeshoptDecoder(MeshoptDecoder).loadAsync(url)).scene;
        }
        : undefined;
      const view = new SceneView(canvas.current, def, (id) => tap.current(id), {
        quality, loadModel,
        onFrames: (ms) => { const m = medianFrameMs(ms); setFps(m > 0 ? Math.round(1000 / m) : null); frames.current?.(ms); },
        onFocus: (id) => focused.current?.(id),
      });
      view.apply(first.current.scene, first.current.holding);
      world.current = view;
      const unregister = registerSnapshot(canvas.current, () => view.snapshot());
      // What the other effects set before the view existed.
      view.setFocusMode(latest.current.closer);
      view.guide(latest.current.guide);
      if (latest.current.guide) view.focus(latest.current.guide);
      stop = () => { unregister(); view.dispose(); world.current = null; };
    });
    return () => { live = false; stop?.(); };
  }, [sceneId, quality]);
  useEffect(() => { first.current = { scene, holding }; world.current?.apply(scene, holding); }, [scene, holding]);
  useEffect(() => { if (effect) world.current?.flash(effect.kind); }, [effect]);
  useEffect(() => { world.current?.setFocusMode(closer); }, [closer, sceneId, quality]);
  useEffect(() => { if (focusBack) world.current?.focus(null); }, [focusBack]);
  // Guided mode: outline the part, and bring the camera to it so it is never lost on a small screen.
  useEffect(() => { world.current?.guide(guide); if (guide) world.current?.focus(guide); }, [guide, sceneId, quality]);
  const guided = useRef(guide);
  useEffect(() => { guided.current = guide; }, [guide]);
  useEffect(() => { if (showMe && guided.current) world.current?.focus(guided.current); }, [showMe]);

  return (
    <>
      <canvas ref={canvas} role="img" aria-label={label} className="block h-full w-full touch-none select-none" />
      {/* Cinematic: a soft vignette, drawn by the browser rather than the GPU scene, so it costs nothing per frame. */}
      {quality === 'cinematic' && <div aria-hidden className="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_center,transparent_55%,rgba(0,0,0,0.45)_100%)]" />}
      {arOk && ar === 'off' && (
        <button type="button" onClick={startAr} className="absolute bottom-2 right-2 rounded-lg bg-black/70 px-3 py-2 text-[13px] font-semibold text-white">{t('sim.ar.start')}</button>
      )}
      <div ref={overlay} className={ar === 'off' ? 'hidden' : 'fixed inset-x-0 top-0 z-50 flex flex-col gap-2 p-3'}>
        <p className="rounded-xl bg-black/70 px-3 py-2 text-[15px] font-semibold text-white">{label}</p>
        <p className="rounded-xl bg-black/50 px-3 py-1.5 text-[13px] text-white">{ar === 'placed' ? t('sim.ar.placed') : t('sim.ar.find')}</p>
        <button type="button" onClick={() => arEnd.current?.()} className="self-start rounded-lg bg-white px-3 py-2 text-[13px] font-semibold text-ink">{t('sim.ar.exit')}</button>
      </div>
      {showFps() && (
        <output className="absolute left-2 top-2 rounded bg-black/70 px-2 py-1 font-mono text-[12px] text-white">
          {quality}{quality === 'simple' ? '' : ` · ${fps === null ? '…' : `${fps} fps`}`}
        </output>
      )}
    </>
  );
}

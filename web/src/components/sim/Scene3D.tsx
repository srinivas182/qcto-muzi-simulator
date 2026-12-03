import { useEffect, useRef, useState } from 'react';
import type { SimEffect } from '@simuwork/core';
import { SCENE_DEFS } from '../../sim/scenes';
import { loadsModels, medianFrameMs, type Quality } from '../../sim/quality';
import { dataSaver } from '../../lib/attempts';
import { SceneView } from '../../sim/view';

/** `?fps` in the address shows the measured frame rate and level, for checking on a real phone (Sprint W1.5). */
const showFps = (): boolean => { try { return new URLSearchParams(window.location.search).has('fps'); } catch { return false; } };

/** The 3D view of a simulator on the web (loaded only when a simulator opens). */
export default function Scene3D({ sceneId, scene, holding, effect, onTap, label, quality = 'simple', onFrames, closer = false, focusBack = 0, onFocus }: {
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
}) {
  const canvas = useRef<HTMLCanvasElement>(null);
  const world = useRef<SceneView | null>(null);
  const tap = useRef(onTap);
  const frames = useRef(onFrames);
  const focused = useRef(onFocus);
  const first = useRef({ scene, holding });
  const [fps, setFps] = useState<number | null>(null);
  useEffect(() => { tap.current = onTap; frames.current = onFrames; focused.current = onFocus; }, [onTap, onFrames, onFocus]);

  useEffect(() => {
    const def = SCENE_DEFS[sceneId];
    if (!def || !canvas.current) return;
    const loadModel = loadsModels(quality, dataSaver.get())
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
    return () => { view.dispose(); world.current = null; };
  }, [sceneId, quality]);
  useEffect(() => { first.current = { scene, holding }; world.current?.apply(scene, holding); }, [scene, holding]);
  useEffect(() => { if (effect) world.current?.flash(effect.kind); }, [effect]);
  useEffect(() => { world.current?.setFocusMode(closer); }, [closer, sceneId, quality]);
  useEffect(() => { if (focusBack) world.current?.focus(null); }, [focusBack]);

  return (
    <>
      <canvas ref={canvas} role="img" aria-label={label} className="block h-full w-full touch-none select-none" />
      {/* Cinematic: a soft vignette, drawn by the browser rather than the GPU scene, so it costs nothing per frame. */}
      {quality === 'cinematic' && <div aria-hidden className="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_center,transparent_55%,rgba(0,0,0,0.45)_100%)]" />}
      {showFps() && (
        <output className="absolute left-2 top-2 rounded bg-black/70 px-2 py-1 font-mono text-[12px] text-white">
          {quality}{quality === 'simple' ? '' : ` · ${fps === null ? '…' : `${fps} fps`}`}
        </output>
      )}
    </>
  );
}

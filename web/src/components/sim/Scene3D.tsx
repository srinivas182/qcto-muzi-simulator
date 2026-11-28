import { useEffect, useRef } from 'react';
import type { SimEffect } from '@simuwork/core';
import { SCENE_DEFS } from '../../sim/scenes';
import { SceneView } from '../../sim/view';

/** The 3D view of a simulator on the web (loaded only when a simulator opens; budget 150 KB gzip). */
export default function Scene3D({ sceneId, scene, holding, effect, onTap, label, detailed = false }: {
  sceneId: string; scene: Record<string, string>; holding: string | null; effect: { kind: SimEffect; key: number } | null;
  onTap: (id: string) => void; label: string; detailed?: boolean;
}) {
  const canvas = useRef<HTMLCanvasElement>(null);
  const world = useRef<SceneView | null>(null);
  const tap = useRef(onTap);
  const first = useRef({ scene, holding });
  useEffect(() => { tap.current = onTap; }, [onTap]);

  useEffect(() => {
    const def = SCENE_DEFS[sceneId];
    if (!def || !canvas.current) return;
    const loadModel = detailed
      ? async (url: string) => { const { GLTFLoader } = await import('three/examples/jsm/loaders/GLTFLoader.js'); return (await new GLTFLoader().loadAsync(url)).scene; }
      : undefined;
    const view = new SceneView(canvas.current, def, (id) => tap.current(id), loadModel);
    view.apply(first.current.scene, first.current.holding);
    world.current = view;
    return () => { view.dispose(); world.current = null; };
  }, [sceneId, detailed]);
  useEffect(() => { first.current = { scene, holding }; world.current?.apply(scene, holding); }, [scene, holding]);
  useEffect(() => { if (effect) world.current?.flash(effect.kind); }, [effect]);

  return <canvas ref={canvas} role="img" aria-label={label} className="block h-full w-full touch-none select-none" />;
}

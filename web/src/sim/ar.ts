/**
 * W5.2: put the bench on a real table with WebXR (Chrome on ARCore Android phones). The phone looks for a surface
 * (hit test), a ring shows where the bench will go, a tap places it at table size, and later taps go to the part
 * under the finger, exactly like tapping on the screen. Nothing is downloaded and nothing leaves the phone.
 */
import { Group, Mesh, MeshBasicMaterial, Raycaster, RingGeometry, type Object3D, type Scene, type WebGLRenderer, Matrix4, Vector3, Quaternion, type Color, type Texture } from 'three';

export async function arSupported(): Promise<boolean> {
  try {
    const xr = (navigator as Navigator & { xr?: XRSystem }).xr;
    return !!xr && (await xr.isSessionSupported('immersive-ar'));
  } catch {
    return false;
  }
}

/** The bench at table size: scenes are drawn about a metre and a half wide. */
export const AR_SCALE = 0.35;

export interface ArHandle { end: () => void }

export async function startAr(opts: {
  renderer: WebGLRenderer; scene: Scene; overlay: HTMLElement; pickable: (o: Object3D) => string | null;
  onTap: (id: string) => void; onPlaced: () => void; onEnd: () => void;
}): Promise<ArHandle> {
  const { renderer, scene, overlay } = opts;
  const xr = (navigator as Navigator & { xr: XRSystem }).xr;
  const session = await xr.requestSession('immersive-ar', { requiredFeatures: ['hit-test'], optionalFeatures: ['dom-overlay'], domOverlay: { root: overlay } } as XRSessionInit);

  // Everything in the scene moves into one stage that we place on the table; the screen background is cleared so the camera shows through.
  const stage = new Group();
  const kids = [...scene.children];
  for (const k of kids) stage.add(k);
  stage.scale.setScalar(AR_SCALE);
  stage.visible = false;
  scene.add(stage);
  const background = scene.background as Color | Texture | null;
  const fog = scene.fog;
  scene.background = null;
  scene.fog = null;

  const reticle = new Mesh(new RingGeometry(0.06, 0.08, 32).rotateX(-Math.PI / 2), new MeshBasicMaterial({ color: 0xffffff }));
  reticle.matrixAutoUpdate = false;
  reticle.visible = false;
  scene.add(reticle);

  renderer.xr.enabled = true;
  renderer.xr.setReferenceSpaceType('local');
  await renderer.xr.setSession(session);
  const local = await session.requestReferenceSpace('local');
  const viewer = await session.requestReferenceSpace('viewer');
  const source = await session.requestHitTestSource?.({ space: viewer });
  let placed = false;
  let lastFrame: XRFrame | null = null;

  const ray = new Raycaster();
  const onSelect = (e: XRInputSourceEvent) => {
    if (!placed) {
      if (!reticle.visible) return;
      reticle.matrix.decompose(stage.position, stage.quaternion, new Vector3());
      stage.visible = true;
      reticle.visible = false;
      placed = true;
      opts.onPlaced();
      return;
    }
    const pose = lastFrame?.getPose(e.inputSource.targetRaySpace, local);
    if (!pose) return;
    const m = new Matrix4().fromArray(pose.transform.matrix);
    const origin = new Vector3().setFromMatrixPosition(m);
    const dir = new Vector3(0, 0, -1).applyQuaternion(new Quaternion().setFromRotationMatrix(m));
    ray.set(origin, dir);
    for (const hit of ray.intersectObjects(stage.children, true)) {
      const id = opts.pickable(hit.object);
      if (id) { opts.onTap(id); return; }
    }
  };
  session.addEventListener('select', onSelect);

  renderer.setAnimationLoop((_t, frame) => {
    lastFrame = frame ?? null;
    if (frame && !placed && source) {
      const hits = frame.getHitTestResults(source);
      const pose = hits[0]?.getPose(local);
      reticle.visible = !!pose;
      if (pose) reticle.matrix.fromArray(pose.transform.matrix);
    }
    renderer.render(scene, renderer.xr.getCamera());
  });

  let ended = false;
  const restore = () => {
    if (ended) return;
    ended = true;
    renderer.setAnimationLoop(null);
    renderer.xr.enabled = false;
    source?.cancel();
    session.removeEventListener('select', onSelect);
    scene.remove(reticle);
    scene.remove(stage);
    for (const k of kids) scene.add(k);
    scene.background = background;
    scene.fog = fog;
    opts.onEnd();
  };
  session.addEventListener('end', restore);
  return { end: () => { void session.end().catch(restore); } };
}

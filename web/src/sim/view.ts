import {
  AdditiveBlending, BackSide, Box3, BoxGeometry, BufferAttribute, BufferGeometry, Color, ConeGeometry, CylinderGeometry, DirectionalLight, Group, HemisphereLight, Mesh, MeshLambertMaterial,
  CanvasTexture, Fog, MeshBasicMaterial, PCFSoftShadowMap, SpotLight, MeshStandardMaterial, NeutralToneMapping, type Object3D, PCFShadowMap, PerspectiveCamera, PMREMGenerator, PointLight, Points, PointsMaterial,
  Quaternion, Raycaster, Euler, Scene, SphereGeometry, TorusGeometry, Vector2, Vector3, WebGLRenderer,
} from 'three';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';
import { RoundedBoxGeometry } from 'three/examples/jsm/geometries/RoundedBoxGeometry.js';
import { CatmullRomCurve3, CircleGeometry, PlaneGeometry, TubeGeometry } from 'three';
import { textureFor } from './textures';
import type { SimEffect } from '@simuwork/core';
import { FINISHES, finishOf, fitScales, look, shapeSize, type PropNode, type SceneDef, type Shape } from './kit';
import { closeUp, cameraPosition, easeInOut, easeOut, easeOutBack, FLY_IN_SCALE, lerpHex, MOVE_MS, prefersReducedMotion, type Vec3 } from './motion';
import type { Quality } from './quality';

export interface ViewOptions {
  /** Simple (the default, as before W1), Standard or Detailed. See quality.ts. */
  quality?: Quality;
  /** Given only for Detailed: loads a GLB (the web page passes a loader; the app's offline view does not). */
  loadModel?: (url: string) => Promise<Object3D>;
  /** Frame times of the opening camera move, so the page can step down a level on a slow phone. */
  onFrames?: (frameMs: number[]) => void;
  /** Smooth movement (W1.2). Off when the device asks to reduce motion: then every change is instant. */
  motion?: boolean;
  /** Told when the camera zooms to a part ("Look closer") and when it goes back to the bench (null). */
  onFocus?: (id: string | null) => void;
}

/** A running animation: called every frame with the time; returns false when it has finished. */
type Animation = (now: number) => boolean;

type Material = MeshLambertMaterial | MeshStandardMaterial;
/** The opening move: the camera swings in to the bench. Its frames are timed to judge the phone. */
const SETTLE_FRAMES = 24;
const SETTLE_YAW = 0.35;

/** `smooth`: more segments, because realistic lighting shows the facets of a 16-sided cylinder. */
const geometry = (s: Shape, smooth: boolean): BufferGeometry => {
  const k = smooth ? 2 : 1;
  switch (s[0]) {
    case 'box': return new BoxGeometry(s[1], s[2], s[3]);
    case 'cyl': return new CylinderGeometry(s[1], s[2], s[3], 16 * k);
    case 'torus': return new TorusGeometry(s[1], s[2], 8 * k, 24 * k);
    case 'sphere': return new SphereGeometry(s[1], 16 * k, 12 * k);
    case 'cone': return new ConeGeometry(s[1], s[2], 16 * k);
    case 'dome': {
      const [a, h] = [s[1], s[2]];
      const r = (a * a + h * h) / (2 * h);
      const g = new SphereGeometry(r, 32 * k, 8 * k, 0, Math.PI * 2, 0, Math.asin(Math.min(1, a / r)));
      g.translate(0, -(r - h), 0);
      return g;
    }
    case 'rbox': return new RoundedBoxGeometry(s[1], s[2], s[3], smooth ? 4 : 2, Math.min(s[4], s[1] / 2, s[2] / 2, s[3] / 2));
  }
};

type Built = { node: PropNode; obj: Object3D; mesh: Mesh | null; hull?: Mesh; ring?: Mesh; move?: number; decal?: Mesh; tex?: string; wire?: Mesh };

/** R1: does this prop ever show a picture (in its own look or any rule)? */
const hasTex = (n: PropNode) => !!n.tex || (n.when ?? []).some((w) => w.tex !== undefined);

/** R1: a flat face just above the top (or in front of the front) of a shape, carrying its picture. */
function decalFor(node: PropNode): Mesh | null {
  const s = node.s;
  if (!s) return null;
  const front = node.face === 'front';
  const side = node.face === 'side';
  const bottom = node.face === 'bottom';
  let geo: BufferGeometry;
  let w = 1;
  let d = 1;
  let off = 0;
  if (s[0] === 'box' || s[0] === 'rbox') {
    const inset = s[0] === 'rbox' ? Math.min(s[4] * 1.2, s[1] * 0.2, s[3] * 0.2) : 0;
    [w, d] = side ? [s[3] - inset, s[2] - inset] : front ? [s[1] - inset, s[2] - inset] : [s[1] - inset, s[3] - inset];
    off = (side ? s[1] : front ? s[3] : s[2]) / 2 + 0.00025;
    geo = new PlaneGeometry(w, d);
  } else if (s[0] === 'cyl') {
    w = d = s[1] * 2;
    off = s[3] / 2 + 0.00025;
    geo = new CircleGeometry(s[1] * 0.98, 32);
  } else return null;
  const mat = new MeshStandardMaterial({ roughness: 0.55, metalness: 0.05, transparent: true, polygonOffset: true, polygonOffsetFactor: -2 });
  const m = new Mesh(geo, mat);
  if (bottom) { m.rotation.x = Math.PI / 2; m.position.set(0, -off, 0); } else if (side) { m.rotation.y = Math.PI / 2; m.position.set(off, 0, 0); } else if (front) m.position.set(0, 0, off); else { m.rotation.x = -Math.PI / 2; m.position.set(0, off, 0); }
  m.userData.aspect = w / d;
  return m;
}
/** A soft round dot, drawn once at runtime, so particles look like smoke and sparks rather than squares. */
let dot: CanvasTexture | null = null;
function softDot(): CanvasTexture {
  if (dot) return dot;
  const c = document.createElement('canvas');
  c.width = c.height = 32;
  const g = c.getContext('2d')!;
  const r = g.createRadialGradient(16, 16, 0, 16, 16, 16);
  r.addColorStop(0, 'rgba(255,255,255,1)');
  r.addColorStop(0.4, 'rgba(255,255,255,0.6)');
  r.addColorStop(1, 'rgba(255,255,255,0)');
  g.fillStyle = r;
  g.fillRect(0, 0, 32, 32);
  dot = new CanvasTexture(c);
  return dot;
}

/** The outline of the tool in your hand: a slightly larger copy, inside out, in bright green. */
const HULL = new MeshBasicMaterial({ color: 0x84cc16, side: BackSide });
/** Guided mode (W8): an amber outline round the part to use next. */
const RING = new MeshBasicMaterial({ color: 0xf59e0b, side: BackSide, transparent: true, opacity: 0.95 });

/**
 * Draws any kit scene in real-time 3D (three.js), for the web simulator and the app's offline 3D view.
 * Renders only when something changes (cool budget phones, long batteries). Drag to look around, tap to use.
 */
export class SceneView {
  private renderer: WebGLRenderer;
  private camera = new PerspectiveCamera(42, 1, 0.1, 30);
  private scene = new Scene();
  private built: Built[] = [];
  private wires: Built[] = [];
  private flashLight = new PointLight(0xffa040, 0, 3);
  private readonly quality: Quality;
  private yaw = 0;
  private zoom = 1;
  private settleFrame = 0;
  private pumpFrame = 0;
  private readonly animations = new Set<Animation>();
  private readonly motion: boolean;
  private readonly onFocus?: (id: string | null) => void;
  /** Where the camera looks, and how far in (1 = the whole bench). Both move smoothly. */
  private camAt: Vec3;
  private camScale = 1;
  private focusMode = false;
  private focused: string | null = null;
  private applied = false;
  private moves = 0;
  private state: Record<string, string> = {};
  private holding: string | null = null;
  private guided: string | null = null;
  private resize: ResizeObserver;
  private down: { x: number; y: number; yaw: number } | null = null;
  private moved = false;
  private readonly cleanup: () => void;
  private readonly canvas: HTMLCanvasElement;
  private readonly def: SceneDef;
  private readonly onTap: (id: string) => void;

  constructor(canvas: HTMLCanvasElement, def: SceneDef, onTap: (id: string) => void, options: ViewOptions = {}) {
    this.canvas = canvas;
    this.def = def;
    this.onTap = onTap;
    this.quality = options.quality ?? 'simple';
    this.motion = options.motion ?? !prefersReducedMotion();
    this.onFocus = options.onFocus;
    this.camAt = [...def.camera.at];
    const real = this.quality !== 'simple';
    // Mobile GPUs draw tiles, so antialiasing is close to free there; Simple keeps the old, lightest setup.
    this.renderer = new WebGLRenderer({ canvas, antialias: real, powerPreference: real ? 'default' : 'low-power' });
    this.renderer.setPixelRatio(Math.min(window.devicePixelRatio, this.quality === 'detailed' || this.quality === 'cinematic' ? 2 : 1.5));
    this.scene.background = new Color(def.background ?? 0xe9eef2);
    this.flashLight.position.set(...def.light);
    if (real) this.studio(); else this.flat();
    this.scene.add(this.flashLight);
    for (const n of def.props) this.scene.add(this.build(n, null));
    if (options.loadModel && this.quality !== 'simple' && this.quality !== 'standard') void this.loadModels(options.loadModel);

    this.resize = new ResizeObserver(() => this.fit());
    this.resize.observe(canvas);
    const onDown = (e: PointerEvent) => { this.down = { x: e.clientX, y: e.clientY, yaw: this.yaw }; this.moved = false; canvas.setPointerCapture(e.pointerId); };
    const onMove = (e: PointerEvent) => {
      if (!this.down) return;
      const dx = e.clientX - this.down.x;
      if (Math.abs(dx) + Math.abs(e.clientY - this.down.y) > 8) this.moved = true;
      if (this.moved) { this.yaw = Math.max(-1, Math.min(1, this.down.yaw - dx / 250)); this.render(); }
    };
    const onUp = (e: PointerEvent) => { if (this.down && !this.moved) this.pick(e); this.down = null; };
    const onWheel = (e: WheelEvent) => { e.preventDefault(); this.zoom = Math.max(0.7, Math.min(1.4, this.zoom + e.deltaY / 1000)); this.render(); };
    canvas.addEventListener('pointerdown', onDown);
    canvas.addEventListener('pointermove', onMove);
    canvas.addEventListener('pointerup', onUp);
    canvas.addEventListener('wheel', onWheel, { passive: false });
    this.cleanup = () => {
      canvas.removeEventListener('pointerdown', onDown);
      canvas.removeEventListener('pointermove', onMove);
      canvas.removeEventListener('pointerup', onUp);
      canvas.removeEventListener('wheel', onWheel);
    };
    this.fit();
    this.settle(options.onFrames);
  }

  /** One loop draws every running animation, and stops when none is left (so an idle bench costs nothing). */
  private animate(a: Animation) {
    this.animations.add(a);
    if (this.pumpFrame) return;
    const pump = () => {
      const now = performance.now();
      for (const x of [...this.animations]) if (!x(now)) this.animations.delete(x);
      this.render();
      this.pumpFrame = this.animations.size ? requestAnimationFrame(pump) : 0;
    };
    this.pumpFrame = requestAnimationFrame(pump);
  }

  /** Runs `step` from 0 to 1 over `ms` (instantly without motion). */
  private tween(ms: number, step: (t: number) => void, done?: () => void) {
    if (!this.motion || ms <= 0) { step(1); done?.(); this.render(); return; }
    const start = performance.now();
    this.animate((now) => {
      const t = Math.min(1, (now - start) / ms);
      step(t);
      if (t >= 1) done?.();
      return t < 1;
    });
  }

  /** Moves the camera to aim at `at`, `scale` of the bench distance away. */
  private flyTo(at: Vec3, scale: number, ms = 600) {
    const fromAt = this.camAt;
    const fromScale = this.camScale;
    this.tween(ms, (t) => {
      const k = easeInOut(t);
      this.camAt = [0, 1, 2].map((i) => fromAt[i]! + (at[i]! - fromAt[i]!) * k) as Vec3;
      this.camScale = fromScale + (scale - fromScale) * k;
    });
  }

  /** "Look closer": while on, the next tap zooms to that part instead of using it. */
  setFocusMode(on: boolean) { this.focusMode = on; }

  /** Zooms to every visible piece of a prop, or back to the whole bench (null). */
  focus(id: string | null) {
    this.focusMode = false;
    if (id === null) {
      if (this.focused === null) return;
      this.focused = null;
      this.flyTo([...this.def.camera.at], 1);
      this.onFocus?.(null);
      return;
    }
    const box = new Box3();
    this.scene.traverse((o) => { if (o.userData.id === id && o instanceof Mesh && o.visible) box.expandByObject(o); });
    if (box.isEmpty()) return;
    const c = this.def.camera;
    const { at, scale } = closeUp(box.min.toArray() as Vec3, box.max.toArray() as Vec3, Math.hypot(c.dist, c.height - c.at[1]));
    this.focused = id;
    this.flyTo(at, scale);
    this.onFocus?.(id);
  }

  /** Simple: the light setup from before W1 (flat colours, no shadows). */
  private flat() {
    this.scene.add(new HemisphereLight(0xffffff, 0x8899aa, 1.6));
    const sun = new DirectionalLight(0xffffff, 1.4);
    sun.position.set(1.5, 3, 2);
    this.scene.add(sun);
  }

  /** Standard and Detailed: a studio. Reflections come from a room built in code, so nothing is downloaded. */
  private studio() {
    const r = this.renderer;
    r.toneMapping = NeutralToneMapping; // keeps product colours true (ACES fades them)
    r.toneMappingExposure = 0.88;
    r.shadowMap.enabled = true;
    r.shadowMap.type = PCFShadowMap;
    const pmrem = new PMREMGenerator(r);
    this.scene.environment = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
    this.scene.environmentIntensity = 0.45;
    pmrem.dispose();
    this.scene.add(new HemisphereLight(0xffffff, 0x667788, 0.35));
    const key = new DirectionalLight(0xfff4e6, 2.4);
    const [x, y, z] = this.def.camera.at;
    // Low enough that even flat parts on the bench throw a shadow you can see.
    key.position.set(x + 1.8, y + 1.7, z + 1.3);
    key.target.position.set(x, y, z);
    key.castShadow = true;
    const size = this.quality === 'standard' ? 1024 : 2048;
    key.shadow.mapSize.set(size, size);
    key.shadow.radius = 4;
    key.shadow.bias = -0.0004;
    key.shadow.normalBias = 0.01;
    const cam = key.shadow.camera;
    cam.left = -1.4; cam.right = 1.4; cam.top = 1.4; cam.bottom = -1.4; cam.near = 0.5; cam.far = 6;
    const fill = new DirectionalLight(0xdbe8ff, 0.45);
    fill.position.set(x - 1.5, y + 1, z + 1);
    this.scene.add(key, key.target, fill);
    if (this.quality === 'cinematic') this.cinematic(key, [x, y, z]);
  }

  /**
   * Cinematic (Sprint C1.1): film lighting on the same scene. A warmer, lower key with soft shadows, a cool rim
   * light from behind that outlines every part, a pool of light on the work area, and haze that fades the room
   * behind the bench. All code: nothing is downloaded.
   */
  private cinematic(key: DirectionalLight, at: Vec3) {
    const [x, y, z] = at;
    const r = this.renderer;
    r.shadowMap.type = PCFSoftShadowMap;
    r.toneMappingExposure = 0.95;
    key.color.setHex(0xffe2c2);
    key.intensity = 2.1;
    key.position.set(x + 2.1, y + 1.3, z + 1.1);
    this.scene.environmentIntensity = 0.32;
    const rim = new DirectionalLight(0x9cc4ff, 2.6);
    rim.position.set(x - 0.6, y + 1.2, z - 2.2);
    rim.target.position.set(x, y, z);
    const pool = new SpotLight(0xfff1dc, 9, 4.5, 0.55, 0.65, 1.6);
    pool.position.set(x, y + 1.9, z + 0.3);
    pool.target.position.set(x, y, z);
    pool.castShadow = false;
    this.scene.add(rim, rim.target, pool, pool.target);
    const bg = this.scene.background instanceof Color ? this.scene.background.clone() : new Color(0xe9eef2);
    // A darker room so the lit bench stands out, fading into haze.
    this.scene.background = bg.multiplyScalar(0.42);
    this.scene.fog = new Fog(this.scene.background.getHex(), this.def.camera.dist * 1.25, this.def.camera.dist * 3.2);
  }

  /**
   * The opening fly-in: the camera swings and comes in to the bench. Its frames are timed, so a slow phone can step
   * down a look. Without motion the camera stays put while the frames are timed. Drawing only on change (and during
   * animations) keeps phones cool the rest of the time.
   */
  private settle(onFrames?: (frameMs: number[]) => void) {
    const frames: number[] = [];
    let last = performance.now();
    let n = 0;
    const tick = () => {
      const now = performance.now();
      if (n > 0) frames.push(now - last);
      last = now;
      n += 1;
      if (this.motion) {
        const k = 1 - easeOut(Math.min(1, n / SETTLE_FRAMES));
        this.yaw = SETTLE_YAW * k;
        this.camScale = 1 + (FLY_IN_SCALE - 1) * k;
      }
      this.render();
      if (n <= SETTLE_FRAMES) this.settleFrame = requestAnimationFrame(tick);
      else onFrames?.(frames);
    };
    this.settleFrame = requestAnimationFrame(tick);
  }

  private build(node: PropNode, parentId: string | null): Object3D {
    const id = node.id ?? parentId;
    let obj: Object3D;
    let mesh: Mesh | null = null;
    if (node.s) {
      const see = node.see ? { transparent: true, opacity: 1 - node.see, depthWrite: false } : {};
      const color = node.c ?? 0x9aa5b1;
      const material: Material = this.quality === 'simple'
        ? new MeshLambertMaterial({ color, ...see })
        : new MeshStandardMaterial({ color, ...FINISHES[finishOf(node)], ...see });
      mesh = new Mesh(geometry(node.s, this.quality !== 'simple'), material);
      if (this.quality !== 'simple') { mesh.receiveShadow = true; mesh.castShadow = !node.see; }
      obj = mesh;
    } else {
      obj = new Group();
    }
    if (id) obj.userData.id = id;
    for (const k of node.kids ?? []) obj.add(this.build(k, id));
    const b: Built = { node, obj, mesh };
    if (hasTex(node)) {
      const decal = decalFor(node);
      if (decal) { if (id) decal.userData.id = id; decal.receiveShadow = this.quality !== 'simple'; obj.add(decal); b.decal = decal; }
    }
    if (node.wire) {
      const wire = new Mesh(new BufferGeometry(), new MeshStandardMaterial({ color: node.wire.c, roughness: 0.6 }));
      wire.raycast = () => undefined;
      this.scene.add(wire);
      b.wire = wire;
      this.wires.push(b);
    }
    this.built.push(b);
    this.place(b);
    return obj;
  }

  /** Puts a prop in its look for the state: at once, or (after the first time) moving there smoothly. */
  private place(b: Built, smooth = false) {
    const l = look(b.node, this.state);
    const held = this.holding !== null && b.obj.userData.id === this.holding;
    const m = b.mesh ? (b.mesh.material as Material) : null;
    if (m) {
      m.emissive.setHex(held ? 0x335500 : l.glow);
      // Screens and lamps glow brighter in the realistic looks, so they still read as lit.
      if (m instanceof MeshStandardMaterial) m.emissiveIntensity = held ? 0.8 : l.glow ? 2.2 : 1;
    }
    this.outline(b, held);
    this.ringed(b, !held && this.guided !== null && b.obj.userData.id === this.guided);
    if (b.decal && b.tex !== l.tex) {
      b.tex = l.tex;
      const t = l.tex ? textureFor(l.tex, b.decal.userData.aspect as number, this.quality === 'simple' ? 256 : 512) : null;
      const dm = b.decal.material as MeshStandardMaterial;
      dm.map = t;
      dm.needsUpdate = true;
      b.decal.visible = !!t && !b.decal.userData.modelled; // C2: a model brings its own surface
      if (l.tex?.startsWith('lcd:') || l.tex?.startsWith('screen')) { dm.emissive.setHex(0xffffff); dm.emissiveMap = t; dm.emissiveIntensity = l.tex.startsWith('lcd:') ? 0.35 : 0.9; }
    }

    const o = b.obj;
    const toQ = new Quaternion().setFromEuler(new Euler(...l.r));
    const fromP = o.position.clone();
    const fromQ = o.quaternion.clone();
    const fromC = m && l.c !== undefined ? m.color.getHex() : null;
    const moving = !fromP.equals(new Vector3(...l.p)) || !fromQ.equals(toQ);
    const appearing = l.v && !o.visible;
    const leaving = !l.v && o.visible;
    if (!smooth || !this.motion || (!moving && !appearing && !leaving && (fromC === null || fromC === l.c))) {
      o.position.set(...l.p);
      o.quaternion.copy(toQ);
      o.visible = l.v;
      o.scale.setScalar(1);
      if (m && l.c !== undefined) m.color.setHex(l.c);
      return;
    }
    const token = (b.move = ++this.moves); // a newer change to the same prop takes over
    const toP = new Vector3(...l.p);
    if (appearing) { o.visible = true; o.scale.setScalar(0.001); }
    this.tween(b.node.t ?? MOVE_MS, (t) => {
      if (b.move !== token) return;
      const k = easeInOut(t);
      o.position.lerpVectors(fromP, toP, k);
      o.quaternion.slerpQuaternions(fromQ, toQ, k);
      // R1: a screw turns as it comes out (or goes in).
      if (l.spin) o.quaternion.multiply(new Quaternion().setFromAxisAngle(new Vector3(0, 1, 0), (1 - k) * l.spin * Math.PI * 2));
      if (appearing) o.scale.setScalar(Math.max(0.001, easeOutBack(t)));
      if (leaving) o.scale.setScalar(Math.max(0.001, 1 - easeInOut(t)));
      if (m && fromC !== null && l.c !== undefined) m.color.setHex(lerpHex(fromC, l.c, k));
    }, () => { if (b.move === token && leaving) { o.visible = false; o.scale.setScalar(1); } });
  }

  /** The bright outline on the tool in your hand (made the first time it is held). */
  private outline(b: Built, on: boolean) {
    if (!b.mesh) return;
    if (on && !b.hull) {
      b.hull = new Mesh(b.mesh.geometry, HULL);
      b.hull.scale.setScalar(1.12);
      b.hull.userData.id = b.obj.userData.id;
      b.hull.raycast = () => undefined; // the outline is never what you tap
      b.mesh.add(b.hull);
    }
    if (b.hull) b.hull.visible = on;
  }

  private ringed(b: Built, on: boolean) {
    if (!b.mesh) return;
    if (on && !b.ring) {
      b.ring = new Mesh(b.mesh.geometry, RING);
      b.ring.scale.setScalar(1.18);
      b.ring.userData.id = b.obj.userData.id;
      b.ring.raycast = () => undefined;
      b.mesh.add(b.ring);
    }
    if (b.ring) b.ring.visible = on;
  }

  /** Guided mode (W8): outline the part to use next (null: none), and pulse it gently when motion is allowed. */
  guide(id: string | null) {
    if (this.guided === id) return;
    this.guided = id;
    for (const b of this.built) this.ringed(b, !(this.holding !== null && b.obj.userData.id === this.holding) && id !== null && b.obj.userData.id === id);
    if (id !== null && this.motion) {
      const until = performance.now() + 5000; // a few pulses to catch the eye, then steady (saves the phone's battery)
      this.animate((now) => {
        if (this.guided !== id) return false;
        const on = now < until;
        RING.opacity = on ? 0.55 + 0.4 * (0.5 + 0.5 * Math.sin(now / 260)) : 0.95;
        return on;
      });
    } else RING.opacity = 0.95;
    this.render();
  }

  /** The Detailed look: swap shapes for small models where the scene has them (shapes stay if a model fails). */
  private async loadModels(loadModel: (url: string) => Promise<Object3D>) {
    const withModels = this.built.filter((b) => b.node.model && b.mesh);
    if (withModels.length === 0) return;
    try {
      await Promise.all(withModels.map(async (b) => {
        const model = await loadModel(`/scenes/models/${b.node.model}`);
        if (b.node.fit && (b.node.fitBox || b.node.s)) this.fitModel(model, b.node.fit, b.node.fitBox ?? shapeSize(b.node.s!), b.node.fitAt ?? [0, 0, 0], b.node.fitStretch);
        (b.mesh!.material as Material).visible = false;
        if (b.decal) { b.decal.userData.modelled = true; b.decal.visible = false; }
        // The model replaces the prop's fixed decoration too (a handle, a screen); parts that change with the state stay.
        for (const k of b.node.kids ?? []) if (!k.when?.length) for (const x of this.built) if (x.node === k && x.mesh) (x.mesh.material as Material).visible = false;
        model.traverse((o) => { o.userData.id = b.obj.userData.id; if (o instanceof Mesh) { o.castShadow = true; o.receiveShadow = true; } });
        b.obj.add(model);
      }));
    } catch { /* stay simple */ }
    this.render();
  }

  /** C2: turn a bought model, scale it evenly to fill the prop's shape and centre it there. */
  private fitModel(model: Object3D, turn: [number, number, number], box: [number, number, number], at: [number, number, number], stretch = false) {
    // The turn goes on an inner group and the size on an outer one, so a stretch follows the box's axes, not the model's.
    const wrap = new Group();
    while (model.children.length) wrap.add(model.children[0]!);
    wrap.rotation.set(...turn);
    const outer = new Group();
    outer.add(wrap);
    model.add(outer);
    model.updateMatrixWorld(true);
    const bounds = new Box3().setFromObject(outer);
    const size = bounds.getSize(new Vector3());
    const k = fitScales([size.x, size.y, size.z], box, stretch);
    const centre = bounds.getCenter(new Vector3());
    outer.scale.set(...k);
    outer.position.set(-centre.x * k[0] + at[0], -centre.y * k[1] + at[1], -centre.z * k[2] + at[2]);
  }

  /** Match the scenario state: every prop takes its look for the state; the held object glows. */
  apply(state: Record<string, string>, holding: string | null) {
    this.state = state;
    this.holding = holding;
    for (const b of this.built) this.place(b, this.applied);
    this.applied = true;
    this.render();
  }

  /** A consequence you can see: a shower of sparks, a blue static crackle, a red flash for beeps and alarms. */
  flash(kind: SimEffect) {
    if (kind === 'none' || kind === 'customer') return;
    const color = kind === 'static' ? 0x60a5fa : kind === 'beep' ? 0xff3030 : kind === 'smoke' ? 0xff7a1a : 0xffb347;
    this.flashLight.color.setHex(color);
    const until = performance.now() + (kind === 'smoke' ? 2000 : 700);
    this.animate((now) => {
      const left = until - now;
      // Without motion: one steady flash instead of flicker.
      const peak = kind === 'smoke' ? 1.6 : 6; // a smouldering glow, not a flash
      this.flashLight.intensity = left > 0 ? (this.motion ? peak * (0.5 + 0.5 * Math.sin(left / 30)) : peak * 0.7) : 0;
      return left > 0;
    });
    if (kind === 'beep' || !this.motion) return;
    if (kind === 'smoke') this.burst(0x9ca3af, 60, 'rise');
    else this.burst(color, kind === 'spark' ? 40 : 24, kind === 'spark' ? 'fall' : 'crackle');
  }

  /** Particles from where the trouble is: sparks fall, static crackles, smoke rises and spreads. */
  private burst(color: number, count: number, how: 'fall' | 'crackle' | 'rise') {
    const falling = how === 'fall';
    const rising = how === 'rise';
    // Smoke starts low, from the part itself; sparks and static start where the effect light is.
    const at: Vec3 = rising ? [this.def.light[0], this.def.light[1] - 0.04, this.def.light[2]] : [...this.def.light];
    const pos = new Float32Array(count * 3);
    const spread = rising ? 0.12 : 0.9;
    const vel = Array.from({ length: count }, () => [(Math.random() - 0.5) * spread, rising ? 0.12 + Math.random() * 0.18 : Math.random() * (falling ? 0.9 : 0.4), (Math.random() - 0.5) * spread]);
    for (let i = 0; i < count; i++) pos.set(at, i * 3);
    const geo = new BufferGeometry();
    geo.setAttribute('position', new BufferAttribute(pos, 3));
    const mat = rising
      ? new PointsMaterial({ color, size: 0.05, map: softDot(), transparent: true, opacity: 0.7, depthWrite: false })
      : new PointsMaterial({ color, size: falling ? 0.024 : 0.016, map: softDot(), transparent: true, blending: AdditiveBlending, depthWrite: false });
    const points = new Points(geo, mat);
    points.raycast = () => undefined;
    this.scene.add(points);
    const start = performance.now();
    let last = start;
    this.animate((now) => {
      const dt = Math.min(0.05, (now - last) / 1000);
      last = now;
      for (let i = 0; i < count; i++) {
        const v = vel[i]!;
        if (falling) v[1]! -= 2.4 * dt;
        else if (rising) { v[0]! *= 1.02; v[2]! *= 1.02; } // smoke slows its climb and spreads
        else { v[0]! += (Math.random() - 0.5) * 0.6; v[2]! += (Math.random() - 0.5) * 0.6; }
        pos[i * 3]! += v[0]! * dt; pos[i * 3 + 1]! += v[1]! * dt; pos[i * 3 + 2]! += v[2]! * dt;
      }
      geo.attributes.position!.needsUpdate = true;
      const life = rising ? 2200 : 800;
      const t = (now - start) / life;
      mat.opacity = Math.max(0, (rising ? 0.7 : 1) * (1 - t));
      if (rising) mat.size = 0.05 + t * 0.08;
      if (t < 1) return true;
      this.scene.remove(points); geo.dispose(); mat.dispose();
      return false;
    });
  }

  /** W5.2: the same scene, placed on a real table (see ar.ts). The normal view comes back when AR ends. */
  async startAr(overlay: HTMLElement, onPlaced: () => void, onEnd: () => void): Promise<{ end: () => void }> {
    const { startAr } = await import('./ar');
    const shown = (o: Object3D | null): boolean => { for (let x = o; x; x = x.parent) if (!x.visible) return false; return true; };
    return startAr({
      renderer: this.renderer, scene: this.scene, overlay, onTap: this.onTap, onPlaced,
      pickable: (o) => (shown(o) && o.userData.id ? String(o.userData.id) : null),
      onEnd: () => { onEnd(); this.fit(); },
    });
  }

  private pick(e: PointerEvent) {
    const r = this.canvas.getBoundingClientRect();
    const ray = new Raycaster();
    ray.setFromCamera(new Vector2(((e.clientX - r.left) / r.width) * 2 - 1, -((e.clientY - r.top) / r.height) * 2 + 1), this.camera);
    // The nearest visible thing wins, so you cannot reach through a wall or a case.
    const shown = (o: Object3D | null): boolean => { for (let x = o; x; x = x.parent) if (!x.visible) return false; return true; };
    const hit = ray.intersectObjects(this.scene.children, true).find((h) => shown(h.object) && (h.object as Mesh).material && ((h.object as Mesh).material as Material).visible !== false);
    const id = hit?.object.userData.id;
    if (!id) return;
    if (this.focusMode) this.focus(String(id)); else this.onTap(String(id));
  }

  private fit() {
    const w = this.canvas.clientWidth || 1;
    const h = this.canvas.clientHeight || 1;
    this.renderer.setSize(w, h, false);
    this.camera.aspect = w / h;
    this.render();
  }

  /** R1: probe leads and cables, drawn from their fixed end to wherever the probe now is, with a little sag. */
  private drawWires() {
    for (const b of this.wires) {
      const w = b.node.wire!;
      const to = this.built.find((x) => x.node.id === w.to)?.obj;
      if (!to || !b.wire) continue;
      to.updateWorldMatrix(true, false);
      const end = to.localToWorld(new Vector3(...(w.end ?? [0, 0, 0])));
      const start = new Vector3(...w.from);
      const mid = start.clone().lerp(end, 0.5);
      mid.y = Math.min(start.y, end.y) - 0.04 - start.distanceTo(end) * 0.15;
      const curve = new CatmullRomCurve3([start, start.clone().lerp(mid, 0.5).setY(start.y - 0.01), mid, end.clone().lerp(mid, 0.4), end]);
      b.wire.geometry.dispose();
      b.wire.geometry = new TubeGeometry(curve, 40, 0.0028, 6, false);
      b.wire.visible = to.visible;
    }
  }

  private render() {
    if (this.wires.length) this.drawWires();
    const c = this.def.camera;
    // W10: on a tall phone screen don't pull all the way back to fit the bench's full width (it ends up tiny
    // with sky above it); crop the far edges a little instead: dragging turns the bench to see them.
    const dist = Math.max(c.dist, c.narrow / Math.max(this.camera.aspect, 0.92)) * this.zoom;
    const bench: Vec3 = [Math.sin(this.yaw) * dist, c.height, Math.cos(this.yaw) * dist];
    this.camera.position.set(...cameraPosition(bench, c.at, this.camAt, this.camScale));
    this.camera.lookAt(...this.camAt);
    this.camera.updateProjectionMatrix();
    this.renderer.render(this.scene, this.camera);
  }

  /**
   * V1: a JPEG of what is on screen now, for a reviewer's report. It draws the frame and reads it back in the same
   * task, so the drawing buffer need not be preserved (which would slow every frame).
   */
  snapshot(): string | null {
    try {
      this.render();
      return this.renderer.domElement.toDataURL('image/jpeg', 0.8);
    } catch {
      return null;
    }
  }

  dispose() {
    cancelAnimationFrame(this.pumpFrame);
    cancelAnimationFrame(this.settleFrame);
    this.animations.clear();
    this.resize.disconnect();
    this.cleanup();
    this.scene.environment?.dispose();
    this.renderer.dispose();
  }
}

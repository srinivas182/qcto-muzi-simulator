import {
  BoxGeometry, BufferGeometry, Color, ConeGeometry, CylinderGeometry, DirectionalLight, Group, HemisphereLight, Mesh, MeshLambertMaterial,
  MeshStandardMaterial, NeutralToneMapping, type Object3D, PCFShadowMap, PerspectiveCamera, PMREMGenerator, PointLight, Raycaster, Scene, SphereGeometry, TorusGeometry, Vector2, WebGLRenderer,
} from 'three';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';
import type { SimEffect } from '@simuwork/core';
import { FINISHES, finishOf, look, type PropNode, type SceneDef, type Shape } from './kit';
import type { Quality } from './quality';

export interface ViewOptions {
  /** Simple (the default, as before W1), Standard or Detailed. See quality.ts. */
  quality?: Quality;
  /** Given only for Detailed: loads a GLB (the web page passes a loader; the app's offline view does not). */
  loadModel?: (url: string) => Promise<Object3D>;
  /** Frame times of the opening camera move, so the page can step down a level on a slow phone. */
  onFrames?: (frameMs: number[]) => void;
}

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
  }
};

type Built = { node: PropNode; obj: Object3D; mesh: Mesh | null };

/**
 * Draws any kit scene in real-time 3D (three.js), for the web simulator and the app's offline 3D view.
 * Renders only when something changes (cool budget phones, long batteries). Drag to look around, tap to use.
 */
export class SceneView {
  private renderer: WebGLRenderer;
  private camera = new PerspectiveCamera(42, 1, 0.1, 30);
  private scene = new Scene();
  private built: Built[] = [];
  private flashLight = new PointLight(0xffa040, 0, 3);
  private readonly quality: Quality;
  private yaw = 0;
  private zoom = 1;
  private frame = 0;
  private settleFrame = 0;
  private flashUntil = 0;
  private state: Record<string, string> = {};
  private holding: string | null = null;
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
    const real = this.quality !== 'simple';
    // Mobile GPUs draw tiles, so antialiasing is close to free there; Simple keeps the old, lightest setup.
    this.renderer = new WebGLRenderer({ canvas, antialias: real, powerPreference: real ? 'default' : 'low-power' });
    this.renderer.setPixelRatio(Math.min(window.devicePixelRatio, this.quality === 'detailed' ? 2 : 1.5));
    this.scene.background = new Color(def.background ?? 0xe9eef2);
    this.flashLight.position.set(...def.light);
    if (real) this.studio(); else this.flat();
    this.scene.add(this.flashLight);
    for (const n of def.props) this.scene.add(this.build(n, null));
    if (options.loadModel && this.quality === 'detailed') void this.loadModels(options.loadModel);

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
    if (real) this.settle(options.onFrames); else options.onFrames?.([]);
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
    const size = this.quality === 'detailed' ? 2048 : 1024;
    key.shadow.mapSize.set(size, size);
    key.shadow.radius = 4;
    key.shadow.bias = -0.0004;
    key.shadow.normalBias = 0.01;
    const cam = key.shadow.camera;
    cam.left = -1.4; cam.right = 1.4; cam.top = 1.4; cam.bottom = -1.4; cam.near = 0.5; cam.far = 6;
    const fill = new DirectionalLight(0xdbe8ff, 0.45);
    fill.position.set(x - 1.5, y + 1, z + 1);
    this.scene.add(key, key.target, fill);
  }

  /** The opening camera move, timed frame by frame. Drawing only on change keeps phones cool the rest of the time. */
  private settle(onFrames?: (frameMs: number[]) => void) {
    const frames: number[] = [];
    let last = performance.now();
    let n = 0;
    this.yaw = SETTLE_YAW;
    const tick = () => {
      const now = performance.now();
      if (n > 0) frames.push(now - last);
      last = now;
      n += 1;
      const t = Math.min(1, n / SETTLE_FRAMES);
      this.yaw = SETTLE_YAW * (1 - t) * (1 - t) * (1 - t); // ease out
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
    this.built.push({ node, obj, mesh });
    this.place({ node, obj, mesh });
    return obj;
  }

  private place(b: Built) {
    const l = look(b.node, this.state);
    b.obj.position.set(...l.p);
    b.obj.rotation.set(...l.r);
    b.obj.visible = l.v;
    if (b.mesh) {
      const m = b.mesh.material as Material;
      if (l.c !== undefined) m.color.setHex(l.c);
      const held = this.holding !== null && b.obj.userData.id === this.holding;
      m.emissive.setHex(held ? 0x335500 : l.glow);
      // Screens and lamps glow brighter in the realistic looks, so they still read as lit.
      if (m instanceof MeshStandardMaterial) m.emissiveIntensity = held ? 0.8 : l.glow ? 2.2 : 1;
    }
  }

  /** The Detailed look: swap shapes for small models where the scene has them (shapes stay if a model fails). */
  private async loadModels(loadModel: (url: string) => Promise<Object3D>) {
    const withModels = this.built.filter((b) => b.node.model && b.mesh);
    if (withModels.length === 0) return;
    try {
      await Promise.all(withModels.map(async (b) => {
        const model = await loadModel(`/scenes/models/${b.node.model}`);
        (b.mesh!.material as Material).visible = false;
        model.traverse((o) => { o.userData.id = b.obj.userData.id; if (o instanceof Mesh) { o.castShadow = true; o.receiveShadow = true; } });
        b.obj.add(model);
      }));
    } catch { /* stay simple */ }
    this.render();
  }

  /** Match the scenario state: every prop takes its look for the state; the held object glows. */
  apply(state: Record<string, string>, holding: string | null) {
    this.state = state;
    this.holding = holding;
    for (const b of this.built) this.place(b);
    this.render();
  }

  /** A consequence you can see: sparks, a blue static crackle, a red flash for beeps and alarms. */
  flash(kind: SimEffect) {
    if (kind === 'none' || kind === 'customer') return;
    this.flashLight.color.setHex(kind === 'static' ? 0x60a5fa : kind === 'beep' ? 0xff3030 : 0xffa040);
    this.flashUntil = performance.now() + 700;
    const tick = () => {
      const left = this.flashUntil - performance.now();
      this.flashLight.intensity = left > 0 ? 6 * (0.5 + 0.5 * Math.sin(left / 30)) : 0;
      this.render();
      if (left > 0) this.frame = requestAnimationFrame(tick);
    };
    cancelAnimationFrame(this.frame);
    tick();
  }

  private pick(e: PointerEvent) {
    const r = this.canvas.getBoundingClientRect();
    const ray = new Raycaster();
    ray.setFromCamera(new Vector2(((e.clientX - r.left) / r.width) * 2 - 1, -((e.clientY - r.top) / r.height) * 2 + 1), this.camera);
    // The nearest visible thing wins, so you cannot reach through a wall or a case.
    const shown = (o: Object3D | null): boolean => { for (let x = o; x; x = x.parent) if (!x.visible) return false; return true; };
    const hit = ray.intersectObjects(this.scene.children, true).find((h) => shown(h.object) && (h.object as Mesh).material && ((h.object as Mesh).material as Material).visible !== false);
    const id = hit?.object.userData.id;
    if (id) this.onTap(String(id));
  }

  private fit() {
    const w = this.canvas.clientWidth || 1;
    const h = this.canvas.clientHeight || 1;
    this.renderer.setSize(w, h, false);
    this.camera.aspect = w / h;
    this.render();
  }

  private render() {
    const c = this.def.camera;
    const dist = Math.max(c.dist, c.narrow / this.camera.aspect) * this.zoom;
    this.camera.position.set(Math.sin(this.yaw) * dist, c.height, Math.cos(this.yaw) * dist);
    this.camera.lookAt(...c.at);
    this.camera.updateProjectionMatrix();
    this.renderer.render(this.scene, this.camera);
  }

  dispose() {
    cancelAnimationFrame(this.frame);
    cancelAnimationFrame(this.settleFrame);
    this.resize.disconnect();
    this.cleanup();
    this.scene.environment?.dispose();
    this.renderer.dispose();
  }
}

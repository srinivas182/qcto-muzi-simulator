import {
  BoxGeometry, BufferGeometry, Color, ConeGeometry, CylinderGeometry, DirectionalLight, Group, HemisphereLight, Mesh, MeshLambertMaterial, type Object3D,
  PerspectiveCamera, PointLight, Raycaster, Scene, SphereGeometry, TorusGeometry, Vector2, WebGLRenderer,
} from 'three';
import type { SimEffect } from '@simuwork/core';
import { look, type PropNode, type SceneDef, type Shape } from './kit';

const geometry = (s: Shape): BufferGeometry => {
  switch (s[0]) {
    case 'box': return new BoxGeometry(s[1], s[2], s[3]);
    case 'cyl': return new CylinderGeometry(s[1], s[2], s[3], 16);
    case 'torus': return new TorusGeometry(s[1], s[2], 8, 24);
    case 'sphere': return new SphereGeometry(s[1], 16, 12);
    case 'cone': return new ConeGeometry(s[1], s[2], 16);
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
  private yaw = 0;
  private zoom = 1;
  private frame = 0;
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

  /** `loadModel` is given only for the Detailed look (the web page passes a GLB loader; the app's offline view does not). */
  constructor(canvas: HTMLCanvasElement, def: SceneDef, onTap: (id: string) => void, loadModel?: (url: string) => Promise<Object3D>) {
    this.canvas = canvas;
    this.def = def;
    this.onTap = onTap;
    this.renderer = new WebGLRenderer({ canvas, antialias: false, powerPreference: 'low-power' });
    this.renderer.setPixelRatio(Math.min(window.devicePixelRatio, 1.5));
    this.scene.background = new Color(def.background ?? 0xe9eef2);
    this.scene.add(new HemisphereLight(0xffffff, 0x8899aa, 1.6));
    const sun = new DirectionalLight(0xffffff, 1.4);
    sun.position.set(1.5, 3, 2);
    this.flashLight.position.set(...def.light);
    this.scene.add(sun, this.flashLight);
    for (const n of def.props) this.scene.add(this.build(n, null));
    if (loadModel) void this.loadModels(loadModel);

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
  }

  private build(node: PropNode, parentId: string | null): Object3D {
    const id = node.id ?? parentId;
    let obj: Object3D;
    let mesh: Mesh | null = null;
    if (node.s) {
      mesh = new Mesh(geometry(node.s), new MeshLambertMaterial({ color: node.c ?? 0x9aa5b1, ...(node.see ? { transparent: true, opacity: 1 - node.see, depthWrite: false } : {}) }));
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
      const m = b.mesh.material as MeshLambertMaterial;
      if (l.c !== undefined) m.color.setHex(l.c);
      m.emissive.setHex(this.holding !== null && b.obj.userData.id === this.holding ? 0x335500 : l.glow);
    }
  }

  /** The Detailed look: swap shapes for small models where the scene has them (shapes stay if a model fails). */
  private async loadModels(loadModel: (url: string) => Promise<Object3D>) {
    const withModels = this.built.filter((b) => b.node.model && b.mesh);
    if (withModels.length === 0) return;
    try {
      await Promise.all(withModels.map(async (b) => {
        const model = await loadModel(`/scenes/models/${b.node.model}`);
        (b.mesh!.material as MeshLambertMaterial).visible = false;
        model.traverse((o) => { o.userData.id = b.obj.userData.id; });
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
    const hit = ray.intersectObjects(this.scene.children, true).find((h) => shown(h.object) && (h.object as Mesh).material && ((h.object as Mesh).material as MeshLambertMaterial).visible !== false);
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
    this.resize.disconnect();
    this.cleanup();
    this.renderer.dispose();
  }
}

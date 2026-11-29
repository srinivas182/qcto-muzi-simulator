/**
 * Models built in code (Sprint W1.3): our own licence, no download needed to make them.
 *
 * Each model sits exactly where the shape it replaces sits (same centre, same size, same orientation), so a scene
 * needs only `model: '<file>'` on the prop. Run `npm run models` to rebuild these and compress everything into
 * public/scenes/models/. Models from an artist or a CC0 library go straight into models-src/ as .glb instead,
 * with a manifest entry.
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { Document, NodeIO } from '@gltf-transform/core';
import { CylinderGeometry, ExtrudeGeometry, LatheGeometry, Shape, TorusGeometry, Vector2 } from 'three';
import { RoundedBoxGeometry } from 'three/examples/jsm/geometries/RoundedBoxGeometry.js';

/** Code-built sources are regenerated every run, so they live in models-src/built/ (not committed). */
const here = join(dirname(fileURLToPath(import.meta.url)), 'built');
mkdirSync(here, { recursive: true });

/** sRGB hex to the linear colour glTF expects. */
const linear = (hex) => [16, 8, 0].map((s) => { const c = ((hex >> s) & 0xff) / 255; return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4; });

/** One model: named parts, each a three.js geometry with its own finish. */
function model(file, parts) {
  const doc = new Document();
  const buffer = doc.createBuffer();
  const scene = doc.createScene(file);
  const root = doc.createNode(file.replace('.glb', ''));
  scene.addChild(root);
  for (const { name, geometry, color, roughness = 0.55, metallic = 0, opacity = 1, emissive } of parts) {
    const g = geometry;
    if (!g.attributes.normal) g.computeVertexNormals();
    const prim = doc.createPrimitive();
    const attr = (key, a) => prim.setAttribute(key, doc.createAccessor().setType(a.itemSize === 3 ? 'VEC3' : 'VEC2').setArray(new Float32Array(a.array)).setBuffer(buffer));
    attr('POSITION', g.attributes.position);
    attr('NORMAL', g.attributes.normal);
    if (g.index) prim.setIndices(doc.createAccessor().setType('SCALAR').setArray(new Uint32Array(g.index.array)).setBuffer(buffer));
    const mat = doc.createMaterial(name).setBaseColorFactor([...linear(color), opacity]).setRoughnessFactor(roughness).setMetallicFactor(metallic);
    if (opacity < 1) mat.setAlphaMode('BLEND');
    if (emissive) mat.setEmissiveFactor(linear(emissive));
    prim.setMaterial(mat);
    root.addChild(doc.createNode(name).setMesh(doc.createMesh(name).addPrimitive(prim)));
  }
  return { file, doc };
}

const moved = (g, x, y, z) => { g.translate(x, y, z); return g; };

/** Suction cup (replaces cyl r 0.035–0.04, h 0.03, with a 0.06 handle above): a soft bell, a stem and a pull ring. */
function suctionCup() {
  const bell = [[0, -0.015], [0.04, -0.015], [0.039, -0.012], [0.03, -0.004], [0.016, 0.008], [0.011, 0.015], [0, 0.015]].map(([x, y]) => new Vector2(x, y));
  const ring = new TorusGeometry(0.014, 0.0035, 12, 32);
  ring.rotateY(Math.PI / 2);
  return model('suction-cup.glb', [
    { name: 'cup', geometry: new LatheGeometry(bell, 48), color: 0x3b82f6, roughness: 0.35, opacity: 0.85 },
    { name: 'stem', geometry: moved(new CylinderGeometry(0.006, 0.008, 0.04, 24), 0, 0.034, 0), color: 0x1e3a8a, roughness: 0.4 },
    { name: 'ring', geometry: moved(ring, 0, 0.066, 0), color: 0x1e3a8a, roughness: 0.4 },
  ]);
}

/** Plastic spudger (replaces box 0.012 × 0.004 × 0.14 along z): a rounded grip that tapers to a thin flat blade. */
function spudger() {
  const s = new Shape();
  // Outline in x (width) and y (length); extruded 0.004 thick, then laid flat along z.
  s.moveTo(-0.006, -0.07);
  s.lineTo(0.006, -0.07);
  s.lineTo(0.006, 0.02);
  s.quadraticCurveTo(0.005, 0.05, 0.0025, 0.066);
  s.lineTo(-0.0025, 0.066);
  s.quadraticCurveTo(-0.005, 0.05, -0.006, 0.02);
  s.lineTo(-0.006, -0.07);
  const g = new ExtrudeGeometry(s, { depth: 0.003, bevelEnabled: true, bevelThickness: 0.0005, bevelSize: 0.0006, bevelSegments: 2, curveSegments: 12 });
  g.translate(0, 0, -0.0015);
  g.rotateX(-Math.PI / 2);
  return model('spudger.glb', [{ name: 'spudger', geometry: g, color: 0x111827, roughness: 0.5 }]);
}

/** USB power meter (replaces box 0.05 × 0.02 × 0.08, screen on top): a rounded case, a lit screen and a USB plug. */
function usbMeter() {
  const plug = moved(new RoundedBoxGeometry(0.014, 0.0055, 0.016, 2, 0.0008), 0, 0, -0.047);
  return model('usb-meter.glb', [
    { name: 'case', geometry: new RoundedBoxGeometry(0.05, 0.02, 0.08, 3, 0.004), color: 0xe5e7eb, roughness: 0.45 },
    { name: 'screen', geometry: moved(new RoundedBoxGeometry(0.035, 0.002, 0.025, 2, 0.0008), 0, 0.0105, -0.015), color: 0x0b3d2c, roughness: 0.15, emissive: 0x0a3a24 },
    { name: 'digits', geometry: moved(new RoundedBoxGeometry(0.024, 0.0006, 0.006, 1, 0.0002), 0, 0.0118, -0.017), color: 0x6ee7b7, emissive: 0x34d399 },
    { name: 'plug', geometry: plug, color: 0xc0c4c8, roughness: 0.25, metallic: 1 },
    { name: 'port', geometry: moved(new RoundedBoxGeometry(0.012, 0.004, 0.003, 1, 0.0005), 0, 0, 0.04), color: 0x111827 },
  ]);
}

/** Magnetic screw mat (replaces box 0.14 × 0.015 × 0.1): a rounded mat with a grid of numbered wells. */
function screwTray() {
  const parts = [{ name: 'mat', geometry: new RoundedBoxGeometry(0.14, 0.015, 0.1, 3, 0.004), color: 0xd1d5db, roughness: 0.35, metallic: 0.4 }];
  let n = 0;
  for (const x of [-0.045, -0.015, 0.015, 0.045]) for (const z of [-0.025, 0.02]) {
    parts.push({ name: `well-${++n}`, geometry: moved(new CylinderGeometry(0.011, 0.011, 0.0012, 32), x, 0.0076, z), color: 0x4b5563, roughness: 0.6 });
  }
  return model('screw-tray.glb', parts);
}

const io = new NodeIO();
for (const { file, doc } of [suctionCup(), spudger(), usbMeter(), screwTray()]) {
  const out = join(here, file);
  writeFileSync(out, await io.writeBinary(doc));
  console.log('made', file);
}

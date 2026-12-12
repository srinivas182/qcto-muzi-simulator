import { CanvasTexture, SRGBColorSpace } from 'three';

/**
 * R1 "Real workshop" (Srini and Muzi, 10 Dec 2026: "learners learn nothing looking at a box"): pictures painted in
 * code onto the faces of parts, so a board looks like a board, a battery carries its real label, a screw has a
 * Phillips head and a multimeter shows a live reading. Nothing is downloaded: every texture is drawn on a canvas
 * the first time a scene needs it, then reused.
 *
 * A name is `kind` or `kind:argument` (e.g. `chip:PMIC`, `lcd:19.24 V`). `aspect` is width / depth of the face, so
 * pictures are drawn at the right proportions rather than stretched.
 */
type Painter = (g: CanvasRenderingContext2D, w: number, h: number, arg: string) => void;

const cache = new Map<string, CanvasTexture>();

/** Seeded random numbers, so a board looks the same every time (and in every screenshot). */
function rand(seed: number) {
  let x = seed || 1;
  return () => ((x = (x * 16807) % 2147483647) - 1) / 2147483646;
}

const font = (px: number, weight = 600, family = 'Arial, Helvetica, sans-serif') => `${weight} ${Math.round(px)}px ${family}`;

function roundRect(g: CanvasRenderingContext2D, x: number, y: number, w: number, h: number, r: number) {
  g.beginPath();
  g.moveTo(x + r, y);
  g.arcTo(x + w, y, x + w, y + h, r);
  g.arcTo(x + w, y + h, x, y + h, r);
  g.arcTo(x, y + h, x, y, r);
  g.arcTo(x, y, x + w, y, r);
  g.closePath();
}

/** A black IC package with a laser-etched label and a pin-1 dot. */
function chip(g: CanvasRenderingContext2D, x: number, y: number, w: number, h: number, label: string, pins = true) {
  if (pins) {
    g.fillStyle = '#c9ccd1';
    const n = Math.max(3, Math.round(w / 9));
    for (let i = 0; i < n; i++) {
      const px = x + 4 + (i * (w - 8)) / (n - 1);
      g.fillRect(px - 1.5, y - 4, 3, 4);
      g.fillRect(px - 1.5, y + h, 3, 4);
    }
  }
  const grd = g.createLinearGradient(x, y, x + w, y + h);
  grd.addColorStop(0, '#24272c');
  grd.addColorStop(1, '#111316');
  g.fillStyle = grd;
  g.fillRect(x, y, w, h);
  g.fillStyle = 'rgba(255,255,255,0.08)';
  g.fillRect(x, y, w, 2);
  g.fillStyle = '#9aa0a8';
  g.font = font(Math.min(h * 0.28, w * 0.18), 600, 'monospace');
  g.textAlign = 'center';
  g.textBaseline = 'middle';
  g.fillText(label, x + w / 2, y + h / 2);
  g.beginPath();
  g.arc(x + 6, y + 6, 2.2, 0, Math.PI * 2);
  g.fillStyle = '#3a3f46';
  g.fill();
}

/** Copper traces between random pads: the busy look of a real board. */
function traces(g: CanvasRenderingContext2D, w: number, h: number, seed: number, colour: string, count: number) {
  const r = rand(seed);
  g.strokeStyle = colour;
  g.lineWidth = 1.4;
  for (let i = 0; i < count; i++) {
    let x = r() * w;
    let y = r() * h;
    g.beginPath();
    g.moveTo(x, y);
    for (let k = 0; k < 4; k++) {
      if (r() > 0.5) x += (r() - 0.5) * w * 0.25; else y += (r() - 0.5) * h * 0.25;
      g.lineTo(x, y);
    }
    g.stroke();
  }
}

/** Small passive parts (resistors, capacitors) scattered like on a real board. */
function passives(g: CanvasRenderingContext2D, w: number, h: number, seed: number, n: number) {
  const r = rand(seed);
  for (let i = 0; i < n; i++) {
    const x = r() * w;
    const y = r() * h;
    const vertical = r() > 0.5;
    const [a, b] = vertical ? [4, 8] : [8, 4];
    g.fillStyle = r() > 0.5 ? '#8a6d3b' : '#2b2b2b';
    g.fillRect(x, y, a, b);
    g.fillStyle = '#d7d9dc';
    if (vertical) { g.fillRect(x, y, a, 2); g.fillRect(x, y + b - 2, a, 2); } else { g.fillRect(x, y, 2, b); g.fillRect(x + a - 2, y, 2, b); }
  }
}

function silk(g: CanvasRenderingContext2D, text: string, x: number, y: number, px: number, colour = '#e8eaed') {
  g.fillStyle = colour;
  g.font = font(px, 600);
  g.textAlign = 'left';
  g.textBaseline = 'middle';
  g.fillText(text, x, y);
}

/** A board-to-board connector: a white or black socket with a row of gold contacts. */
function connector(g: CanvasRenderingContext2D, x: number, y: number, w: number, h: number, label?: string) {
  g.fillStyle = '#e9e5da';
  g.fillRect(x, y, w, h);
  g.fillStyle = '#c8a24a';
  const n = Math.max(4, Math.round(w / 5));
  for (let i = 0; i < n; i++) g.fillRect(x + 3 + (i * (w - 6)) / n, y + 3, Math.max(1.2, (w - 6) / n - 1.5), h - 6);
  if (label) silk(g, label, x, y - 8, 9);
}

/** Gold test pads with their names, where a technician puts the meter probes. */
function testPoint(g: CanvasRenderingContext2D, x: number, y: number, label: string) {
  g.beginPath();
  g.arc(x, y, 6, 0, Math.PI * 2);
  g.fillStyle = '#d4a63c';
  g.fill();
  g.strokeStyle = '#f6e7b4';
  g.lineWidth = 1;
  g.stroke();
  silk(g, label, x + 9, y, 10);
}

const painters: Record<string, Painter> = {
  /** A phone's logic board: dark solder mask, the processor and memory under shields, connectors and test pads. */
  'pcb-phone': (g, w, h, arg) => {
    g.fillStyle = '#0f2a1d';
    g.fillRect(0, 0, w, h);
    traces(g, w, h, 7, 'rgba(70,130,90,0.55)', 90);
    passives(g, w, h, 11, 160);
    // Shielded processor and memory, the biggest parts.
    g.fillStyle = '#b8bec6';
    roundRect(g, w * 0.08, h * 0.12, w * 0.4, h * 0.42, 6);
    g.fill();
    g.strokeStyle = '#8d949c';
    g.lineWidth = 2;
    g.stroke();
    for (let i = 0; i < 18; i++) { g.fillStyle = '#9aa1a9'; g.beginPath(); g.arc(w * 0.1 + (i % 6) * w * 0.065, h * 0.16 + Math.floor(i / 6) * h * 0.12, 2, 0, Math.PI * 2); g.fill(); }
    chip(g, w * 0.55, h * 0.12, w * 0.2, h * 0.17, 'PMIC');
    chip(g, w * 0.55, h * 0.36, w * 0.14, h * 0.13, 'CHG');
    chip(g, w * 0.76, h * 0.36, w * 0.14, h * 0.13, 'RF');
    connector(g, w * 0.08, h * 0.7, w * 0.3, h * 0.08, 'BATT');
    connector(g, w * 0.5, h * 0.7, w * 0.3, h * 0.08, 'LCD');
    testPoint(g, w * 0.12, h * 0.89, 'VBAT');
    testPoint(g, w * 0.42, h * 0.89, 'GND');
    testPoint(g, w * 0.68, h * 0.89, 'VBUS');
    silk(g, 'MAIN BOARD  REV 2.1', w * 0.08, h * 0.05, 12, '#9ad1ae');
    if (arg === 'wet') {
      // Water damage: white and green corrosion round the connectors.
      const r = rand(31);
      for (let i = 0; i < 40; i++) {
        g.fillStyle = r() > 0.4 ? 'rgba(230,240,225,0.75)' : 'rgba(80,170,120,0.7)';
        g.beginPath();
        g.arc(w * (0.1 + r() * 0.75), h * (0.62 + r() * 0.3), 2 + r() * 7, 0, Math.PI * 2);
        g.fill();
      }
    }
  },

  /** A lithium polymer pouch cell with its printed label. */
  battery: (g, w, h, arg) => {
    const swollen = arg.endsWith('swollen');
    const grd = g.createLinearGradient(0, 0, w, h);
    grd.addColorStop(0, swollen ? '#3a3a3e' : '#2b2d31');
    grd.addColorStop(0.5, swollen ? '#55555b' : '#35383d');
    grd.addColorStop(1, '#232528');
    g.fillStyle = grd;
    g.fillRect(0, 0, w, h);
    if (swollen) {
      const rg = g.createRadialGradient(w / 2, h / 2, 0, w / 2, h / 2, Math.min(w, h) * 0.55);
      rg.addColorStop(0, 'rgba(255,255,255,0.22)');
      rg.addColorStop(1, 'rgba(255,255,255,0)');
      g.fillStyle = rg;
      g.fillRect(0, 0, w, h);
    }
    const s = Math.min(w, h) / 13;
    g.fillStyle = '#e8eaed';
    g.font = font(s * 0.95, 700);
    g.textAlign = 'left';
    g.textBaseline = 'top';
    g.fillText('Li-ion Polymer Battery', w * 0.08, h * 0.1);
    g.font = font(s * 0.7, 500);
    (arg.startsWith('laptop') ? ['Rated 11.4 V  4900 mAh  56 Wh', '3 cells · Model LT-15B', 'Do not puncture, crush or heat'] : ['Rated 3.85 V  4000 mAh  15.4 Wh', 'Charge limit 4.40 V', 'Do not puncture, crush or heat']).forEach((t, i) => g.fillText(t, w * 0.08, h * 0.1 + s * 1.5 + i * s * 1.05));
    // Warning triangle and recycling mark.
    const tx = w * 0.12;
    const ty = h * 0.72;
    g.beginPath();
    g.moveTo(tx, ty);
    g.lineTo(tx + s * 1.2, ty + s * 2);
    g.lineTo(tx - s * 1.2, ty + s * 2);
    g.closePath();
    g.fillStyle = '#facc15';
    g.fill();
    g.fillStyle = '#111';
    g.font = font(s * 1.3, 800);
    g.textAlign = 'center';
    g.fillText('!', tx, ty + s * 0.6);
    g.strokeStyle = '#e8eaed';
    g.lineWidth = 2;
    g.beginPath();
    g.arc(w * 0.32, ty + s, s, 0, Math.PI * 1.7);
    g.stroke();
    g.font = font(s * 0.6, 500);
    g.textAlign = 'left';
    g.fillStyle = '#c9ccd1';
    g.fillText('Model BT-4000  Made in China', w * 0.45, ty + s * 0.6);
  },

  /** A Phillips screw head (top view): a domed silver head with a cross recess. */
  phillips: (g, w, h) => {
    const r = Math.min(w, h) / 2;
    const rg = g.createRadialGradient(w * 0.4, h * 0.38, r * 0.1, w / 2, h / 2, r);
    rg.addColorStop(0, '#f2f4f6');
    rg.addColorStop(0.7, '#a7adb4');
    rg.addColorStop(1, '#6b7178');
    g.fillStyle = rg;
    g.beginPath();
    g.arc(w / 2, h / 2, r * 0.98, 0, Math.PI * 2);
    g.fill();
    g.fillStyle = '#2d3136';
    g.fillRect(w / 2 - r * 0.12, h / 2 - r * 0.6, r * 0.24, r * 1.2);
    g.fillRect(w / 2 - r * 0.6, h / 2 - r * 0.12, r * 1.2, r * 0.24);
  },

  /** A phone screen: lock-screen clock and app icons, or what a fault looks like. */
  screen: (g, w, h, arg) => {
    if (arg === 'off' || arg === 'black') {
      const grd = g.createLinearGradient(0, 0, w, h);
      grd.addColorStop(0, '#15181d');
      grd.addColorStop(0.45, '#05060a');
      grd.addColorStop(0.55, '#20242b');
      grd.addColorStop(1, '#05060a');
      g.fillStyle = grd;
      g.fillRect(0, 0, w, h);
      return;
    }
    if (arg === 'logo') {
      g.fillStyle = '#000';
      g.fillRect(0, 0, w, h);
      g.fillStyle = '#f1f5f9';
      g.font = font(w * 0.09, 700);
      g.textAlign = 'center';
      g.textBaseline = 'middle';
      g.fillText('Starting…', w / 2, h / 2);
      return;
    }
    const grd = g.createLinearGradient(0, 0, w, h);
    grd.addColorStop(0, '#1d4ed8');
    grd.addColorStop(0.55, '#7c3aed');
    grd.addColorStop(1, '#db2777');
    g.fillStyle = grd;
    g.fillRect(0, 0, w, h);
    g.fillStyle = 'rgba(255,255,255,0.95)';
    g.font = font(w * 0.035, 600);
    g.textAlign = 'left';
    g.textBaseline = 'top';
    g.fillText('10:42', w * 0.06, h * 0.02);
    g.textAlign = 'right';
    g.fillText('5G  ▮▮▮  87%', w * 0.94, h * 0.02);
    g.textAlign = 'center';
    g.font = font(w * 0.2, 300);
    g.fillText('10:42', w / 2, h * 0.1);
    g.font = font(w * 0.045, 500);
    g.fillText('Thursday 10 December', w / 2, h * 0.24);
    const icons = ['#22c55e', '#f97316', '#0ea5e9', '#eab308', '#ef4444', '#a855f7', '#14b8a6', '#f43f5e', '#64748b', '#84cc16', '#06b6d4', '#f59e0b'];
    icons.forEach((c, i) => {
      const x = w * (0.1 + (i % 4) * 0.21);
      const y = h * (0.42 + Math.floor(i / 4) * 0.13);
      g.fillStyle = c;
      roundRect(g, x, y, w * 0.16, w * 0.16, w * 0.04);
      g.fill();
    });
    g.fillStyle = 'rgba(255,255,255,0.25)';
    roundRect(g, w * 0.05, h * 0.86, w * 0.9, h * 0.1, w * 0.06);
    g.fill();
    if (arg === 'lines') {
      ['#ef4444', '#22c55e', '#e879f9', '#38bdf8', '#facc15'].forEach((c, i) => { g.fillStyle = c; g.fillRect(w * (0.15 + i * 0.17), 0, w * 0.012, h); });
    }
    if (arg === 'cracked') {
      g.fillStyle = 'rgba(15,23,42,0.35)';
      g.fillRect(0, 0, w, h);
      const r = rand(5);
      const cx = w * 0.7;
      const cy = h * 0.3;
      g.strokeStyle = 'rgba(241,245,249,0.9)';
      for (let i = 0; i < 16; i++) {
        let x = cx;
        let y = cy;
        const a = (i / 16) * Math.PI * 2 + r() * 0.3;
        g.lineWidth = 1 + r() * 1.5;
        g.beginPath();
        g.moveTo(x, y);
        for (let k = 0; k < 6; k++) { x += Math.cos(a + (r() - 0.5) * 0.6) * w * 0.12; y += Math.sin(a + (r() - 0.5) * 0.6) * w * 0.12; g.lineTo(x, y); }
        g.stroke();
      }
      for (let ring = 1; ring <= 3; ring++) { g.beginPath(); g.arc(cx, cy, ring * w * 0.07, 0, Math.PI * 2); g.lineWidth = 0.8; g.stroke(); }
    }
  },

  /** A new screen assembly still in its protective film, with the peel tab. */
  'screen-part': (g, w, h) => {
    painters.screen!(g, w, h, 'off');
    g.fillStyle = 'rgba(147,197,253,0.18)';
    g.fillRect(0, 0, w, h);
    g.fillStyle = 'rgba(255,255,255,0.75)';
    g.font = font(w * 0.06, 700);
    g.textAlign = 'center';
    g.textBaseline = 'middle';
    g.fillText('NEW SCREEN', w / 2, h * 0.45);
    g.font = font(w * 0.04, 500);
    g.fillText('Peel film after testing', w / 2, h * 0.52);
    g.fillStyle = '#3b82f6';
    g.fillRect(w * 0.8, h * 0.02, w * 0.16, h * 0.05);
  },

  /** The back of a phone: dark glass with a soft sheen. */
  'phone-back': (g, w, h) => {
    const grd = g.createLinearGradient(0, 0, w, h);
    grd.addColorStop(0, '#2a3340');
    grd.addColorStop(0.5, '#151b23');
    grd.addColorStop(1, '#232b36');
    g.fillStyle = grd;
    g.fillRect(0, 0, w, h);
    g.fillStyle = 'rgba(255,255,255,0.35)';
    g.font = font(w * 0.05, 500);
    g.textAlign = 'center';
    g.fillText('Designed for repair', w / 2, h * 0.9);
  },

  /** A blue anti-static (ESD) work mat with a measuring grid. */
  'esd-mat': (g, w, h) => {
    g.fillStyle = '#1e5f8a';
    g.fillRect(0, 0, w, h);
    g.strokeStyle = 'rgba(255,255,255,0.13)';
    g.lineWidth = 1;
    const step = Math.min(w, h) / 16;
    for (let x = 0; x < w; x += step) { g.beginPath(); g.moveTo(x, 0); g.lineTo(x, h); g.stroke(); }
    for (let y = 0; y < h; y += step) { g.beginPath(); g.moveTo(0, y); g.lineTo(w, y); g.stroke(); }
    g.fillStyle = 'rgba(255,255,255,0.55)';
    g.font = font(step * 0.55, 700);
    g.textAlign = 'left';
    g.fillText('ESD SAFE WORK AREA  ·  WEAR YOUR WRIST STRAP', step * 0.5, h - step * 0.5);
  },

  /** A computer memory stick: green board, eight chips, gold contacts and its label; 'burnt' has a scorched chip. */
  ram: (g, w, h, arg) => {
    g.fillStyle = '#0f5132';
    g.fillRect(0, 0, w, h);
    traces(g, w, h * 0.78, 3, 'rgba(120,200,140,0.35)', 40);
    for (let i = 0; i < 8; i++) chip(g, w * (0.04 + i * 0.12), h * 0.18, w * 0.1, h * 0.38, 'D4', false);
    // Gold contacts along the bottom edge, with the off-centre notch.
    for (let x = w * 0.02; x < w * 0.98; x += w * 0.0115) {
      if (Math.abs(x - w * 0.56) < w * 0.012) continue;
      g.fillStyle = '#d4a63c';
      g.fillRect(x, h * 0.84, w * 0.008, h * 0.16);
    }
    g.fillStyle = '#e5e7eb';
    g.fillRect(w * 0.6, h * 0.62, w * 0.34, h * 0.17);
    g.fillStyle = '#111827';
    g.font = font(h * 0.08, 700);
    g.textAlign = 'left';
    g.textBaseline = 'middle';
    g.fillText(arg === 'new' ? '16GB DDR4-3200' : '8GB DDR4-2666', w * 0.615, h * 0.7);
    if (arg === 'burnt') {
      const rg = g.createRadialGradient(w * 0.33, h * 0.36, 0, w * 0.33, h * 0.36, h * 0.35);
      rg.addColorStop(0, 'rgba(20,10,5,0.95)');
      rg.addColorStop(0.4, 'rgba(90,45,10,0.8)');
      rg.addColorStop(1, 'rgba(90,45,10,0)');
      g.fillStyle = rg;
      g.fillRect(0, 0, w, h * 0.8);
    }
  },

  /** A desktop motherboard: CPU cooler area, four memory slots, power connectors, expansion slot and labels. */
  mobo: (g, w, h) => {
    g.fillStyle = '#1b1f24';
    g.fillRect(0, 0, w, h);
    traces(g, w, h, 21, 'rgba(90,110,130,0.45)', 140);
    passives(g, w, h, 23, 220);
    // CPU socket and cooler footprint.
    g.fillStyle = '#c7ccd2';
    g.fillRect(w * 0.12, h * 0.12, w * 0.32, h * 0.3);
    g.fillStyle = '#8f969e';
    g.fillRect(w * 0.14, h * 0.14, w * 0.28, h * 0.26);
    silk(g, 'CPU', w * 0.25, h * 0.27, 18, '#1f2328');
    // VRM chokes.
    for (let i = 0; i < 6; i++) { g.fillStyle = '#3b3f45'; g.fillRect(w * (0.12 + i * 0.052), h * 0.05, w * 0.04, h * 0.05); }
    // Memory slot labels (the slots themselves are 3D parts).
    ['DIMM_A1', 'DIMM_A2', 'DIMM_B1', 'DIMM_B2'].forEach((t, i) => silk(g, t, w * (0.55 + i * 0.07), h * 0.08, 10, '#9fb3c8'));
    // 24-pin power, SATA, expansion slot.
    g.fillStyle = '#e5e7eb';
    g.fillRect(w * 0.9, h * 0.2, w * 0.05, h * 0.3);
    silk(g, 'ATX_PWR', w * 0.86, h * 0.54, 10, '#9fb3c8');
    g.fillStyle = '#111827';
    g.fillRect(w * 0.1, h * 0.62, w * 0.6, h * 0.05);
    silk(g, 'PCIEX16', w * 0.1, h * 0.7, 11, '#9fb3c8');
    for (let i = 0; i < 4; i++) { g.fillStyle = '#0b3b6f'; g.fillRect(w * (0.8 + (i % 2) * 0.07), h * (0.7 + Math.floor(i / 2) * 0.08), w * 0.05, h * 0.05); }
    silk(g, 'SATA', w * 0.8, h * 0.88, 10, '#9fb3c8');
    chip(g, w * 0.5, h * 0.78, w * 0.12, h * 0.12, 'PCH');
    silk(g, 'BIOS', w * 0.3, h * 0.82, 10, '#9fb3c8');
    chip(g, w * 0.3, h * 0.85, w * 0.06, h * 0.06, '25Q', false);
    silk(g, 'B550M  ·  4 x DDR4 DIMM', w * 0.1, h * 0.96, 12, '#d1d5db');
  },

  /** A magnetic screw mat: numbered wells, one for each screw, so they go back where they came from. */
  'screw-mat': (g, w, h) => {
    g.fillStyle = '#f1f3f5';
    g.fillRect(0, 0, w, h);
    g.strokeStyle = '#c3c9d0';
    g.lineWidth = 2;
    const cols = 5;
    const rows = 3;
    for (let r = 0; r < rows; r++) for (let c = 0; c < cols; c++) {
      const x = (w / cols) * (c + 0.5);
      const y = (h / rows) * (r + 0.55);
      g.beginPath();
      g.arc(x, y, Math.min(w / cols, h / rows) * 0.32, 0, Math.PI * 2);
      g.fillStyle = '#e2e6ea';
      g.fill();
      g.stroke();
      g.fillStyle = '#6b7280';
      g.font = font(h * 0.07, 700);
      g.textAlign = 'center';
      g.textBaseline = 'middle';
      g.fillText(String(r * cols + c + 1), x, y - Math.min(w / cols, h / rows) * 0.45);
    }
    g.fillStyle = '#2563eb';
    g.fillRect(0, 0, w, h * 0.06);
  },

  /** A monitor: the desktop when the PC starts, or the firmware's memory error when it beeps. */
  monitor: (g, w, h, arg) => {
    if (arg === 'error') {
      g.fillStyle = '#1d4ed8';
      g.fillRect(0, 0, w, h);
      g.fillStyle = '#f8fafc';
      g.textAlign = 'left';
      g.textBaseline = 'top';
      g.font = font(h * 0.18, 300);
      g.fillText(':(', w * 0.08, h * 0.12);
      g.font = font(h * 0.06, 400);
      ['Your device ran into a problem and needs to restart.', 'Stop code: CRITICAL_PROCESS_DIED', '', 'Collecting error info… 40%'].forEach((t, i) => g.fillText(t, w * 0.08, h * (0.42 + i * 0.09)));
      return;
    }
    if (arg === 'charging' || arg === 'notcharging') {
      painters.monitor!(g, w, h, '');
      g.fillStyle = 'rgba(15,23,42,0.92)';
      roundRect(g, w * 0.48, h * 0.62, w * 0.48, h * 0.26, 10);
      g.fill();
      g.fillStyle = '#f8fafc';
      g.font = font(Math.min(h * 0.055, w * 0.026), 600);
      g.textAlign = 'left';
      g.textBaseline = 'middle';
      g.fillText(arg === 'charging' ? '⚡ 64% — Charging' : '23% — Plugged in, not charging', w * 0.51, h * 0.7);
      g.fillStyle = arg === 'charging' ? '#22c55e' : '#f59e0b';
      g.fillRect(w * 0.51, h * 0.78, w * 0.42 * (arg === 'charging' ? 0.64 : 0.23), h * 0.04);
      return;
    }
    // C3b: a graphics stress test running (the power supply job), and Device Manager with the new parts (the upgrade job).
    if (arg === 'stress') {
      g.fillStyle = '#0b1020';
      g.fillRect(0, 0, w, h);
      g.fillStyle = '#e2e8f0';
      g.font = font(h * 0.07, 600);
      g.textAlign = 'left';
      g.textBaseline = 'top';
      g.fillText('Graphics stress test: running', w * 0.06, h * 0.08);
      const rows: [string, number, string][] = [['GPU load', 0.98, '#f97316'], ['GPU temperature  71 °C', 0.71, '#facc15'], ['Power draw  410 W', 0.92, '#ef4444']];
      rows.forEach(([label, v, c], i) => {
        const y = h * (0.3 + i * 0.2);
        g.font = font(h * 0.055, 500);
        g.fillStyle = '#cbd5e1';
        g.fillText(label, w * 0.06, y);
        g.fillStyle = '#1e293b';
        g.fillRect(w * 0.06, y + h * 0.08, w * 0.88, h * 0.05);
        g.fillStyle = c;
        g.fillRect(w * 0.06, y + h * 0.08, w * 0.88 * v, h * 0.05);
      });
      return;
    }
    if (arg === 'devices' || arg === 'devices-nossd') {
      g.fillStyle = '#f8fafc';
      g.fillRect(0, 0, w, h);
      g.fillStyle = '#0f172a';
      g.font = font(h * 0.065, 600);
      g.textAlign = 'left';
      g.textBaseline = 'top';
      g.fillText('Device Manager', w * 0.05, h * 0.06);
      g.font = font(h * 0.052, 400);
      const disks = arg === 'devices' ? ['      SSD 1 TB (new)   ✓ working', '      HDD 500 GB (old)   ✓ working'] : ['      HDD 500 GB (old)   ✓ working'];
      ['▾ Display adapters', '      GX 4060 8 GB graphics card   ✓ working', '▾ Disk drives', ...disks].forEach((t, i) => {
        g.fillStyle = t.includes('✓') ? '#166534' : '#0f172a';
        g.fillText(t, w * 0.05, h * (0.22 + i * 0.12));
      });
      return;
    }
    if (arg === 'beeps') {
      g.fillStyle = '#000';
      g.fillRect(0, 0, w, h);
      g.fillStyle = '#d1d5db';
      g.font = font(h * 0.055, 500, '"DejaVu Sans Mono", "Courier New", monospace');
      g.textAlign = 'left';
      g.textBaseline = 'top';
      ['System BIOS v2.14', '', 'Memory test ............ FAILED', 'DIMM_A1: error at 0x2F40_0000', '', 'Memory error detected.', 'System halted.  (beep  beep  beep)'].forEach((t, i) => g.fillText(t, w * 0.05, h * (0.08 + i * 0.1)));
      return;
    }
    const grd = g.createLinearGradient(0, 0, w, h);
    grd.addColorStop(0, '#0ea5e9');
    grd.addColorStop(1, '#1e3a8a');
    g.fillStyle = grd;
    g.fillRect(0, 0, w, h);
    g.fillStyle = 'rgba(15,23,42,0.85)';
    g.fillRect(0, h * 0.92, w, h * 0.08);
    for (let i = 0; i < 6; i++) { g.fillStyle = ['#f8fafc', '#facc15', '#22c55e', '#f97316', '#38bdf8', '#e879f9'][i]!; g.fillRect(w * (0.4 + i * 0.035), h * 0.935, w * 0.022, h * 0.05); }
    g.fillStyle = 'rgba(255,255,255,0.9)';
    g.font = font(h * 0.08, 300);
    g.textAlign = 'center';
    g.fillText('Welcome back', w / 2, h * 0.45);
  },

  /**
   * C4: the IT laptop's pages in the office network corner: the router's admin page, Wi-Fi tests and printer settings.
   */
  net: (g, w, h, arg) => {
    const page = (title: string, bar = '#1e3a8a') => {
      g.fillStyle = '#f8fafc';
      g.fillRect(0, 0, w, h);
      g.fillStyle = bar;
      g.fillRect(0, 0, w, h * 0.14);
      g.fillStyle = '#fff';
      g.font = font(h * 0.07, 600);
      g.textAlign = 'left';
      g.textBaseline = 'middle';
      g.fillText(title, w * 0.04, h * 0.07);
      g.textBaseline = 'top';
    };
    const lines = (rows: [string, string?][], top = 0.22) => rows.forEach(([t, c], i) => {
      g.fillStyle = c ?? '#0f172a';
      g.font = font(h * 0.058, t.startsWith('▸') ? 600 : 400);
      g.fillText(t, w * 0.05, h * (top + i * 0.11));
    });
    if (arg === 'login') {
      page('Router admin  ·  http://192.168.0.1');
      lines([['▸ Sign in'], ['User: admin   Password: admin'], ['⚠ Factory password still in use', '#b45309'], ['Firmware 2.0.14  ·  update available', '#475569']]);
    } else if (arg === 'wifi') {
      page('Router admin  ·  Wireless');
      lines([['▸ Office Wi-Fi: MeetingRoom'], ['Security: WPA2/WPA3   Passphrase: ••••••••••••••'], ['▸ Guest network: MeetingRoom-Guest'], ['Isolated from the office network: ON', '#166534'], ['Admin password: changed ✓', '#166534']]);
    } else if (arg === 'saved') {
      page('Router admin  ·  Saved', '#166534');
      lines([['Settings saved. The router is restarting…'], ['Wi-Fi will be back in about a minute.', '#475569']]);
    } else if (arg === 'weak' || arg === 'good' || arg === 'nowifi') {
      page('Wi-Fi and network test', '#0f172a');
      const rows: Record<string, [string, string?][]> = {
        weak: [['MeetingRoom  ▂▁▁▁  weak signal'], ['Speed: 2 Mbit/s   Drops every few minutes', '#b91c1c'], ['ping 10.20.4.1: 3 of 4 replies, 180–900 ms', '#b91c1c']],
        good: [['MeetingRoom  ▂▄▆█  connected'], ['Speed: 180 Mbit/s', '#166534'], ['ping 10.20.4.1: 4 of 4 replies, 2 ms', '#166534'], ['Intranet opens ✓', '#166534']],
        nowifi: [['No Wi-Fi network called MeetingRoom'], ['The router is not connected to the office network yet', '#b45309']],
      };
      lines(rows[arg]!);
    } else if (arg === 'printers') {
      page('Settings  ·  Printers & scanners');
      lines([['▸ Add a printer by IP address'], ['Address: 10.20.4.50'], ['Driver: Office Laser MFP (from the approved list)'], ['Name: PRN-2F-RECEPTION']]);
    } else if (arg === 'added' || arg === 'testpage') {
      page('Settings  ·  Printers & scanners');
      lines([['PRN-2F-RECEPTION  ·  10.20.4.50'], ['Status: ready ✓', '#166534'], ...(arg === 'testpage' ? [['Test page sent ✓', '#166534'] as [string, string]] : [])]);
    }
  },

  /** C4: the printer's small status display. */
  prn: (g, w, h, arg) => {
    g.fillStyle = '#0b2530';
    g.fillRect(0, 0, w, h);
    g.fillStyle = arg === 'nolink' ? '#fca5a5' : '#a7f3d0';
    g.font = font(h * 0.2, 600);
    g.textAlign = 'center';
    g.textBaseline = 'middle';
    const text: Record<string, [string, string]> = {
      nolink: ['No network cable', 'Check the port'], dhcp: ['IP 10.20.4.88', '(automatic)'], fixed: ['IP 10.20.4.50', 'Reserved ✓'], printing: ['Printing…', 'Test page'],
    };
    const [a, b] = text[arg] ?? ['Ready', ''];
    g.fillText(a, w / 2, h * 0.36);
    g.font = font(h * 0.16, 400);
    g.fillText(b, w / 2, h * 0.68);
  },

  /** Vents punched in a metal panel. */
  vents: (g, w, h) => {
    g.fillStyle = '#3a424b';
    g.fillRect(0, 0, w, h);
    for (let y = h * 0.1; y < h * 0.9; y += h * 0.05) for (let x = w * 0.55; x < w * 0.92; x += w * 0.04) { g.fillStyle = '#1b1f24'; roundRect(g, x, y, w * 0.028, h * 0.03, 3); g.fill(); }
  },

  /** A small chip on its own, e.g. 'chip:CPU'. */
  chip: (g, w, h, arg) => chip(g, 2, 2, w - 4, h - 4, arg || 'IC', false),

  /** A sticker with lines of text, e.g. 'label:INPUT 100-240V|OUTPUT 19V 3.42A'. */
  label: (g, w, h, arg) => {
    g.fillStyle = '#e5e7eb';
    g.fillRect(0, 0, w, h);
    const lines = arg.split('|');
    const longest = Math.max(...lines.map((t) => t.length));
    const px = Math.min(h / (lines.length * 1.45), (w * 1.75) / Math.max(10, longest));
    g.fillStyle = '#111827';
    g.font = font(px, 600);
    g.textAlign = 'left';
    g.textBaseline = 'top';
    lines.forEach((t, i) => g.fillText(t, w * 0.06, h * 0.1 + i * px * 1.35));
  },

  /** A multimeter's front: the range dial markings round the knob, and the probe jacks. */
  'meter-face': (g, w, h) => {
    g.fillStyle = '#1f2328';
    g.fillRect(0, 0, w, h);
    g.fillStyle = '#f59e0b';
    g.fillRect(0, 0, w, h * 0.04);
    const cx = w / 2;
    const cy = h * 0.6;
    const r = w * 0.36;
    const marks: [string, number][] = [['OFF', -150], ['V~', -110], ['V⎓', -70], ['mV', -35], ['Ω', 0], ['•))', 35], ['A', 70], ['mA', 110]];
    g.textAlign = 'center';
    g.textBaseline = 'middle';
    for (const [t, deg] of marks) {
      const a = ((deg - 90) * Math.PI) / 180;
      g.fillStyle = t === 'OFF' ? '#9ca3af' : '#f8fafc';
      g.font = font(w * 0.07, 700);
      g.fillText(t, cx + Math.cos(a) * r, cy + Math.sin(a) * r);
    }
    [['COM', 0.25, '#111827'], ['VΩ', 0.5, '#b91c1c'], ['10A', 0.75, '#b91c1c']].forEach(([t, x, c]) => {
      g.fillStyle = '#e5e7eb';
      g.font = font(w * 0.06, 700);
      g.fillText(t as string, w * (x as number), h * 0.93);
      g.beginPath();
      g.arc(w * (x as number), h * 0.985, w * 0.05, 0, Math.PI);
      g.fillStyle = c as string;
      g.fill();
    });
  },

  /** The knob's top: a pointer line, so you can see which range it is on. */
  dial: (g, w, h) => {
    g.fillStyle = '#111317';
    g.beginPath();
    g.arc(w / 2, h / 2, w / 2, 0, Math.PI * 2);
    g.fill();
    g.fillStyle = '#f8fafc';
    g.fillRect(w / 2 - w * 0.04, h * 0.04, w * 0.08, h * 0.42);
  },

  /** A live meter display: grey-green LCD with big digits, e.g. 'lcd:19.24 V'. */
  lcd: (g, w, h, arg) => {
    const grd = g.createLinearGradient(0, 0, 0, h);
    grd.addColorStop(0, '#c4cdb4');
    grd.addColorStop(1, '#aeb89d');
    g.fillStyle = grd;
    g.fillRect(0, 0, w, h);
    const [value, unit = ''] = arg.split(' ');
    g.fillStyle = '#1a1f16';
    g.textBaseline = 'middle';
    g.font = font(Math.min(h * 0.62, (w * 1.15) / Math.max(4, (value || '').length)), 700, '"DejaVu Sans Mono", "Courier New", monospace');
    g.textAlign = 'right';
    g.fillText(value || '', w * 0.78, h * 0.55);
    g.font = font(h * 0.3, 700);
    g.textAlign = 'left';
    g.fillText(unit, w * 0.81, h * 0.62);
    g.font = font(h * 0.16, 700);
    g.fillText(unit.includes('V') ? 'DC' : unit === 'Ω' ? 'AUTO' : '', w * 0.04, h * 0.18);
  },

  /** A laptop keyboard and touchpad. */
  keyboard: (g, w, h) => {
    g.fillStyle = '#2b2f35';
    g.fillRect(0, 0, w, h);
    const rows = 6;
    const kh = (h * 0.55) / rows;
    for (let r = 0; r < rows; r++) {
      const n = r === 5 ? 9 : 14;
      const kw = (w * 0.9) / n;
      for (let i = 0; i < n; i++) {
        const space = r === 5 && i === 4;
        g.fillStyle = '#16181c';
        roundRect(g, w * 0.05 + i * kw + 1.5, h * 0.06 + r * kh + 1.5, (space ? kw * 1 : kw) - 3, kh - 3, 3);
        g.fill();
      }
    }
    g.fillStyle = '#353a41';
    roundRect(g, w * 0.32, h * 0.68, w * 0.36, h * 0.28, 8);
    g.fill();
  },

  /** The underside of a laptop: vents, rubber feet and the screw positions. */
  'laptop-bottom': (g, w, h) => {
    g.fillStyle = '#2a2e34';
    g.fillRect(0, 0, w, h);
    for (let i = 0; i < 26; i++) { g.fillStyle = '#16181b'; roundRect(g, w * (0.3 + i * 0.016), h * 0.12, w * 0.008, h * 0.22, 2); g.fill(); }
    silk(g, 'Model LT-15  19V ⎓ 3.42A', w * 0.06, h * 0.9, Math.max(10, w * 0.02), '#9ca3af');
  },

  /** An M.2 NVMe drive. */
  ssd: (g, w, h, arg) => {
    g.fillStyle = '#0b3b2a';
    g.fillRect(0, 0, w, h);
    chip(g, w * 0.08, h * 0.2, w * 0.25, h * 0.6, 'CTRL', false);
    chip(g, w * 0.4, h * 0.15, w * 0.24, h * 0.7, 'NAND', false);
    chip(g, w * 0.68, h * 0.15, w * 0.24, h * 0.7, 'NAND', false);
    g.fillStyle = '#e5e7eb';
    g.fillRect(w * 0.4, h * 0.3, w * 0.5, h * 0.4);
    g.fillStyle = '#111827';
    g.font = font(h * 0.18, 700);
    g.textAlign = 'left';
    g.textBaseline = 'middle';
    g.fillText(arg === 'new' ? 'NVMe 1TB' : 'NVMe 256GB', w * 0.43, h * 0.5);
  },
};

/** The texture for a name, drawn once and cached. Returns null where there is no DOM (tests) or no such picture. */
export function textureFor(name: string, aspect: number, max = 512): CanvasTexture | null {
  if (typeof document === 'undefined') return null;
  // 'rot:<name>' paints <name> on its side (turned a quarter), for upright parts like a memory stick in its slot.
  const turned = name.startsWith('rot:');
  const [kind, ...rest] = (turned ? name.slice(4) : name).split(':');
  const paint = painters[kind ?? ''];
  if (!paint) return null;
  const a = Math.min(8, Math.max(1 / 8, aspect || 1));
  const w = a >= 1 ? max : Math.max(16, Math.round(max * a));
  const h = a >= 1 ? Math.max(16, Math.round(max / a)) : max;
  const key = `${name}@${w}x${h}`;
  const hit = cache.get(key);
  if (hit) return hit;
  const canvas = document.createElement('canvas');
  canvas.width = w;
  canvas.height = h;
  const g = canvas.getContext('2d');
  if (!g) return null;
  if (turned) {
    const off = document.createElement('canvas');
    off.width = h;
    off.height = w;
    const og = off.getContext('2d');
    if (!og) return null;
    paint(og, h, w, rest.join(':'));
    g.translate(w, 0);
    g.rotate(Math.PI / 2);
    g.drawImage(off, 0, 0);
  } else paint(g, w, h, rest.join(':'));
  const t = new CanvasTexture(canvas);
  t.colorSpace = SRGBColorSpace;
  t.anisotropy = 4;
  cache.set(key, t);
  return t;
}

export const TEXTURES = Object.keys(painters);

import { room, socket, type PropNode, type SceneDef, type Vec } from '../kit';

/**
 * C4: the office network corner. A desk against the wall with the IT laptop (its screen shows the router's admin page,
 * the printer settings and Wi-Fi tests), the office router and switch, a two-port network wall point (D14-A and
 * D14-B), a blue patch cable, a cable tester and, at the end of the desk, the new office printer with its small
 * status display. Models: the bought router and switch, the MCS AI-made printer and laptop; everything else in code.
 *
 * States: laptop (screen pages), router (off · on · wifi), wall ports (live · dead · linked), patch cable (bench ·
 * printer · router), tester (bench · dead · live), printer (off · nolink · dhcp · fixed · printing), printer-power;
 * TS-S38: cable-new (none · bench · stripped · crimped · tested) and crimper (none · bench).
 */
const DESK = 0.79;
const LAPTOP: Vec = [-0.2, DESK, 0.05];
const PRINTER: Vec = [0.82, DESK, -0.12];
const PORT: Vec = [0.32, 1.0, -0.592];

/** A port on the wall point: dark opening, a light that glows when a live link is plugged in. */
const port = (id: string, dx: number, label: string): PropNode => ({
  s: ['box', 0.022, 0.018, 0.012], id, c: 0x111827, p: [PORT[0] + dx, PORT[1] - 0.008, PORT[2] + 0.012],
  kids: [
    { s: ['box', 0.03, 0.012, 0.002], c: 0xe5e7eb, p: [0, 0.026, -0.002], tex: `label:${label}`, face: 'front' },
    { s: ['sphere', 0.003], c: 0x374151, p: [0.014, 0.012, 0.004], when: [{ o: id, is: 'linked', c: 0x22c55e, glow: 0x16a34a }] },
  ],
});

export const netCorner: SceneDef = {
  id: 'net-corner',
  camera: { at: [0.3, 0.98, -0.12], height: 1.42, dist: 1.45, narrow: 2.0 },
  light: [0.2, 1.3, 0.5],
  props: [
    ...room(0xe3e8ee),
    ...socket(-0.75),
    // The wall point with two ports.
    { s: ['box', 0.09, 0.09, 0.012], c: 0xf8fafc, p: [PORT[0], PORT[1], PORT[2]] },
    port('wall-port', -0.02, 'D14-A'),
    port('wall-port-b', 0.02, 'D14-B'),
    // The IT laptop, open on the desk; its screen (a code-drawn panel over the model's display) shows each page.
    {
      s: ['box', 0.33, 0.012, 0.23], c: 0x1f2937, p: [LAPTOP[0], LAPTOP[1] + 0.006, LAPTOP[2]], model: 'laptop-open.glb', fit: [0, -Math.PI / 2, 0], fitBox: [0.33, 0.23, 0.24], fitAt: [0, 0.11, 0],
      kids: [{ s: ['box', 0.3, 0.012, 0.18], c: 0x111827, p: [0, 0.006, 0] }],
    },
    {
      s: ['box', 0.272, 0.172, 0.004], id: 'laptop', c: 0x050608, m: 'screen', p: [LAPTOP[0] - 0.004, LAPTOP[1] + 0.13, LAPTOP[2] - 0.075], r: [-0.3, 0, 0], face: 'front', tex: 'monitor',
      when: ['login', 'wifi', 'saved', 'weak', 'good', 'nowifi', 'printers', 'added', 'testpage'].map((is) => ({ o: 'laptop', is, tex: `net:${is}` })),
    },
    // Router and switch at the back of the desk, by the wall point.
    {
      s: ['box', 0.24, 0.035, 0.16], id: 'router', c: 0xf1f5f9, p: [0.5, DESK + 0.018, -0.38], model: 'net-router.glb', fit: [0, 0, 0], fitBox: [0.24, 0.18, 0.16], fitAt: [0, 0.07, 0],
      kids: [0, 1, 2].map((i): PropNode => ({
        s: ['box', 0.012, 0.004, 0.004] as PropNode['s'], c: 0x334155, p: [-0.04 + i * 0.03, 0.003, 0.082],
        when: [{ o: 'router', is: ['on', 'wifi'], c: 0x22c55e, glow: 0x16a34a }, ...(i === 2 ? [{ o: 'router', is: 'on', c: 0x334155, glow: 0 }] : [])],
      })),
    },
    { s: ['box', 0.22, 0.045, 0.16], c: 0x1f2937, p: [0.12, DESK + 0.023, -0.4], model: 'net-switch.glb', fit: [0, 0, 0] },
    // The patch cable: coiled on the desk, or plugged into the wall point and the printer or the router.
    {
      s: ['torus', 0.05, 0.008], id: 'patch-cable', c: 0x2563eb, m: 'rubber', p: [0.35, DESK + 0.008, 0.25], r: [Math.PI / 2, 0, 0],
      when: [{ o: 'patch-cable', is: ['printer', 'router'], v: false }],
    },
    { s: ['cyl', 0.005, 0.005, 0.62], c: 0x2563eb, m: 'rubber', p: [0.57, 0.9, -0.36], r: [0.25, 0, 1.25], v: false, when: [{ o: 'patch-cable', is: 'printer', v: true }] },
    { s: ['cyl', 0.005, 0.005, 0.34], c: 0x2563eb, m: 'rubber', p: [0.41, 0.905, -0.485], r: [0.9, 0, 0.75], v: false, when: [{ o: 'patch-cable', is: 'router', v: true }] },
    // TS-S38: a length of new Cat6 cable and an RJ45 crimping tool (only in that job). Once crimped, a clear plug
    // shows on the cable's end; tested, it lies beside the tester.
    {
      s: ['torus', 0.06, 0.007], id: 'cable-new', c: 0x9ca3af, m: 'rubber', p: [0.12, DESK + 0.008, 0.27], r: [Math.PI / 2, 0, 0], t: 500,
      when: [{ o: 'cable-new', is: 'none', v: false }, { o: 'cable-new', is: 'tested', p: [0.48, DESK + 0.008, 0.27] }],
      kids: [{ s: ['box', 0.012, 0.025, 0.01], c: 0xe5e7eb, see: 0.35, p: [0.066, 0, 0], v: false, when: [{ o: 'cable-new', is: ['crimped', 'tested'], v: true }] }],
    },
    {
      s: ['box', 0.17, 0.018, 0.045], id: 'crimper', c: 0xdc2626, m: 'rubber', p: [-0.08, DESK + 0.01, 0.3], r: [0, 0.3, 0],
      when: [{ o: 'crimper', is: 'none', v: false }],
      kids: [{ s: ['box', 0.05, 0.02, 0.04], c: 0x6b7280, m: 'metal', p: [0.1, 0, 0] }],
    },
    // The cable tester, a handheld box: on the wall point it shows a red light (no link) or a green one (link).
    {
      s: ['box', 0.07, 0.025, 0.11], id: 'tester', c: 0xf59e0b, m: 'rubber', p: [0.6, DESK + 0.013, 0.28], when: [{ o: 'tester', is: ['dead', 'live'], p: [0.36, 0.86, -0.5], r: [0.4, 0, 0] }],
      kids: [
        { s: ['box', 0.05, 0.004, 0.04], c: 0x0f172a, p: [0, 0.013, -0.02] },
        { s: ['sphere', 0.006], c: 0x374151, p: [-0.012, 0.016, 0.02], when: [{ o: 'tester', is: 'live', c: 0x22c55e, glow: 0x16a34a }] },
        { s: ['sphere', 0.006], c: 0x374151, p: [0.012, 0.016, 0.02], when: [{ o: 'tester', is: 'dead', c: 0xef4444, glow: 0xb91c1c }] },
      ],
    },
    // The new office printer with its status display and power button.
    {
      s: ['box', 0.36, 0.33, 0.33], c: 0xf1f5f9, p: [PRINTER[0], PRINTER[1] + 0.165, PRINTER[2]], model: 'office-printer.glb', fit: [0, -Math.PI / 2, 0],
      kids: [{ s: ['box', 0.3, 0.06, 0.3], c: 0xe5e7eb, p: [0, 0.14, 0] }],
    },
    {
      s: ['box', 0.062, 0.036, 0.004], id: 'printer', c: 0x0f172a, m: 'screen', p: [PRINTER[0] + 0.02, PRINTER[1] + 0.235, PRINTER[2] + 0.16], r: [-0.3, 0, 0], face: 'front', tex: 'screen:off',
      when: ['nolink', 'dhcp', 'fixed', 'printing'].map((is) => ({ o: 'printer', is, tex: `prn:${is}` })),
    },
    {
      s: ['cyl', 0.008, 0.008, 0.006], id: 'printer-power', c: 0x94a3b8, p: [PRINTER[0] + 0.075, PRINTER[1] + 0.235, PRINTER[2] + 0.162], r: [Math.PI / 2 - 0.3, 0, 0],
      when: [{ o: 'printer-power', is: 'on', c: 0x22c55e, glow: 0x16a34a }],
    },
    // A sheet comes out when the test page prints.
    { s: ['box', 0.16, 0.002, 0.2], c: 0xffffff, p: [PRINTER[0], PRINTER[1] + 0.09, PRINTER[2] + 0.2], v: false, when: [{ o: 'printer', is: 'printing', v: true }] },
  ],
};

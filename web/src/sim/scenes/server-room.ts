import { type PropNode, type SceneDef } from '../kit';

/**
 * Systems Support (Sprint C1.2): a server room. A 42U rack behind a glass door holds a patch panel, a switch, a file
 * server with six hot-swap disks, and a UPS. Beside it, a crash cart with the RAID manager on a laptop, the change
 * request, the asset register, a spare disk, a cable tester, a patch cable and a label.
 *
 * Lights tell the story: a failed disk glows amber, the locate light blue, the RAID manager amber (degraded), blue
 * (rebuilding), green (healthy) or red (data lost, after pulling the wrong disk). Switch ports go green when patched.
 */
const RACK_Z = -0.3;
const FRONT = RACK_Z + 0.36; // the face of the equipment
const BAY_X = (n: number) => -0.19 + (n - 1) * 0.072;
const SERVER_Y = 1.18;

/** A hot-swap disk caddy: grey handle, a status light. `id` makes it touchable. */
const disk = (n: number, id?: string, extra: Partial<PropNode> = {}): PropNode => ({
  p: [BAY_X(n), SERVER_Y, FRONT + 0.012], ...extra, kids: [
    { s: ['box', 0.066, 0.03, 0.02], c: 0x4b5563, m: 'metal', ...(id ? { id } : {}) },
    { s: ['box', 0.05, 0.006, 0.004], c: 0x9ca3af, m: 'chrome', p: [-0.004, -0.008, 0.012], ...(id ? { id } : {}) },
    { s: ['box', 0.008, 0.008, 0.004], c: 0x16a34a, glow: 0x0b5d26, p: [0.024, 0.008, 0.012], ...(id ? { id } : {}) },
  ],
});

/** Twelve ports with lights; port 14 on the patch panel is the one the desk scenario needs. */
const ports = (y: number, lit: boolean): PropNode[] => Array.from({ length: 12 }, (_, i) => ({
  s: ['box', 0.022, 0.016, 0.01] as PropNode['s'], c: 0x111827, p: [-0.2 + i * 0.034, y, FRONT + 0.005],
  ...(lit && i % 3 !== 1 ? { glow: 0x0a5a24, c: 0x166534 } : {}),
}));

/** A rack's open frame at x: two sides, top, plinth and back panel. */
const rackFrame = (x: number): PropNode[] => [
  { s: ['box', 0.03, 2.0, 0.74], c: 0x111827, m: 'metal', p: [x - 0.3, 1.0, RACK_Z - 0.02] },
  { s: ['box', 0.03, 2.0, 0.74], c: 0x111827, m: 'metal', p: [x + 0.3, 1.0, RACK_Z - 0.02] },
  { s: ['box', 0.62, 0.04, 0.74], c: 0x111827, m: 'metal', p: [x, 1.98, RACK_Z - 0.02] },
  { s: ['box', 0.62, 0.1, 0.74], c: 0x0b0f19, m: 'metal', p: [x, 0.05, RACK_Z - 0.02] },
  { s: ['box', 0.56, 1.94, 0.02], c: 0x0b1220, m: 'metal', p: [x, 1.0, RACK_Z - 0.38] },
  // Mounting rails with their square holes, the detail that says "rack".
  { s: ['box', 0.018, 1.86, 0.01], c: 0x9ca3af, m: 'metal', p: [x - 0.265, 1.0, FRONT - 0.01] },
  { s: ['box', 0.018, 1.86, 0.01], c: 0x9ca3af, m: 'metal', p: [x + 0.265, 1.0, FRONT - 0.01] },
];

/** A 1U server: body, vent slots and two status lights. */
const unit = (x: number, y: number, c: number, ok: boolean): PropNode => ({
  p: [x, y, RACK_Z + 0.03], kids: [
    { s: ['box', 0.5, 0.042, 0.66], c, m: 'metal' },
    { s: ['box', 0.3, 0.02, 0.004], c: 0x1f2937, m: 'metal', p: [-0.06, 0, 0.332] },
    { s: ['box', 0.01, 0.01, 0.004], c: 0x16a34a, glow: 0x0b5d26, p: [0.2, 0.008, 0.333] },
    { s: ['box', 0.01, 0.01, 0.004], c: ok ? 0x2563eb : 0xf59e0b, glow: ok ? 0x0a2a6b : 0x6b4a00, p: [0.22, -0.008, 0.333] },
  ],
});

/** The second rack as one node: the drawn frame and servers, replaced by the rack model on the Detailed look. */
const SECOND: [number, number, number] = [-0.68, 1.0, RACK_Z - 0.02];
const at = (p: [number, number, number] | undefined, base: [number, number, number] = [0, 0, 0]): [number, number, number] =>
  [(p?.[0] ?? 0) + base[0] - SECOND[0], (p?.[1] ?? 0) + base[1] - SECOND[1], (p?.[2] ?? 0) + base[2] - SECOND[2]];
const secondRack = (): PropNode => ({
  s: ['box', 0.001, 0.001, 0.001], c: 0x111827, p: SECOND, model: 'server-rack-42u.glb', fit: [0, 0, 0], fitBox: [0.62, 2.0, 0.76], fitStretch: true,
  kids: [
    ...rackFrame(SECOND[0]).map((k) => ({ ...k, p: at(k.p as [number, number, number]) })),
    ...Array.from({ length: 14 }, (_, i) => unit(SECOND[0], 0.42 + i * 0.1, i % 4 === 2 ? 0x475569 : 0x334155, i % 5 !== 3))
      .flatMap((u) => (u.kids ?? []).map((k) => ({ ...k, p: at(k.p as [number, number, number], u.p as [number, number, number]) }))),
  ],
});

export const serverRoom: SceneDef = {
  id: 'server-room',
  camera: { at: [0.3, 1.05, -0.1], height: 1.45, dist: 2.9, narrow: 3.5 },
  light: [0, 1.4, 0.2],
  background: 0xd9e1ea,
  props: [
    // Raised floor tiles, a perforated cold-aisle tile, and the back wall.
    { s: ['box', 4, 0.04, 3], c: 0xc7ced6, m: 'paint', p: [0, -0.02, -0.4] },
    { s: ['box', 0.6, 0.005, 0.6], c: 0x93a3b5, m: 'metal', p: [0, 0.003, 0.35] },
    { s: ['box', 4, 2.6, 0.05], c: 0xe5eaf0, m: 'paint', p: [0, 1.3, -1.0] },
    { s: ['box', 4, 0.06, 0.06], c: 0xfacc15, p: [0, 2.3, -0.96] }, // cable tray
    { s: ['box', 1.1, 0.45, 0.22], c: 0xf1f5f9, p: [1.3, 2.05, -0.86] }, // air conditioner
    { s: ['box', 0.9, 0.03, 0.01], c: 0x94a3b8, p: [1.3, 1.9, -0.745] },
    { s: ['box', 0.42, 0.14, 0.01], c: 0x166534, p: [0.95, 1.55, -0.97] }, // fire exit sign
    { s: ['box', 0.3, 0.3, 0.12], c: 0xdc2626, p: [-1.3, 0.9, -0.9] }, // gas suppression panel
    // The rack: an open frame (sides, top, plinth, back) so the equipment shows through the glass door.
    ...rackFrame(0),
    // A second, locked rack beside it, full of running servers: the room feels real. 13 Dec 2026: on the Detailed and
    // Cinematic looks an MCS-made 42U rack model takes its place (its frame and servers are this node's decoration).
    secondRack(),
    { s: ['box', 0.6, 1.96, 0.012], c: 0x93c5fd, see: 0.8, m: 'glass', p: [-0.68, 1.0, FRONT + 0.05] },
    {
      s: ['box', 0.6, 1.96, 0.012], id: 'rack-door', c: 0x93c5fd, see: 0.78, m: 'glass', p: [0, 1.0, FRONT + 0.05], t: 600,
      when: [{ o: 'rack-door', is: 'open', p: [0.31, 1.0, FRONT + 0.31], r: [0, -1.5, 0] }],
      kids: [{ s: ['box', 0.02, 0.18, 0.03], c: 0x9ca3af, m: 'chrome', p: [0.27, 0, 0.02] }],
    },
    // Patch panel (top) with port 14, and the switch below it.
    { s: ['box', 0.48, 0.044, 0.05], c: 0x111827, m: 'metal', p: [0, 1.82, FRONT - 0.02] },
    ...ports(1.82, false),
    { s: ['box', 0.026, 0.02, 0.012], id: 'port-14', c: 0x374151, p: [-0.2 + 12 * 0.034 - 0.17, 1.775, FRONT + 0.006], when: [{ o: 'port-14', is: ['found', 'patched'], c: 0x2563eb, glow: 0x0a2a6b }] },
    // 13 Dec 2026: an MCS-made 24-port switch model on the Detailed and Cinematic looks (its ports face the room).
    { s: ['box', 0.48, 0.044, 0.3], c: 0x334155, m: 'metal', p: [0, 1.72, FRONT - 0.15], model: 'net-switch-24.glb', fit: [0, Math.PI, 0], fitStretch: true },
    ...ports(1.72, true),
    { s: ['box', 0.022, 0.016, 0.012], id: 'switch-port', c: 0x111827, p: [0.21, 1.72, FRONT + 0.006], when: [{ o: 'switch-port', is: 'up', c: 0x16a34a, glow: 0x0b6b2b }] },
    // The file server (2U) with six disk bays; bay 3 has failed.
    { s: ['box', 0.5, 0.09, 0.66], c: 0x334155, m: 'metal', p: [0, SERVER_Y, RACK_Z + 0.03] },
    { s: ['box', 0.5, 0.09, 0.006], c: 0xa3aec0, m: 'metal', p: [0, SERVER_Y, FRONT - 0.004] }, // the file server's silver bezel
    { s: ['box', 0.06, 0.012, 0.004], c: 0x1d4ed8, p: [-0.2, SERVER_Y + 0.036, FRONT + 0.001] }, // its name badge
    { s: ['box', 0.5, 0.004, 0.6], c: 0x475569, m: 'metal', p: [0, SERVER_Y + 0.047, RACK_Z + 0.03] },
    { s: ['box', 0.07, 0.034, 0.012], id: 'bay-3', c: 0x020617, p: [BAY_X(3), SERVER_Y, FRONT - 0.002] }, // the empty bay, seen when the disk is out
    disk(1), disk(2, 'disk-2', { when: [{ o: 'disk-2', is: 'out', p: [BAY_X(2), SERVER_Y - 0.01, FRONT + 0.16] }] }),
    {
      ...disk(3, 'disk-failed'), t: 500,
      when: [{ o: 'disk-failed', is: 'out', p: [0.72, 0.95, 0.12], r: [0, 0.4, 0] }],
      kids: [
        { s: ['box', 0.066, 0.03, 0.02], c: 0x4b5563, m: 'metal', id: 'disk-failed' },
        { s: ['box', 0.05, 0.006, 0.004], c: 0x9ca3af, m: 'chrome', p: [-0.004, -0.008, 0.012], id: 'disk-failed' },
        { s: ['box', 0.012, 0.012, 0.004], c: 0xf59e0b, glow: 0xb36b00, p: [0.022, 0.007, 0.012], id: 'disk-failed', when: [{ o: 'locate', is: 'on', c: 0x3b82f6, glow: 0x1e4fd8 }] },
      ],
    },
    disk(4), disk(5), disk(6),
    // The server's front panel: power light and the locate button.
    { s: ['box', 0.01, 0.01, 0.004], c: 0x16a34a, glow: 0x0b5d26, p: [0.225, SERVER_Y + 0.02, FRONT + 0.004] },
    { s: ['cyl', 0.008, 0.008, 0.006], id: 'locate', c: 0x1e3a8a, p: [0.225, SERVER_Y - 0.015, FRONT + 0.006], r: [Math.PI / 2, 0, 0], when: [{ o: 'locate', is: 'on', c: 0x3b82f6, glow: 0x1e4fd8 }] },
    // More servers below and above, and the UPS at the bottom.
    ...[0.42, 0.52, 0.62, 0.72, 0.82, 0.92, 1.03, 1.32, 1.42, 1.52].map((y, i) => unit(0, y, i % 3 === 1 ? 0x475569 : 0x3f4a5c, true)),
    { s: ['box', 0.5, 0.18, 0.6], c: 0x111827, m: 'metal', p: [0, 0.2, RACK_Z + 0.06] },
    { s: ['box', 0.12, 0.05, 0.004], id: 'ups', c: 0x16a34a, m: 'screen', glow: 0x0b5d26, p: [0.12, 0.24, FRONT + 0.005], when: [{ o: 'ups', is: 'battery', c: 0xf59e0b, glow: 0x7a4a00 }] },

    // The crash cart: laptop with the RAID manager, change request, asset register, spare disk, tester and cable.
    { s: ['box', 0.7, 0.04, 0.45], c: 0x94a3b8, m: 'metal', p: [0.85, 0.92, 0.15] },
    { s: ['box', 0.7, 0.03, 0.45], c: 0x94a3b8, m: 'metal', p: [0.85, 0.35, 0.15] },
    ...[[0.52, -0.06], [1.18, -0.06], [0.52, 0.36], [1.18, 0.36]].map(([x, z]) => ({ s: ['cyl', 0.012, 0.012, 0.9] as PropNode['s'], c: 0x64748b, m: 'chrome' as const, p: [x!, 0.47, z!] as [number, number, number] })),
    {
      p: [0.8, 0.94, 0.05], kids: [
        { s: ['box', 0.32, 0.012, 0.22], id: 'console', c: 0x1f2937, m: 'metal' },
        { s: ['box', 0.32, 0.2, 0.01], id: 'console', c: 0x111827, m: 'metal', p: [0, 0.1, -0.11], r: [-0.25, 0, 0] },
        {
          s: ['box', 0.29, 0.17, 0.004], id: 'raid', c: 0x111827, m: 'screen', p: [0, 0.1, -0.103], r: [-0.25, 0, 0],
          when: [
            { o: 'console', is: 'open', c: 0xb45309, glow: 0x6b3a00 },
            { o: 'raid', is: 'rebuilding', c: 0x1d4ed8, glow: 0x0b2a80 },
            { o: 'raid', is: 'healthy', c: 0x15803d, glow: 0x0b5d26 },
            { o: 'raid', is: 'failed', c: 0xb91c1c, glow: 0x7a0a0a },
          ],
          // The RAID manager: six disk tiles, bay 3 showing its state, and a progress bar while it rebuilds.
          kids: [
            ...[1, 2, 3, 4, 5, 6].map((n) => ({
              s: ['box', 0.035, 0.035, 0.002] as PropNode['s'], p: [-0.105 + (n - 1) * 0.042, 0.03, 0.003] as [number, number, number], c: 0x111827, v: false,
              when: [
                { o: 'console', is: 'open', v: true, c: n === 3 ? 0xf59e0b : 0x16a34a, glow: n === 3 ? 0x7a4a00 : 0x0b5d26 },
                ...(n === 3 ? [{ o: 'raid', is: 'rebuilding', c: 0x3b82f6, glow: 0x1e4fd8 }, { o: 'raid', is: 'healthy', c: 0x16a34a, glow: 0x0b5d26 }] : []),
                ...(n === 2 ? [{ o: 'disk-2', is: 'out', c: 0xdc2626, glow: 0x7a0a0a }] : []),
                { o: 'raid', is: 'failed', c: n === 3 || n === 2 ? 0xdc2626 : 0x6b7280, glow: n === 3 || n === 2 ? 0x7a0a0a : 0 },
              ],
            })),
            { s: ['box', 0.24, 0.012, 0.002], p: [0, -0.035, 0.003], c: 0x1e293b, v: false, when: [{ o: 'raid', is: ['rebuilding', 'healthy'], v: true }] },
            { s: ['box', 0.1, 0.012, 0.003], p: [-0.07, -0.035, 0.004], c: 0x60a5fa, glow: 0x1e4fd8, v: false, when: [{ o: 'raid', is: 'rebuilding', v: true }] },
            { s: ['box', 0.24, 0.012, 0.003], p: [0, -0.035, 0.004], c: 0x22c55e, glow: 0x0b5d26, v: false, when: [{ o: 'raid', is: 'healthy', v: true }] },
          ],
        },
      ],
    },
    {
      s: ['box', 0.16, 0.006, 0.22], id: 'change', c: 0xf8fafc, p: [1.1, 0.945, 0.2], r: [0, 0.2, 0], kids: [
        { s: ['box', 0.05, 0.012, 0.02], c: 0x64748b, m: 'chrome', p: [0, 0.006, -0.1] },
        { s: ['box', 0.05, 0.002, 0.02], id: 'change', c: 0x9ca3af, p: [0.03, 0.004, 0.07], when: [{ o: 'change', is: 'approved', c: 0x16a34a }] },
      ],
    },
    {
      s: ['box', 0.2, 0.01, 0.14], id: 'asset', c: 0x0f172a, m: 'screen', p: [0.95, 0.945, 0.3], r: [0, -0.3, 0],
      kids: [{ s: ['box', 0.18, 0.002, 0.12], id: 'asset', c: 0x334155, m: 'screen', glow: 0x111827, p: [0, 0.006, 0], when: [{ o: 'asset', is: 'updated', c: 0x15803d, glow: 0x0b5d26 }] }],
    },
    {
      s: ['box', 0.07, 0.03, 0.1], id: 'disk-new', c: 0x64748b, m: 'metal', p: [0.6, 0.955, 0.3], t: 600,
      when: [{ o: 'disk-new', is: 'in', p: [BAY_X(3), SERVER_Y, FRONT + 0.012], r: [0, 0, 0], c: 0x4b5563 }],
      kids: [{ s: ['box', 0.008, 0.008, 0.004], id: 'disk-new', c: 0x6b7280, p: [0.024, 0.008, 0.052], when: [{ o: 'raid', is: 'rebuilding', c: 0x3b82f6, glow: 0x1e4fd8 }, { o: 'raid', is: 'healthy', c: 0x16a34a, glow: 0x0b5d26 }] }],
    },
    { s: ['box', 0.05, 0.03, 0.11], id: 'tester', c: 0xf2c200, p: [1.12, 0.955, 0.02], when: [{ o: 'tester', is: 'testing', p: [-0.0, 1.73, FRONT + 0.06], r: [0.3, 0, 0] }] },
    {
      p: [0.62, 0.95, 0.0], kids: [
        { s: ['torus', 0.05, 0.006], id: 'patch-cable', c: 0x2563eb, r: [Math.PI / 2, 0, 0], when: [{ o: 'patch-cable', is: 'in', v: false }] },
        { s: ['cyl', 0.005, 0.005, 0.42], id: 'patch-cable', c: 0x2563eb, v: false, p: [-0.45, 0.83, FRONT + 0.01], r: [0, 0, 0.18], when: [{ o: 'patch-cable', is: 'in', v: true }] },
      ],
    },
    { s: ['box', 0.03, 0.012, 0.02], id: 'label', c: 0xffffff, p: [1.0, 0.95, 0.05], when: [{ o: 'label', is: 'on', p: [-0.23, 1.6, FRONT + 0.03] }] },
    // An ESD wrist strap clipped to the cart.
    { s: ['torus', 0.04, 0.01], m: 'fabric', id: 'strap', c: 0x2563eb, p: [1.17, 0.95, 0.3], r: [Math.PI / 2, 0, 0], when: [{ o: 'strap', is: 'on', c: 0x16a34a, p: [1.17, 1.05, 0.3] }] },
  ],
};

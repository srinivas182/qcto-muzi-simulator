/**
 * P2b-2: a plan of survey points drawn to scale with north up, from the learner's own results (plot() in a
 * notebook). Equal scale on both axes, so a wrong bearing or distance is seen at once.
 */
export function Plan({ title, points, lines }: { title: string | null; points: [string, number, number][]; lines: [string, string][] }) {
  const W = 360;
  const H = 260;
  const pad = 34;
  if (points.length === 0) return null;
  const es = points.map((p) => p[1]);
  const ns = points.map((p) => p[2]);
  const [e0, e1, n0, n1] = [Math.min(...es), Math.max(...es), Math.min(...ns), Math.max(...ns)];
  const span = Math.max(e1 - e0, n1 - n0, 1e-9);
  const k = Math.min((W - 2 * pad) / span, (H - 2 * pad) / span);
  const cx = (W - (e1 - e0) * k) / 2;
  const cy = (H - (n1 - n0) * k) / 2;
  const x = (e: number) => cx + (e - e0) * k;
  const y = (n: number) => H - (cy + (n - n0) * k);
  const at = new Map(points.map((p) => [p[0], p]));
  // A scale bar of a round length about a quarter of the plan's width.
  const raw = (W / 4) / k;
  const mag = 10 ** Math.floor(Math.log10(raw));
  const bar = [1, 2, 5, 10].map((m) => m * mag).filter((v) => v <= raw).pop() ?? mag;
  return (
    <figure className="rounded-xl border border-line bg-surface p-2">
      {title && <figcaption className="px-1 pb-1 text-[12.5px] font-semibold text-ink">{title}</figcaption>}
      <svg viewBox={`0 0 ${W} ${H}`} className="w-full" role="img" aria-label={title ?? 'Plan of the survey points'}>
        <rect x="0" y="0" width={W} height={H} rx="8" fill="#F6F7F3" />
        {lines.map(([a, b], i) => {
          const p = at.get(a);
          const q = at.get(b);
          return p && q ? <line key={i} x1={x(p[1])} y1={y(p[2])} x2={x(q[1])} y2={y(q[2])} stroke="#2F5D50" strokeWidth="1.6" /> : null;
        })}
        {points.map(([name, e, n]) => (
          <g key={`${name}${e}${n}`}>
            <circle cx={x(e)} cy={y(n)} r="3.6" fill="#B4441E" stroke="#F6F7F3" strokeWidth="1.5" />
            <text x={x(e) + 6} y={y(n) - 6} fontSize="11" fontWeight="600" fill="#1D2A26">{name}</text>
          </g>
        ))}
        <g transform={`translate(${W - 22} 26)`} aria-hidden>
          <path d="M0 -14 L5 4 L0 0 L-5 4 Z" fill="#1D2A26" />
          <text x="0" y="16" fontSize="10" textAnchor="middle" fill="#1D2A26">N</text>
        </g>
        <g transform={`translate(14 ${H - 14})`} aria-hidden>
          <line x1="0" y1="0" x2={bar * k} y2="0" stroke="#1D2A26" strokeWidth="2" />
          <text x={(bar * k) / 2} y="-5" fontSize="10" textAnchor="middle" fill="#1D2A26">{bar} m</text>
        </g>
      </svg>
    </figure>
  );
}

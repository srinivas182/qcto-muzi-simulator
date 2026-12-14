/**
 * P2b-3: the commit graph, newest at the top. Each branch keeps its own lane (main first), merges draw a line to
 * both parents, and labels show local branches, HEAD and origin's branches, so a learner sees what each command did.
 */
import type { GitState } from './engine';

const LANE = 18;
const ROW = 26;
const COLOURS = ['#2F5D50', '#B4441E', '#5B4BB7', '#0E7490', '#A16207'];

export function Graph({ state: s }: { state: GitState }) {
  // Every commit reachable from a local or remote branch, newest first (creation order is the order in the store).
  const order = Object.keys(s.commits);
  const tips = [...Object.values(s.branches), ...Object.values(s.remote ?? {})];
  const reach = new Set<string>();
  const stack = [...tips];
  while (stack.length) { const id = stack.pop()!; if (reach.has(id)) continue; reach.add(id); stack.push(...(s.commits[id]?.parents ?? [])); }
  const rows = order.filter((id) => reach.has(id)).reverse();
  if (rows.length === 0) return <p className="text-[13px] text-muted">No commits yet.</p>;

  // Lanes: follow each branch's first parents; main (or the first branch) takes lane 0.
  const names = Object.keys(s.branches).sort((a, b) => (a === 'main' ? -1 : b === 'main' ? 1 : a.localeCompare(b)));
  const lane = new Map<string, number>();
  const chains = [...names.map((n) => s.branches[n]!), ...Object.values(s.remote ?? {})];
  let next = 0;
  for (const tip of chains) {
    let id: string | undefined = tip;
    let used = false;
    while (id && !lane.has(id)) { lane.set(id, next); used = true; id = s.commits[id]?.parents[0]; }
    if (used) next++;
  }
  const lanes = Math.max(1, next);
  const x = (id: string) => 10 + (lane.get(id) ?? 0) * LANE;
  const y = (id: string) => 12 + rows.indexOf(id) * ROW;
  const W = 10 + lanes * LANE;
  const label = (id: string) => [
    ...Object.entries(s.branches).filter(([, v]) => v === id).map(([k]) => (k === s.head ? `HEAD → ${k}` : k)),
    ...Object.entries(s.remote ?? {}).filter(([, v]) => v === id).map(([k]) => `origin/${k}`),
  ];

  return (
    <div className="overflow-auto rounded-xl bg-surface-2 p-2" role="img" aria-label="Commit graph">
      <svg width="100%" height={rows.length * ROW + 4} className="block min-w-[260px]">
        {rows.flatMap((id) => (s.commits[id]?.parents ?? []).filter((p) => rows.includes(p)).map((p) => (
          <path key={`${id}-${p}`} d={`M${x(id)} ${y(id)} C ${x(id)} ${y(id) + ROW / 2}, ${x(p)} ${y(p) - ROW / 2}, ${x(p)} ${y(p)}`}
            fill="none" stroke={COLOURS[(lane.get(p) ?? 0) % COLOURS.length]} strokeWidth="2" />
        )))}
        {rows.map((id) => {
          const c = s.commits[id]!;
          const refs = label(id);
          return (
            <g key={id}>
              <circle cx={x(id)} cy={y(id)} r="5" fill={COLOURS[(lane.get(id) ?? 0) % COLOURS.length]} stroke="#fff" strokeWidth="1.5" />
              <text x={W + 6} y={y(id) + 4} fontSize="11.5" fontFamily="ui-monospace, monospace" fill="currentColor" className="text-muted">{id}</text>
              {refs.length > 0 && <text x={W + 62} y={y(id) + 4} fontSize="11.5" fontWeight="700" fill="#B4441E">{refs.join(', ')}</text>}
              <text x={W + 62 + (refs.length ? refs.join(', ').length * 6.6 + 8 : 0)} y={y(id) + 4} fontSize="11.5" fill="currentColor" className="text-ink">{c.message.slice(0, 48)}</text>
            </g>
          );
        })}
      </svg>
    </div>
  );
}

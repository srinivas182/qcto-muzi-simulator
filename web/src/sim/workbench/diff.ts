/**
 * P2a-2: a line diff for the review mode (longest common subsequence; jobs are short files). Each row is kept,
 * added or removed; added and kept rows carry their line number in the new code, which is what the learner marks.
 */
export interface DiffRow { kind: 'same' | 'add' | 'del'; text: string; line: number | null }

export function diffLines(before: string, after: string): DiffRow[] {
  const a = before.replace(/\n$/, '').split('\n');
  const b = after.replace(/\n$/, '').split('\n');
  const n = a.length;
  const m = b.length;
  // lcs[i * w + j]: the longest common run of a[i..] and b[j..] (a flat array, so no unchecked indexing).
  const w = m + 1;
  const lcs = new Int32Array((n + 1) * w);
  const at = (i: number, j: number) => lcs[i * w + j] ?? 0;
  for (let i = n - 1; i >= 0; i--) for (let j = m - 1; j >= 0; j--) lcs[i * w + j] = a[i] === b[j] ? at(i + 1, j + 1) + 1 : Math.max(at(i + 1, j), at(i, j + 1));
  const rows: DiffRow[] = [];
  let i = 0;
  let j = 0;
  while (i < n || j < m) {
    if (i < n && j < m && a[i] === b[j]) { rows.push({ kind: 'same', text: b[j] ?? '', line: j + 1 }); i++; j++; }
    // Removed lines first, then the lines that replace them (as code review tools show them).
    else if (i < n && (j >= m || at(i + 1, j) >= at(i, j + 1))) { rows.push({ kind: 'del', text: a[i] ?? '', line: null }); i++; }
    else { rows.push({ kind: 'add', text: b[j] ?? '', line: j + 1 }); j++; }
  }

  return rows;
}

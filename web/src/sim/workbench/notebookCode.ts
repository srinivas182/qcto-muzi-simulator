/**
 * P2b-2: a notebook's code cells as one program (kept out of the shared core, which the app bundles: only the web
 * and the checking engine need it). The server builds the same in ScenarioContent::cleanWorkbench.
 */
import type { NotebookCell } from '@simuwork/core';

/** The notebook's code cells as one program, with the learner's (or the reference) code in the editable cells. */
export function notebookCode(cells: NotebookCell[], which: 'source' | 'solution', sources?: string[]): string {
  let i = 0;
  return cells.flatMap((c) => {
    if (c.kind !== 'code') return [];
    const mine = c.edit ? (sources ? sources[i++] ?? c.source : which === 'solution' ? (c.solution ?? c.source) : c.source) : c.source;
    return [mine];
  }).join('\n\n');
}

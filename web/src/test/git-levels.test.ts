// @vitest-environment node
/**
 * P2b-3: the checking engine for Git jobs. Every job's reference solution is played from its starting repository:
 * every command must work and every goal must be met at the end, and the start must not already meet them all
 * (otherwise there is nothing to do). Plus the Git behaviours the jobs rely on.
 */
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import type { GitLevel } from '@simuwork/core';
import { goalMet, merge3, play, run, startState, words } from '../sim/git/engine';

const DIR = join(__dirname, '../../../api/database/data/git');
const files = readdirSync(DIR).filter((f) => f.endsWith('.json')).sort();
type File = { code: string; outcomes: string[]; content: { scene: string; outcome: string; git: GitLevel } };

describe('checking engine: every Git job is proven', () => {
  it('finds the jobs', () => { expect(files.length).toBeGreaterThanOrEqual(6); });
  for (const f of files) {
    it(f, () => {
      const job = JSON.parse(readFileSync(join(DIR, f), 'utf8')) as File;
      const g = job.content.git;
      expect(job.content.scene).toBe('git-terminal');
      expect(job.outcomes.every((o) => /^PM\d{2}-PA\d{4}$/.test(o)), `${job.code}: outcome suffixes`).toBe(true);
      expect(job.outcomes).toContain(job.content.outcome);
      const start = startState(g.start);
      expect(g.goals.every((x) => goalMet(start, x)), `${job.code}: the start already meets every goal`).toBe(false);
      const r = play(g.start, g.solution ?? []);
      expect(r.failed, `${job.code}: a solution step fails`).toBeNull();
      g.goals.forEach((x, i) => expect(goalMet(r.state, x), `${job.code}: goal ${i + 1} (${x.kind}) not met`).toBe(true));
      expect(g.hints.length).toBeGreaterThan(0);
    });
  }
});

describe('the small Git', () => {
  const base = { commits: [{ id: 'c1', parents: [], message: 'first', tree: { 'a.txt': 'one\ntwo\nthree' } }], branches: { main: 'c1' }, head: 'main' };

  it('stages, commits and reports status like Git', () => {
    let s = startState({ ...base, files: { 'b.txt': 'new' } });
    expect(run(s, 'git status').state.head).toBe('main');
    expect(run(s, 'git status').out).toContain('Untracked files:');
    expect(run(s, 'git commit -m "x"').ok).toBe(false); // nothing staged
    s = run(s, 'git add b.txt').state;
    expect(run(s, 'git status').out).toContain('\tnew file:   b.txt');
    expect(run(s, 'git commit').out[0]).toMatch(/Add a message/);
    s = run(s, 'git commit -m "Add b"').state;
    expect(run(s, 'git status').out).toContain('nothing to commit, working tree clean');
    expect(run(s, 'npm test').out[0]).toMatch(/command not found/);
  });

  it('refuses to switch with uncommitted changes, and fast-forwards a merge', () => {
    let s = startState(base);
    s = run(s, 'git switch -c fix').state;
    s = { ...s, files: { 'a.txt': 'one\nTWO\nthree' } };
    expect(run(s, 'git switch main').ok).toBe(false);
    s = run(run(s, 'git add .').state, 'git commit -m "fix two"').state;
    s = run(s, 'git switch main').state;
    const m = run(s, 'git merge fix');
    expect(m.out).toContain('Fast-forward');
    expect(m.state.branches.main).toBe(m.state.branches.fix);
  });

  it('marks only the stretch both sides changed, as diff3 does', () => {
    expect(merge3('one\ntwo\nthree', 'ONE\ntwo\nthree', 'one\ntwo\nTHREE', 'x')).toEqual({ text: 'ONE\ntwo\nTHREE', clean: true });
    const c = merge3('one\ntwo\nthree', 'one\n2\nthree', 'one\nzwei\nthree', 'fix');
    expect(c).toEqual({ text: 'one\n<<<<<<< HEAD\n2\n=======\nzwei\n>>>>>>> fix\nthree', clean: false });
  });

  it('will not commit a file that still has conflict markers', () => {
    const start = { commits: [base.commits[0]!, { id: 'c2', parents: ['c1'], message: 'a', tree: { 'a.txt': 'one\n2\nthree' } }, { id: 'c3', parents: ['c1'], message: 'b', tree: { 'a.txt': 'one\nzwei\nthree' } }], branches: { main: 'c2', b: 'c3' }, head: 'main' };
    let s = run(startState(start), 'git merge b').state;
    expect(s.merging).not.toBeNull();
    s = run(s, 'git add a.txt').state;
    expect(run(s, 'git commit -m "merge"').out[0]).toMatch(/conflict markers/);
    s = run({ ...s, files: { 'a.txt': 'one\n2\nthree' } }, 'git add a.txt').state;
    const done = run(s, 'git commit -m "merge b"').state;
    expect(done.commits[done.branches.main!]!.parents).toEqual(['c2', 'c3']);
  });

  it('rejects a push the remote is ahead of, and opens and merges pull requests only for pushed branches', () => {
    const start = { ...base, remote: { main: 'c1' } };
    let s = run(startState(start), 'git switch -c feat').state;
    s = run(run({ ...s, files: { 'a.txt': 'x' } }, 'git add .').state, 'git commit -m "x"').state;
    expect(run(s, 'gh pr create --title "X" --base main').out[0]).toMatch(/Push your branch first/);
    s = run(s, 'git push -u origin feat').state;
    s = run(s, 'gh pr create --title "X" --base main').state;
    s = run(s, 'gh pr merge').state;
    expect(s.remote!.main).toBe(s.branches.feat);
    const behind = startState({ ...base, branches: { main: 'c1' }, remote: { main: 'c2' }, commits: [...base.commits, { id: 'c2', parents: ['c1'], message: 'theirs', tree: { 'a.txt': 'z' } }] });
    const local = run(run({ ...behind, files: { 'a.txt': 'one\ntwo\nthree', 'b.txt': 'b' } }, 'git add b.txt').state, 'git commit -m "mine"').state;
    expect(run(local, 'git push').out[0]).toMatch(/rejected/);
  });

  it('keeps quoted words together', () => {
    expect(words('git commit -m "Add zone C"')).toEqual(['git', 'commit', '-m', 'Add zone C']);
  });
});

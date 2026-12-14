/**
 * P2b-3: a small Git that runs in the browser, for the Git simulator. Enough of Git for workplace jobs: files and
 * the staging area, commits, branches, switching, merging (fast-forward and three-way, with conflicts the learner
 * resolves), a remote with push and pull, and pull requests. Pure and deterministic (no clock, no random ids), so a
 * level's reference solution is proven in CI exactly as a learner would play it.
 */
export type Tree = Record<string, string>;
export interface GitCommit { id: string; parents: string[]; message: string; tree: Tree; author: string }
export interface GitPr { number: number; branch: string; base: string; title: string; merged: boolean }
export interface GitState {
  files: Tree;
  index: Tree;
  commits: Record<string, GitCommit>;
  branches: Record<string, string>;
  head: string;
  /** origin: branch name to commit id. Commits live in one store, as if always fetched. */
  remote: Record<string, string> | null;
  upstream: Record<string, string>;
  merging: { theirs: string; label: string } | null;
  prs: GitPr[];
  seq: number;
  user: string;
}

export type { GitGoal, GitStart, GitStep } from '@simuwork/core';
import type { GitGoal, GitStart, GitStep } from '@simuwork/core';

export function startState(s: GitStart): GitState {
  const commits: Record<string, GitCommit> = {};
  for (const c of s.commits) commits[c.id] = { id: c.id, parents: c.parents, message: c.message, tree: { ...c.tree }, author: c.author ?? 'Team' };
  const headTree = commits[s.branches[s.head] ?? '']?.tree ?? {};
  return {
    files: { ...headTree, ...(s.files ?? {}) },
    index: { ...headTree },
    commits,
    branches: { ...s.branches },
    head: s.head,
    remote: s.remote ? { ...s.remote } : null,
    upstream: {},
    merging: null,
    prs: [],
    seq: 0,
    user: s.user ?? 'You',
  };
}

const clone = (s: GitState): GitState => ({
  ...s, files: { ...s.files }, index: { ...s.index }, commits: { ...s.commits }, branches: { ...s.branches },
  remote: s.remote ? { ...s.remote } : null, upstream: { ...s.upstream }, prs: s.prs.map((p) => ({ ...p })),
});

const same = (a: Tree, b: Tree) => { const ka = Object.keys(a); return ka.length === Object.keys(b).length && ka.every((k) => a[k] === b[k]); };
const tipTree = (s: GitState, id: string | undefined): Tree => (id ? s.commits[id]?.tree ?? {} : {});
export const headId = (s: GitState): string | undefined => s.branches[s.head];

/** Deterministic short ids: a hash of the commit's content and its number in this session. */
function newId(s: GitState, parents: string[], message: string, tree: Tree): string {
  let h = 2166136261 ^ s.seq;
  const text = `${parents.join(',')}\n${message}\n${JSON.stringify(Object.entries(tree).sort())}\n${s.seq}`;
  for (let i = 0; i < text.length; i++) { h ^= text.charCodeAt(i); h = Math.imul(h, 16777619); }
  return (h >>> 0).toString(16).padStart(8, '0').slice(0, 7);
}

/** True when `a` is `b` or one of its ancestors. */
export function isAncestor(s: GitState, a: string | undefined, b: string | undefined): boolean {
  if (!a || !b) return false;
  const seen = new Set<string>();
  const stack = [b];
  while (stack.length) {
    const id = stack.pop()!;
    if (id === a) return true;
    if (seen.has(id)) continue;
    seen.add(id);
    stack.push(...(s.commits[id]?.parents ?? []));
  }
  return false;
}

function mergeBase(s: GitState, a: string, b: string): string | undefined {
  const anc = new Set<string>();
  const stack = [a];
  while (stack.length) { const id = stack.pop()!; if (anc.has(id)) continue; anc.add(id); stack.push(...(s.commits[id]?.parents ?? [])); }
  const queue = [b];
  const seen = new Set<string>();
  while (queue.length) { const id = queue.shift()!; if (anc.has(id)) return id; if (seen.has(id)) continue; seen.add(id); queue.push(...(s.commits[id]?.parents ?? [])); }
  return undefined;
}

/** Splits a command line into words, keeping "quoted text" together. */
export function words(line: string): string[] {
  const out: string[] = [];
  const re = /"([^"]*)"|'([^']*)'|(\S+)/g;
  let m: RegExpExecArray | null;
  while ((m = re.exec(line)) !== null) out.push(m[1] ?? m[2] ?? m[3]!);
  return out;
}

const changed = (from: Tree, to: Tree): { path: string; how: 'new file' | 'modified' | 'deleted' }[] => {
  const paths = [...new Set([...Object.keys(from), ...Object.keys(to)])].sort();
  return paths.flatMap((p) => (from[p] === to[p] ? [] : [{ path: p, how: from[p] === undefined ? 'new file' as const : to[p] === undefined ? 'deleted' as const : 'modified' as const }]));
};

export interface GitResult { state: GitState; out: string[]; ok: boolean }

/** Runs one command line. The state passed in is never changed. */
export function run(prev: GitState, line: string): GitResult {
  const s = clone(prev);
  const w = words(line.trim());
  const out: string[] = [];
  const fail = (msg: string): GitResult => ({ state: prev, out: [msg], ok: false });
  const done = (): GitResult => ({ state: s, out, ok: true });
  if (w.length === 0) return { state: prev, out: [], ok: true };
  if (w[0] === 'gh') return gh(s, prev, w.slice(1));
  if (w[0] !== 'git') return fail(`${w[0]}: command not found. Commands here start with git (or gh for pull requests). Type help to see them.`);
  const [cmd, ...args] = w.slice(1);
  const flags = new Set(args.filter((a) => a.startsWith('-')));
  const plain = args.filter((a) => !a.startsWith('-'));
  const tip = headId(s);
  const headTree = tipTree(s, tip);
  const dirty = !same(s.files, s.index) || !same(s.index, headTree);

  switch (cmd) {
    case 'status': {
      out.push(`On branch ${s.head}`);
      if (s.merging) out.push(`You are merging ${s.merging.label}. Fix the conflicts, git add the files, then git commit.`);
      const staged = changed(headTree, s.index);
      const unstaged = changed(s.index, s.files).filter((c) => c.how !== 'new file');
      const untracked = changed(s.index, s.files).filter((c) => c.how === 'new file');
      if (staged.length) out.push('Changes to be committed:', ...staged.map((c) => `\t${c.how}:   ${c.path}`));
      if (unstaged.length) out.push('Changes not staged for commit:', ...unstaged.map((c) => `\t${c.how}:   ${c.path}`));
      if (untracked.length) out.push('Untracked files:', ...untracked.map((c) => `\t${c.path}`));
      if (!staged.length && !unstaged.length && !untracked.length) out.push('nothing to commit, working tree clean');
      return done();
    }
    case 'add': {
      if (plain.length === 0 && !flags.has('-A') && !flags.has('--all')) return fail('Nothing specified, nothing added. Try git add <file> or git add .');
      const all = flags.has('-A') || flags.has('--all') || plain.includes('.');
      const paths = all ? [...new Set([...Object.keys(s.files), ...Object.keys(s.index)])] : plain;
      for (const p of paths) {
        if (!(p in s.files) && !(p in s.index)) return fail(`fatal: pathspec '${p}' did not match any files`);
        if (p in s.files) s.index[p] = s.files[p]!; else delete s.index[p];
      }
      return done();
    }
    case 'commit': {
      const mi = args.findIndex((a) => a === '-m' || a === '-am');
      const message = mi >= 0 ? args[mi + 1] : undefined;
      if (!message) return fail('Add a message: git commit -m "what you changed and why"');
      if (args[mi] === '-am' || flags.has('-a')) for (const p of Object.keys(s.index)) { if (p in s.files) s.index[p] = s.files[p]!; else delete s.index[p]; }
      if (Object.values(s.index).some((v) => v.includes('<<<<<<<'))) return fail('error: a file still has conflict markers (<<<<<<<). Fix it in the editor, git add it, then commit.');
      if (!s.merging && same(s.index, headTree)) return fail('nothing to commit (use git add to stage your changes)');
      const parents = [tip, ...(s.merging ? [s.merging.theirs] : [])].filter((x): x is string => !!x);
      s.seq++;
      const id = newId(s, parents, message, s.index);
      s.commits[id] = { id, parents, message, tree: { ...s.index }, author: s.user };
      s.branches[s.head] = id;
      s.merging = null;
      out.push(`[${s.head} ${id}] ${message}`);
      return done();
    }
    case 'branch': {
      if (plain.length === 0) { out.push(...Object.keys(s.branches).sort().map((b) => `${b === s.head ? '*' : ' '} ${b}`)); return done(); }
      if (flags.has('-d') || flags.has('-D')) {
        const b = plain[0]!;
        if (b === s.head) return fail(`error: cannot delete branch '${b}' while you are on it`);
        if (!(b in s.branches)) return fail(`error: branch '${b}' not found`);
        delete s.branches[b];
        out.push(`Deleted branch ${b}.`);
        return done();
      }
      return create(s, plain[0]!, false, out, fail, done, tip);
    }
    case 'switch':
    case 'checkout': {
      const make = flags.has('-c') || flags.has('-b');
      const name = plain[0];
      if (!name) return fail(`Say which branch: git ${cmd} <branch>`);
      if (make) return create(s, name, true, out, fail, done, tip, dirty);
      if (!(name in s.branches)) {
        if (s.remote && name in s.remote) { s.branches[name] = s.remote[name]!; s.upstream[name] = name; }
        else return fail(`fatal: invalid reference: ${name}`);
      }
      if (name === s.head) { out.push(`Already on '${name}'`); return done(); }
      if (dirty) return fail('error: you have changes that are not committed. Commit them (or undo them with git restore) before switching branches.');
      if (s.merging) return fail('error: finish the merge first (or git merge --abort).');
      s.head = name;
      s.files = { ...tipTree(s, s.branches[name]) };
      s.index = { ...s.files };
      out.push(`Switched to branch '${name}'`);
      return done();
    }
    case 'merge': {
      if (flags.has('--abort')) {
        if (!s.merging) return fail('fatal: there is no merge to abort');
        s.merging = null; s.files = { ...headTree }; s.index = { ...headTree };
        out.push('Merge aborted.');
        return done();
      }
      const name = plain[0];
      if (!name) return fail('Say which branch to merge: git merge <branch>');
      return merge(s, name, out, fail, done, dirty);
    }
    case 'log': {
      const seen = new Set<string>();
      const stack = tip ? [tip] : [];
      const ids: string[] = [];
      while (stack.length) { const id = stack.shift()!; if (seen.has(id)) continue; seen.add(id); ids.push(id); stack.push(...(s.commits[id]?.parents ?? [])); }
      for (const id of ids.slice(0, 30)) {
        const c = s.commits[id]!;
        const refs = Object.entries(s.branches).filter(([, v]) => v === id).map(([k]) => (k === s.head ? `HEAD -> ${k}` : k));
        const remote = Object.entries(s.remote ?? {}).filter(([, v]) => v === id).map(([k]) => `origin/${k}`);
        out.push(`${id}${refs.length + remote.length ? ` (${[...refs, ...remote].join(', ')})` : ''} ${c.message}${flags.has('--oneline') ? '' : `  — ${c.author}`}`);
      }
      if (!ids.length) out.push('No commits yet.');
      return done();
    }
    case 'diff': {
      const from = flags.has('--staged') || flags.has('--cached') ? headTree : s.index;
      const to = flags.has('--staged') || flags.has('--cached') ? s.index : s.files;
      for (const c of changed(from, to)) {
        out.push(`--- ${c.path}`);
        const a = (from[c.path] ?? '').split('\n');
        const b = (to[c.path] ?? '').split('\n');
        for (const l of a) if (!b.includes(l)) out.push(`-${l}`);
        for (const l of b) if (!a.includes(l)) out.push(`+${l}`);
      }
      return done();
    }
    case 'restore': {
      const staged = flags.has('--staged');
      for (const p of plain) {
        if (staged) { if (p in headTree) s.index[p] = headTree[p]!; else delete s.index[p]; }
        else if (p in s.index) s.files[p] = s.index[p]!; else return fail(`error: pathspec '${p}' did not match any file known to git`);
      }
      return done();
    }
    case 'fetch': { out.push(s.remote ? 'Fetched from origin.' : 'fatal: no remote called origin'); return s.remote ? done() : fail(out[0]!); }
    case 'push': {
      if (!s.remote) return fail("fatal: 'origin' does not appear to be a git repository");
      const branch = plain[1] ?? plain[0] ?? s.head;
      const name = branch === 'origin' ? s.head : branch;
      const local = s.branches[name];
      if (!local) return fail(`error: src refspec ${name} does not match any`);
      const theirs = s.remote[name];
      if (theirs && !isAncestor(s, theirs, local)) return fail(`! [rejected] ${name} -> ${name} (fetch first)\nThe remote has work you don't have. Run git pull first, then push again.`);
      if (theirs === local) { out.push('Everything up-to-date'); return done(); }
      s.remote[name] = local;
      if (flags.has('-u') || flags.has('--set-upstream')) s.upstream[name] = name;
      out.push(`To origin\n   ${theirs ?? '(new branch)'} -> ${local}  ${name} -> ${name}`);
      return done();
    }
    case 'pull': {
      if (!s.remote) return fail("fatal: 'origin' does not appear to be a git repository");
      const name = plain[1] ?? s.upstream[s.head] ?? s.head;
      if (!(name in s.remote)) return fail(`fatal: couldn't find remote ref ${name}`);
      return mergeId(s, s.remote[name]!, `origin/${name}`, out, fail, done, dirty);
    }
    case 'help': return { state: prev, out: [HELP], ok: true };
    default: return fail(`git: '${cmd ?? ''}' is not a git command here. Type help to see the commands.`);
  }
}

export const HELP = [
  'git status · git add <file> | . · git commit -m "message" · git log --oneline · git diff',
  'git branch [name] · git switch <branch> · git switch -c <new> · git merge <branch> · git merge --abort',
  'git push [-u] origin <branch> · git pull · git restore <file>',
  'gh pr create --title "…" --base main · gh pr merge',
  'Edit a file: click it in Files, change it, then Save.',
].join('\n');

function create(s: GitState, name: string, switchTo: boolean, out: string[], fail: (m: string) => GitResult, done: () => GitResult, tip: string | undefined, dirty = false): GitResult {
  if (!/^[\w][\w./-]{0,40}$/.test(name)) return fail(`fatal: '${name}' is not a valid branch name`);
  if (name in s.branches) return fail(`fatal: a branch named '${name}' already exists`);
  if (!tip) return fail('fatal: make a first commit before creating branches');
  s.branches[name] = tip;
  if (switchTo) {
    // Uncommitted changes come along to the new branch (both start at the same commit).
    void dirty;
    s.head = name;
    out.push(`Switched to a new branch '${name}'`);
  }
  return done();
}

function merge(s: GitState, name: string, out: string[], fail: (m: string) => GitResult, done: () => GitResult, dirty: boolean): GitResult {
  const theirs = name.startsWith('origin/') ? s.remote?.[name.slice(7)] : s.branches[name];
  if (!theirs) return fail(`merge: ${name} - not something we can merge`);
  return mergeId(s, theirs, name, out, fail, done, dirty);
}

function mergeId(s: GitState, theirs: string, label: string, out: string[], fail: (m: string) => GitResult, done: () => GitResult, dirty: boolean): GitResult {
  if (s.merging) return fail('error: you are in the middle of a merge. Fix the conflicts and commit (or git merge --abort).');
  const ours = headId(s);
  if (dirty) return fail('error: commit your changes before merging.');
  if (!ours || isAncestor(s, theirs, ours)) { out.push('Already up to date.'); return done(); }
  if (isAncestor(s, ours, theirs)) {
    s.branches[s.head] = theirs;
    s.files = { ...tipTree(s, theirs) };
    s.index = { ...s.files };
    out.push(`Updating ${ours}..${theirs}`, 'Fast-forward');
    return done();
  }
  const base = tipTree(s, mergeBase(s, ours, theirs));
  const a = tipTree(s, ours);
  const b = tipTree(s, theirs);
  const result: Tree = {};
  const conflicts: string[] = [];
  for (const p of [...new Set([...Object.keys(base), ...Object.keys(a), ...Object.keys(b)])].sort()) {
    const [o, x, y] = [base[p], a[p], b[p]];
    if (x === y) { if (x !== undefined) result[p] = x; }
    else if (x === o) { if (y !== undefined) result[p] = y; }
    else if (y === o) { if (x !== undefined) result[p] = x; }
    else {
      const merged = x !== undefined && y !== undefined ? merge3(o ?? '', x, y, label) : { text: `<<<<<<< HEAD\n${x ?? ''}\n=======\n${y ?? ''}\n>>>>>>> ${label}\n`, clean: false };
      if (!merged.clean) conflicts.push(p);
      result[p] = merged.text;
    }
  }
  s.files = { ...result };
  if (conflicts.length) {
    s.index = { ...result };
    s.merging = { theirs, label };
    out.push(...conflicts.map((p) => `CONFLICT (content): Merge conflict in ${p}`), 'Automatic merge failed; fix conflicts and then commit the result.');
    return { state: s, out, ok: true };
  }
  s.seq++;
  const message = `Merge ${label} into ${s.head}`;
  const id = newId(s, [ours, theirs], message, result);
  s.commits[id] = { id, parents: [ours, theirs], message, tree: { ...result }, author: s.user };
  s.branches[s.head] = id;
  s.index = { ...result };
  out.push(`Merge made by the 'ort' strategy: ${message}`);
  return done();
}

function gh(s: GitState, prev: GitState, w: string[]): GitResult {
  const fail = (msg: string): GitResult => ({ state: prev, out: [msg], ok: false });
  if (w[0] !== 'pr') return fail('gh: here you can use gh pr create and gh pr merge.');
  if (!s.remote) return fail('gh: this repository has no remote');
  if (w[1] === 'create') {
    const ti = w.indexOf('--title');
    const bi = w.indexOf('--base');
    const title = ti >= 0 ? w[ti + 1] : undefined;
    const base = bi >= 0 ? w[bi + 1]! : 'main';
    if (!title) return fail('Give the pull request a title: gh pr create --title "what it does" --base main');
    if (s.head === base) return fail(`You are on ${base}. Create the pull request from your own branch.`);
    if (s.remote[s.head] !== s.branches[s.head]) return fail(`Push your branch first: git push -u origin ${s.head}`);
    if (!(base in s.remote)) return fail(`The base branch ${base} is not on origin.`);
    if (s.prs.some((p) => p.branch === s.head && !p.merged)) return fail('A pull request for this branch is already open.');
    const number = s.prs.length + 1;
    s.prs.push({ number, branch: s.head, base, title, merged: false });
    return { state: s, out: [`Opened pull request #${number}: ${title} (${s.head} → ${base})`], ok: true };
  }
  if (w[1] === 'merge') {
    const pr = [...s.prs].reverse().find((p) => !p.merged && (w[2] ? String(p.number) === w[2].replace('#', '') : true));
    if (!pr) return fail('There is no open pull request to merge.');
    const head = s.remote[pr.branch]!;
    const base = s.remote[pr.base]!;
    if (isAncestor(s, base, head)) s.remote[pr.base] = head;
    else {
      s.seq++;
      const merged = { ...s.commits[base]!.tree, ...s.commits[head]!.tree };
      const id = newId(s, [base, head], `Merge pull request #${pr.number}`, merged);
      s.commits[id] = { id, parents: [base, head], message: `Merge pull request #${pr.number} from ${pr.branch}`, tree: merged, author: s.user };
      s.remote[pr.base] = id;
    }
    pr.merged = true;
    return { state: s, out: [`Merged pull request #${pr.number} into ${pr.base} on origin. Run git switch ${pr.base} and git pull to get it.`], ok: true };
  }
  return fail('gh: here you can use gh pr create and gh pr merge.');
}

/** Saves an edit made in the file editor (the working tree only, as in a real editor). */
export function edit(s: GitState, path: string, content: string): GitState {
  return { ...s, files: { ...s.files, [path]: content } };
}

/** Whether one goal is met by this state. */
export function goalMet(s: GitState, g: GitGoal): boolean {
  const tree = (b?: string) => tipTree(s, b ? s.branches[b] : headId(s));
  switch (g.kind) {
    case 'committed': { const t = tree(g.branch); return g.path in t && (g.contains === undefined || t[g.path]!.includes(g.contains)); }
    case 'clean': return !s.merging && same(s.files, s.index) && same(s.index, tree());
    case 'branch': return g.name in s.branches;
    case 'no-branch': return !(g.name in s.branches);
    case 'on': return s.head === g.name;
    case 'merged': return isAncestor(s, s.branches[g.from] ?? s.remote?.[g.from], s.branches[g.into]);
    case 'pushed': return !!s.remote && !!s.branches[g.branch] && s.remote[g.branch] === s.branches[g.branch];
    case 'pr': return s.prs.some((p) => p.branch === g.branch && (g.merged === undefined || p.merged === g.merged));
    case 'no-markers': {
      const clear = (t: Tree) => Object.values(t).every((v) => !v.includes('<<<<<<<') && !v.includes('>>>>>>>'));
      // On the branch you are on, the files on disk count too: a conflict you haven't fixed is still there.
      return clear(tree(g.branch)) && (g.branch !== undefined && g.branch !== s.head ? true : clear(s.files));
    }
    case 'remote-has': { const t = tipTree(s, s.remote?.[g.branch]); return (t[g.path] ?? '').includes(g.contains); }
  }
}

/** Plays a level's steps (commands and file edits) from its start; stops at the first command that fails. */
export function play(start: GitStart, steps: GitStep[]): { state: GitState; failed: string | null } {
  let s = startState(start);
  for (const step of steps) {
    if (typeof step === 'string') {
      const r = run(s, step);
      if (!r.ok) return { state: s, failed: `${step}: ${r.out.join(' ')}` };
      s = r.state;
    } else s = edit(s, step.edit, step.content);
  }
  return { state: s, failed: null };
}

/** Line pairs (base index, other index) that both files share, in order (longest common subsequence). */
function matches(a: string[], b: string[]): [number, number][] {
  const n = a.length;
  const m = b.length;
  const dp: number[][] = Array.from({ length: n + 1 }, () => new Array<number>(m + 1).fill(0));
  for (let i = n - 1; i >= 0; i--) for (let j = m - 1; j >= 0; j--) dp[i]![j] = a[i] === b[j] ? dp[i + 1]![j + 1]! + 1 : Math.max(dp[i + 1]![j]!, dp[i]![j + 1]!);
  const out: [number, number][] = [];
  let i = 0;
  let j = 0;
  while (i < n && j < m) {
    if (a[i] === b[j]) { out.push([i, j]); i++; j++; } else if (dp[i + 1]![j]! >= dp[i]![j + 1]!) i++; else j++;
  }
  return out;
}

/**
 * Three-way merge of one file, line by line (as diff3): where only one side changed a stretch, that change wins;
 * where both changed the same stretch differently, conflict markers go round just that stretch.
 */
export function merge3(base: string, ours: string, theirs: string, label: string): { text: string; clean: boolean } {
  const o = base.split('\n');
  const a = ours.split('\n');
  const b = theirs.split('\n');
  const ma = new Map(matches(o, a));
  const mb = new Map(matches(o, b));
  // Base lines kept unchanged on both sides are the fixed points between chunks.
  const stable = o.map((_, i) => i).filter((i) => ma.has(i) && mb.has(i));
  const out: string[] = [];
  let clean = true;
  let [po, pa, pb] = [0, 0, 0];
  for (const i of [...stable, o.length]) {
    const [na, nb] = i < o.length ? [ma.get(i)!, mb.get(i)!] : [a.length, b.length];
    const co = o.slice(po, i);
    const ca = a.slice(pa, na);
    const cb = b.slice(pb, nb);
    const eq = (x: string[], y: string[]) => x.length === y.length && x.every((l, k) => l === y[k]);
    if (eq(ca, co)) out.push(...cb);
    else if (eq(cb, co) || eq(ca, cb)) out.push(...ca);
    else { clean = false; out.push('<<<<<<< HEAD', ...ca, '=======', ...cb, `>>>>>>> ${label}`); }
    if (i < o.length) out.push(o[i]!);
    [po, pa, pb] = [i + 1, na + 1, nb + 1];
  }
  return { text: out.join('\n'), clean };
}

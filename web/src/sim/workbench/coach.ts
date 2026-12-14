/**
 * P2a common-mistake coach (JavaScript). Looks at the learner's code and the checks that failed, and names the
 * mistake in plain words. Each mistake has a tag: tags are kept with the attempt, so fresh practice (P2d) can
 * target the mistakes a learner keeps making. Pure, so it is unit-tested directly.
 */
import type { RunResult } from '../desk/code';

export type MistakeTag =
  | 'syntax' | 'endless-loop' | 'not-defined' | 'not-a-function' | 'no-return' | 'text-not-number'
  | 'joined-text' | 'nan' | 'assign-in-if' | 'loose-equals' | 'off-by-one' | 'wrong-value';

/** Strip strings and comments, so a "=" inside text is not taken for code. */
const codeOnly = (code: string) => code
  .replace(/\/\*[\s\S]*?\*\//g, ' ')
  .replace(/\/\/[^\n]*/g, ' ')
  .replace(/(["'`])(?:\\.|(?!\1)[^\\\n])*\1/g, '""');

const unquote = (s: string) => (s.length >= 2 && s.startsWith('"') && s.endsWith('"') ? s.slice(1, -1) : null);
const isNumber = (s: string) => s.trim() !== '' && !Number.isNaN(Number(s));

/** The mistakes found, most useful first (at most three). Empty when every check passed. */
export function coach(code: string, run: RunResult): MistakeTag[] {
  const tags: MistakeTag[] = [];
  const add = (t: MistakeTag) => { if (!tags.includes(t)) tags.push(t); };
  const src = codeOnly(code);
  if (run.timedOut) add('endless-loop');
  if (run.error?.startsWith('SyntaxError')) add('syntax');
  const failed = run.results.filter((r) => !r.ok);
  for (const r of failed) {
    if (/^ReferenceError: .* is not defined/.test(r.got) || run.error?.startsWith('ReferenceError')) add('not-defined');
    else if (/^TypeError: .* is not a function/.test(r.got)) add('not-a-function');
    else if (r.got === 'undefined' && r.expected !== 'undefined') add('no-return');
    else if (r.got === 'NaN') add('nan');
    else {
      const text = unquote(r.got);
      if (text !== null && isNumber(r.expected)) {
        // "71.29" for 71.29 is text that looks right; "23" for 5 is text joined with +.
        add(Number(text) === Number(r.expected) ? 'text-not-number' : 'joined-text');
      }
    }
  }
  if (failed.length > 0 || run.error) {
    if (/\b(?:if|while)\s*\([^)]*[^=!<>]=[^=>][^)]*\)/.test(src)) add('assign-in-if');
    if (/<=\s*[\w.]+\.length\b/.test(src)) add('off-by-one');
    if (/[^=!<>]==[^=]|!=[^=]/.test(src)) add('loose-equals');
    if (tags.length === 0 && failed.length > 0) add('wrong-value');
  }

  return tags.slice(0, 3);
}

/** The line of the first problem the coach can point at, for the editor's marker (1-based), or null. */
export function lineOf(code: string, tag: MistakeTag): number | null {
  const lines = code.split('\n');
  const find = (re: RegExp) => { const i = lines.findIndex((l) => re.test(codeOnly(l))); return i < 0 ? null : i + 1; };
  switch (tag) {
    case 'text-not-number': return find(/\.toFixed\(|String\(|`/) ?? find(/\breturn\b/);
    case 'no-return': return find(/\bfunction\b|=>/);
    case 'assign-in-if': return find(/\b(?:if|while)\s*\([^)]*[^=!<>]=[^=>]/);
    case 'off-by-one': return find(/<=\s*[\w.]+\.length\b/);
    case 'loose-equals': return find(/[^=!<>]==[^=]|!=[^=]/);
    default: return null;
  }
}

/** P2b-1: the Python mistakes the coach names (kept with the attempt, like the JavaScript ones). */
export type PyMistakeTag =
  | 'py-syntax' | 'py-indent' | 'py-assign-in-if' | 'endless-loop' | 'py-not-defined' | 'py-no-return' | 'py-str-int'
  | 'py-text-not-number' | 'py-range' | 'py-int-div' | 'py-mutate-loop' | 'py-key' | 'wrong-value';

/** Python without its strings and comments. */
const pyCodeOnly = (code: string) => code
  .replace(/("""|''')[\s\S]*?\1/g, '""')
  .replace(/#[^\n]*/g, ' ')
  .replace(/(["'])(?:\\.|(?!\1)[^\\\n])*\1/g, '""');

/** The Python mistakes found, most useful first (at most three). Empty when every check passed. */
export function coachPy(code: string, run: RunResult): PyMistakeTag[] {
  const tags: PyMistakeTag[] = [];
  const add = (t: PyMistakeTag) => { if (!tags.includes(t)) tags.push(t); };
  const src = pyCodeOnly(code);
  const errors = [run.error ?? '', ...run.results.filter((r) => !r.ok).map((r) => r.got)];
  if (run.timedOut || errors.some((e) => e.startsWith('TimeoutError'))) add('endless-loop');
  if (errors.some((e) => /^(IndentationError|TabError)/.test(e))) add('py-indent');
  if (errors.some((e) => e.startsWith('SyntaxError'))) add(/\b(?:if|elif|while)\b[^:\n]*[^=!<>]=[^=][^:\n]*:/.test(src) ? 'py-assign-in-if' : 'py-syntax');
  const failed = run.results.filter((r) => !r.ok);
  for (const r of failed) {
    if (r.got.startsWith('NameError')) add('py-not-defined');
    else if (/^TypeError: (can only concatenate str|unsupported operand type\(s\) for [+\-*/]+: '(int|float)' and 'str'|unsupported operand type\(s\) for [+\-*/]+: 'str' and '(int|float)')/.test(r.got)) add('py-str-int');
    else if (r.got.startsWith('IndexError')) add('py-range');
    else if (r.got.startsWith('KeyError')) add('py-key');
    else if (r.got === 'null' && r.expected !== 'null') add('py-no-return');
    else {
      const text = unquote(r.got);
      if (text !== null && isNumber(r.expected)) add('py-text-not-number');
      else if (isNumber(r.got) && isNumber(r.expected) && Number.isInteger(Number(r.expected)) && !Number.isInteger(Number(r.got)) && /[^/]\/[^/=]/.test(src)) add('py-int-div');
    }
  }
  if (failed.length > 0 || run.error) {
    if (/range\(\s*len\([^)]*\)\s*\+\s*1\s*\)|range\(\s*1\s*,\s*len\(/.test(src)) add('py-range');
    if (/^\s*for\s+(\w+)\s+in\s+(\w+)\s*:[\s\S]*?\b\2\.(remove|append|pop|insert)\(/m.test(src)) add('py-mutate-loop');
    if (tags.length === 0 && failed.length > 0) add('wrong-value');
  }
  return tags.slice(0, 3);
}

/** The line to look at for a Python mistake: the line the error names, else the first line that matches. */
export function lineOfPy(code: string, tag: PyMistakeTag, run: RunResult | null): number | null {
  const named = [run?.error ?? '', ...(run?.results ?? []).filter((r) => !r.ok).map((r) => r.got)]
    .map((e) => /\(line (\d+)\)$/.exec(e)).find((m) => m !== null);
  const lines = code.split('\n');
  const find = (re: RegExp) => { const i = lines.findIndex((l) => re.test(pyCodeOnly(l))); return i < 0 ? null : i + 1; };
  switch (tag) {
    case 'py-assign-in-if': return find(/\b(?:if|elif|while)\b[^:\n]*[^=!<>]=[^=][^:\n]*:/);
    case 'py-no-return': return find(/^\s*def\s/);
    case 'py-int-div': return find(/[^/]\/[^/=]/);
    case 'py-mutate-loop': return find(/\.(remove|append|pop|insert)\(/);
    case 'py-range': return find(/range\(/) ?? (named ? Number(named[1]) : null);
    case 'py-text-not-number': return find(/\bstr\(|f["']|\.format\(|round\([^)]*\)\s*\+\s*["']/) ?? find(/\breturn\b/);
    default: return named ? Number(named[1]) : null;
  }
}

/** P2c: the C++ mistakes the coach names (compile errors in plain words, and the usual runtime traps). */
export type CppMistakeTag =
  | 'cpp-semicolon' | 'cpp-undeclared' | 'cpp-types' | 'cpp-compile' | 'cpp-check-name' | 'endless-loop' | 'cpp-crash'
  | 'cpp-int-div' | 'cpp-assign-in-if' | 'cpp-off-by-one' | 'cpp-divide-zero' | 'wrong-value';

/** C++ without its strings and comments. */
const cppCodeOnly = (code: string) => code
  .replace(/\/\*[\s\S]*?\*\//g, ' ')
  .replace(/\/\/[^\n]*/g, ' ')
  .replace(/"(?:\\.|[^"\\\n])*"/g, '""')
  .replace(/'(?:\\.|[^'\\\n])'/g, "''");

/** The C++ mistakes found, most useful first (at most three). Empty when every check passed. */
export function coachCpp(code: string, run: RunResult): CppMistakeTag[] {
  const tags: CppMistakeTag[] = [];
  const add = (t: CppMistakeTag) => { if (!tags.includes(t)) tags.push(t); };
  const src = cppCodeOnly(code);
  const err = run.error ?? '';
  if (err.startsWith('CompileError')) {
    if (/in a check/.test(err)) add('cpp-check-name');
    else if (/expected ['‘]?;|expected ['‘]?,['’]? or ['‘]?;/.test(err)) add('cpp-semicolon');
    else if (/was not declared in this scope|has not been declared|not declared/.test(err)) add('cpp-undeclared');
    else if (/cannot convert|invalid conversion|no match for|invalid operands/.test(err)) add('cpp-types');
    else add('cpp-compile');
  }
  const failed = run.results.filter((r) => !r.ok);
  if (run.timedOut || failed.some((r) => r.got.startsWith('TimeoutError'))) add('endless-loop');
  if (failed.some((r) => /Floating point exception/.test(r.got))) add('cpp-divide-zero');
  if (failed.some((r) => /Segmentation fault|Aborted/.test(r.got))) add(/<=\s*[\w.]+\.size\(\)|<=\s*\w*(len|size|count|n)\b/.test(src) ? 'cpp-off-by-one' : 'cpp-crash');
  for (const r of failed) {
    if (isNumber(r.got) && isNumber(r.expected) && Number.isInteger(Number(r.got)) && !Number.isInteger(Number(r.expected)) && /\b\w+\s*\/\s*\w+/.test(src)) add('cpp-int-div');
  }
  if (failed.length > 0 || err) {
    if (/\b(?:if|while)\s*\([^)]*[^=!<>]=[^=][^)]*\)/.test(src)) add('cpp-assign-in-if');
    if (/<=\s*[\w.]+\.size\(\)/.test(src)) add('cpp-off-by-one');
    if (tags.length === 0 && failed.length > 0) add('wrong-value');
  }
  return tags.slice(0, 3);
}

/** The line to look at for a C++ mistake: the line the compiler names, else the first line that matches. */
export function lineOfCpp(code: string, tag: CppMistakeTag, run: RunResult | null): number | null {
  const named = /\(line (\d+)\)/.exec(run?.error ?? '');
  const lines = code.split('\n');
  const find = (re: RegExp) => { const i = lines.findIndex((l) => re.test(cppCodeOnly(l))); return i < 0 ? null : i + 1; };
  switch (tag) {
    case 'cpp-assign-in-if': return find(/\b(?:if|while)\s*\([^)]*[^=!<>]=[^=]/);
    case 'cpp-off-by-one': return find(/<=\s*[\w.]+\.size\(\)|<=\s*\w*(len|size|count|n)\b/);
    case 'cpp-int-div': return find(/\b\w+\s*\/\s*\w+/);
    default: return named ? Number(named[1]) : null;
  }
}

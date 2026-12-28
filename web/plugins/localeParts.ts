import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import type { Plugin } from 'vite';
import { LOCALE_PARTS, partOf, type LocalePart } from '../../packages/core/src/locales/parts.ts';

const PREFIX = 'virtual:locale/';
const LINE = /^\s*'([^']+)':\s*(.+?),?\s*$/;

/** Keep only one part's entries of a locale source file (one `'key': "value",` per line). */
export function splitLocale(source: string, part: LocalePart | 'nohq' | 'base' | 'code'): Record<string, string> {
  const out: Record<string, string> = {};
  // 'code' (P2a-2): the coding workbench's English, loaded with the workbench itself (its files are the only users).
  const isCode = (key: string) => key.startsWith('code.');
  for (const line of source.split('\n')) {
    const m = LINE.exec(line);
    if (!m) continue;
    const of = partOf(m[1]!);
    // 'base' (U1-2): English for the first load is only what learners use (learner + play); staff text loads with staff screens.
    const keep = part === 'code' ? isCode(m[1]!) : part === 'nohq' ? of !== 'hq' && of !== 'hqcode' && !isCode(m[1]!) : part === 'base' ? (of === 'learner' || of === 'account' || of === 'play') && !isCode(m[1]!) : of === part;
    if (!keep) continue;
    // The value is a JS string literal from our own source file (build time only).
    out[m[1]!] = Function(`"use strict"; return (${m[2]!.replace(/,$/, '')});`)() as string;
  }
  return out;
}

/**
 * `import zuLearner from 'virtual:locale/zu/learner'` gives the learner part of isiZulu as its own small chunk.
 * See packages/core/src/locales/parts.ts.
 */
export function localeParts(): Plugin {
  const dir = fileURLToPath(new URL('../../packages/core/src/locales/', import.meta.url));
  return {
    name: 'simuwork-locale-parts',
    resolveId: (id) => (id.startsWith(PREFIX) ? `\0${id}` : undefined),
    load(id) {
      if (!id.startsWith(`\0${PREFIX}`)) return undefined;
      const [lang, part] = id.slice(PREFIX.length + 1).split('/') as [string, LocalePart | 'nohq' | 'base' | 'code'];
      // 28 Dec 2026: every menu path (from nav.<id> keys), for the access guard, without the menu labels themselves.
      if (lang === 'en' && (part as string) === 'navpaths') {
        const file = `${dir}en.ts`;
        this.addWatchFile(file);
        const paths = readFileSync(file, 'utf8').split('\n').map((l) => LINE.exec(l)?.[1]).filter((k): k is string => !!k && k.startsWith('nav.') && !k.startsWith('nav.top.'))
          .map((k) => '/' + k.slice(4).replace(/\./g, '/'));
        return `export default ${JSON.stringify(paths)};`;
      }
      // 'en/nohq' (B1): English ships in the app shell without the HQ studio text, which loads with HQ screens,
      // and without the coding workbench's text, which loads with the workbench ('en/code', P2a-2).
      if (!/^[a-z]{2}$/.test(lang) || (part !== 'nohq' && part !== 'base' && part !== 'code' && !LOCALE_PARTS.includes(part))) return undefined;
      const file = `${dir}${lang}.ts`;
      this.addWatchFile(file);
      return `export default ${JSON.stringify(splitLocale(readFileSync(file, 'utf8'), part))};`;
    },
  };
}

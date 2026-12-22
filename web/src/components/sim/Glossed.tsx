import { Fragment, useState } from 'react';
import { glossaryParts, type GlossaryGroup } from '@simuwork/core';
import { useI18n } from '../../lib/i18n';

/**
 * SL-2: a line with its job words marked. A job word has a dotted underline and ⓘ; tapping it shows its meaning in
 * one line underneath ("ping: A quick test: does that computer or router answer?"). Tapping again hides it.
 */
export function Glossed({ text, group = 'it', tone = 'light' }: { text: string; group?: GlossaryGroup; tone?: 'light' | 'dark' }) {
  const { t } = useI18n();
  const parts = glossaryParts(text, group);
  const [open, setOpen] = useState<string | null>(null);
  if (!parts.some((p) => p.meaning)) return <>{text}</>;
  const shown = parts.find((p) => p.text === open && p.meaning);
  return (
    <>
      {parts.map((p, i) => (p.meaning ? (
        <button key={i} type="button" aria-expanded={open === p.text} aria-label={t('gl.what', { word: p.text })} onClick={() => setOpen((o) => (o === p.text ? null : p.text))}
          className={tone === 'dark' ? 'inline underline decoration-dotted decoration-2 underline-offset-4' : 'inline text-brand underline decoration-dotted decoration-2 underline-offset-4'}>
          {p.text}<span aria-hidden className="ml-0.5 align-super text-[0.7em]">ⓘ</span>
        </button>
      ) : <Fragment key={i}>{p.text}</Fragment>))}
      {shown && (
        <span role="note" className={tone === 'dark' ? 'mt-2 block rounded-lg bg-white/10 px-3 py-2 text-[14px] font-normal' : 'mt-2 block rounded-lg bg-brand-soft px-3 py-2 text-[14px] font-normal text-ink'}>
          <b>{shown.text}: </b>{shown.meaning}
        </span>
      )}
    </>
  );
}

import { useEffect, useRef, useState } from 'react';
import { Mic, MicOff, Square } from 'lucide-react';
import { matchSpoken } from '@simuwork/core';
import { canDictate, listen, markMicNoteSeen, micNoteSeen } from '../../lib/dictation';
import { useI18n } from '../../lib/i18n';
import { cx } from '../ui';

/**
 * W5.1: say your reply out loud. The words are matched to the closest reply on screen; a confident match counts
 * as choosing it. With `onText` (AI roleplay) the words go into the free-text reply instead.
 */
export function SpeakReply({ replies, onPick, onText }: { replies?: string[]; onPick?: (index: number) => void; onText?: (text: string) => void }) {
  const { t, locale } = useI18n();
  const [on, setOn] = useState(false);
  const [heard, setHeard] = useState('');
  const [miss, setMiss] = useState<string | null>(null);
  const [note, setNote] = useState(false);
  const stop = useRef<() => void>(() => undefined);
  useEffect(() => () => stop.current(), []);
  if (!canDictate()) return null;

  const done = (text: string) => {
    if (!text) return;
    if (onText) { onText(text); return; }
    const m = matchSpoken(text, replies ?? []);
    if (m.index === null) setMiss(text); else { setMiss(null); onPick?.(m.index); }
  };
  const start = () => {
    if (!micNoteSeen()) { setNote(true); return; }
    setHeard(''); setMiss(null); setOn(true);
    stop.current = listen(locale, (text, final) => { setHeard(text); if (final) done(text); },
      (code) => { if (code === 'not-allowed' || code === 'service-not-allowed') setMiss('__blocked'); },
      () => setOn(false));
  };

  return (
    <div className="flex flex-col gap-2">
      {note && (
        <div role="dialog" aria-label={t('sim.mic.title')} className="rounded-xl border border-line bg-surface p-3 text-[13px] text-ink">
          <p>{t('sim.mic.note')}</p>
          <div className="mt-2 flex gap-2">
            <button type="button" className="h-9 rounded-lg bg-brand px-3 font-semibold text-white" onClick={() => { markMicNoteSeen(); setNote(false); setTimeout(start, 0); }}>{t('sim.mic.agree')}</button>
            <button type="button" className="h-9 rounded-lg px-3 font-semibold text-muted" onClick={() => setNote(false)}>{t('sim.mic.notNow')}</button>
          </div>
        </div>
      )}
      <div className="flex flex-wrap items-center gap-2">
        <button type="button" aria-pressed={on} onClick={() => (on ? stop.current() : start())}
          className={cx('inline-flex h-11 items-center gap-2 rounded-full px-4 text-[14px] font-semibold', on ? 'bg-[#C92A2F] text-white' : 'border-[1.5px] border-brand text-brand hover:bg-brand-soft')}>
          {on ? <Square className="size-4" /> : <Mic className="size-4" />}{on ? t('sim.mic.stop') : t('sim.mic.say')}
          {on && <span className="ml-1 inline-block size-2 animate-ping rounded-full bg-white" aria-hidden="true" />}
        </button>
        {heard && <span className="text-[13px] text-muted" aria-live="polite">{t('sim.mic.heard', { text: heard })}</span>}
      </div>
      {miss === '__blocked' ? <p role="status" className="flex items-center gap-1.5 text-[13px] text-[#C92A2F]"><MicOff className="size-4" />{t('sim.mic.blocked')}</p>
        : miss && <p role="status" className="text-[13px] text-[#8A5A00]">{t('sim.mic.again', { text: miss })}</p>}
    </div>
  );
}

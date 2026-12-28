import { useState } from 'react';
import { Hand } from 'lucide-react';
import { Button } from '../ui';
import { useI18n } from '../../lib/i18n';
import { ApiError } from '../../lib/api';

/**
 * HELP-1 (Srini, 28 Dec 2026): "I need help" in class. Shows on the facilitator's register and Practical work next
 * to the learner's name until they tap Helped. A short note is optional. `send` posts it (signed-in, or signed by the
 * registered phone on the check-in page).
 */
export function HelpButton({ open, send, label }: { open: { at: string; note: string | null } | null | undefined; send: (on: boolean, note: string | null) => Promise<void>; label?: string }) {
  const { t } = useI18n();
  const [note, setNote] = useState('');
  const [writing, setWriting] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const go = async (on: boolean) => {
    setBusy(true); setError('');
    try { await send(on, on && note.trim() !== '' ? note.trim() : null); setWriting(false); setNote(''); }
    catch (e) { setError(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error')); }
    finally { setBusy(false); }
  };
  if (open) {
    return (
      <div role="status" className="space-y-1 rounded-xl bg-[#FFF7E6] px-3 py-2 text-[14px] text-[#8A5A00]">
        {label && <p className="text-[12px] font-semibold">{label}</p>}
        <p className="flex items-center gap-2 font-semibold"><Hand className="size-4" aria-hidden />{t('hlp.waiting')}</p>
        {open.note && <p className="text-[13px]">{open.note}</p>}
        <button type="button" className="text-[13px] font-semibold underline disabled:opacity-50" disabled={busy} onClick={() => void go(false)}>{t('hlp.cancel')}</button>
      </div>
    );
  }
  return (
    <div className="space-y-2">
      {label && <p className="text-[12px] font-semibold text-muted">{label}</p>}
      {writing ? (
        <form className="space-y-2" onSubmit={(e) => { e.preventDefault(); void go(true); }}>
          <label htmlFor="hlp-note" className="block text-[13px] font-semibold text-ink">{t('hlp.noteLabel')}</label>
          <input id="hlp-note" className="h-10 w-full rounded-xl border border-line bg-surface px-3 text-[14px]" value={note} maxLength={160} onChange={(e) => setNote(e.target.value)} placeholder={t('hlp.notePh')} />
          <Button type="submit" className="w-full" loading={busy} icon={<Hand className="size-4" />}>{t('hlp.send')}</Button>
        </form>
      ) : (
        <Button variant="secondary" className="w-full" icon={<Hand className="size-4" />} onClick={() => setWriting(true)}>{t('hlp.ask')}</Button>
      )}
      {error && <p role="alert" className="text-[13px] text-[#B42318]">{error}</p>}
    </div>
  );
}

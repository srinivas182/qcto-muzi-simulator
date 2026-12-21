import { useState } from 'react';
import { Flag } from 'lucide-react';
import { Button, cx, inputClass } from '../ui';
import { useI18n } from '../../lib/i18n';

/**
 * SC-1 (Srini, 21 Dec 2026: "learner can report simulator issue, which we capture and fix"): a plain "Report a
 * problem" on every step of a run. The step and the simulator go with it, so HQ sees exactly where it happened in
 * the feedback inbox and on Simulator health.
 */
export function ReportStep({ stepId, onReport }: { stepId: string; onReport: (stepId: string, text: string) => Promise<void> }) {
  const { t } = useI18n();
  const [open, setOpen] = useState(false);
  const [text, setText] = useState('');
  const [state, setState] = useState<'idle' | 'sending' | 'sent' | 'failed'>('idle');
  const send = async () => {
    setState('sending');
    try { await onReport(stepId, text.trim()); setState('sent'); setOpen(false); setText(''); } catch { setState('failed'); }
  };
  if (!open) {
    return (
      <div className="flex flex-wrap items-center gap-3 text-[13px]">
        <button type="button" onClick={() => { setOpen(true); setState('idle'); }} className="inline-flex items-center gap-1.5 font-semibold text-muted hover:text-ink hover:underline">
          <Flag className="size-4" aria-hidden />{t('ob6.report')}
        </button>
        {state === 'sent' && <span role="status" className="font-semibold text-[#0B7A5C]">{t('ob6.reportSent')}</span>}
      </div>
    );
  }
  return (
    <form className="rounded-xl border border-line bg-surface-2 p-3" onSubmit={(e) => { e.preventDefault(); void send(); }}>
      <label htmlFor="sw-report" className="block text-[14px] font-semibold text-ink">{t('ob6.reportWhat')}</label>
      <textarea id="sw-report" value={text} onChange={(e) => setText(e.target.value)} rows={3} maxLength={1500} autoFocus
        placeholder={t('ob6.reportHint')} className={cx(inputClass, 'mt-1 h-auto py-2')} />
      {state === 'failed' && <p role="alert" className="mt-1 text-[13px] font-semibold text-[#B42318]">{t('ob6.reportFailed')}</p>}
      <div className="mt-2 flex flex-wrap gap-2">
        <Button size="sm" type="submit" disabled={text.trim().length < 5} loading={state === 'sending'}>{t('ob6.reportSend')}</Button>
        <Button size="sm" variant="secondary" type="button" onClick={() => setOpen(false)}>{t('common.cancel')}</Button>
      </div>
    </form>
  );
}

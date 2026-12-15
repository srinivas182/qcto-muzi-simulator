import { useState } from 'react';
import { useMutation } from '@tanstack/react-query';
import { MessageSquarePlus, ShieldAlert, ThumbsUp, Wrench } from 'lucide-react';
import { Button, cx, Drawer, inputClass, useToast } from '../ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Verdict = 'right' | 'change' | 'wrong';
const VERDICTS: { v: Verdict; icon: typeof ThumbsUp; tone: string }[] = [
  { v: 'right', icon: ThumbsUp, tone: 'border-[#0B7A5C] text-[#0B7A5C] bg-[#E6F7F1]' },
  { v: 'change', icon: Wrench, tone: 'border-[#B45309] text-[#8A4B0F] bg-[#FFF8E6]' },
  { v: 'wrong', icon: ShieldAlert, tone: 'border-[#B42318] text-[#B42318] bg-[#FFE8EC]' },
];

/**
 * U2-3b (Srini, 15 Dec 2026): content is live without review; trainers and experts test it as learners and send
 * feedback on the step they are on. Text they highlighted on the page comes along as the quote.
 */
export function FeedbackButton({ eid, stepKey, activityId }: { eid: string; stepKey: string; activityId: string | null }) {
  const { t } = useI18n();
  const toast = useToast();
  const [open, setOpen] = useState(false);
  const [verdict, setVerdict] = useState<Verdict | null>(null);
  const [body, setBody] = useState('');
  const [quote, setQuote] = useState('');
  const send = useMutation({
    mutationFn: () => api(`/learn/enrolments/${eid}/feedback`, { method: 'POST', body: { step: stepKey, verdict, activity_id: activityId, body: body.trim() || null, quote: quote.trim() || null } }),
    onSuccess: () => { toast(t('cp.fb.sent')); setOpen(false); setVerdict(null); setBody(''); setQuote(''); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const start = () => { setQuote((window.getSelection()?.toString() ?? '').trim().slice(0, 500)); setOpen(true); };
  const needsBody = verdict !== null && verdict !== 'right';
  return (
    <>
      <button type="button" onClick={start} className="inline-flex items-center gap-1 rounded-xl px-2.5 py-1.5 text-[13px] font-semibold text-muted hover:bg-surface-2 hover:text-ink">
        <MessageSquarePlus className="size-4" /><span className="hidden sm:inline">{t('cp.fb.open')}</span><span className="sr-only sm:hidden">{t('cp.fb.open')}</span>
      </button>
      <Drawer open={open} onClose={() => setOpen(false)} title={t('cp.fb.title')} subtitle={t('cp.fb.lead')}
        footer={<Button disabled={!verdict || (needsBody && body.trim().length < 2)} loading={send.isPending} onClick={() => send.mutate()}>{t('cp.fb.send')}</Button>}>
        <div role="radiogroup" aria-label={t('cp.fb.title')} className="grid gap-2 sm:grid-cols-3">
          {VERDICTS.map(({ v, icon: Icon, tone }) => (
            <button key={v} type="button" role="radio" aria-checked={verdict === v} onClick={() => setVerdict(v)}
              className={cx('flex items-center gap-2 rounded-xl border-[1.5px] px-3 py-2.5 text-left text-[14px] font-semibold', verdict === v ? tone : 'border-line text-ink hover:border-brand')}>
              <Icon className="size-4 shrink-0" />{t(`cp.fb.${v}`)}
            </button>
          ))}
        </div>
        {quote && (
          <div className="mt-4 rounded-xl border border-line bg-surface-2 p-3 text-[13px]">
            <p className="font-semibold text-muted">{t('cp.fb.quote')}</p>
            <p className="mt-1 text-ink">“{quote}”</p>
            <button type="button" onClick={() => setQuote('')} className="mt-1 text-[12px] font-semibold text-brand hover:underline">{t('cp.fb.dropQuote')}</button>
          </div>
        )}
        <label className="mt-4 block text-[13px] font-semibold text-ink">
          {t(needsBody ? 'cp.fb.whatNeeded' : 'cp.fb.comment')}
          <textarea value={body} onChange={(e) => setBody(e.target.value)} rows={5} maxLength={2000} className={cx(inputClass, 'mt-1 h-auto py-2')} placeholder={t('cp.fb.placeholder')} />
        </label>
        <p className="mt-2 text-[12px] text-muted">{t('cp.fb.tip')}</p>
      </Drawer>
    </>
  );
}

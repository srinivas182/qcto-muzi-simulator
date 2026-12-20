import { useState } from 'react';
import { MessageSquarePlus, Sparkles, Wand2 } from 'lucide-react';
import type { StudioScenarioDetail } from '@simuwork/core';
import { Button, Card } from '../../components/ui';
import { useI18n } from '../../lib/i18n';
import { intlLocale } from '@simuwork/core';

const QUICK = ['ss.ai.q1', 'ss.ai.q2', 'ss.ai.q3', 'ss.ai.q4'] as const;

/**
 * W11: improve a simulator with feedback instead of recreating it. Shows the description it was made from, quick
 * suggestions, and the feedback already applied. The result is a draft that needs an expert's review again.
 */
export function ImprovePanel({ a, busy, disabled, onImprove }: { a: StudioScenarioDetail; busy: boolean; disabled: boolean; onImprove: (feedback: string) => void }) {
  const { t, locale } = useI18n();
  const [text, setText] = useState('');
  const [open, setOpen] = useState(Boolean(a.prompt) || (a.feedback?.length ?? 0) > 0);
  if (!a.ai_ready) return null;
  if (!open) {
    return (
      <button type="button" onClick={() => setOpen(true)} className="mb-4 flex w-full items-center gap-3 rounded-2xl border border-dashed border-brand/40 bg-brand-soft/40 px-4 py-3 text-left transition hover:bg-brand-soft">
        <Wand2 className="size-5 shrink-0 text-brand" />
        <span><span className="block text-[14px] font-semibold text-ink">{t('ss.ai.improveTitle')}</span><span className="block text-[13px] text-muted">{t('ss.ai.improveLead')}</span></span>
      </button>
    );
  }
  const send = () => { const f = text.trim(); if (f.length >= 10) onImprove(f); };
  return (
    <Card className="mb-4 overflow-hidden p-0">
      <div className="grid gap-0 lg:grid-cols-[1fr_20rem]">
        <div className="p-4">
          <p className="flex items-center gap-2 text-[15px] font-bold text-ink"><Wand2 className="size-4 text-brand" />{t('ss.ai.improveTitle')}</p>
          <p className="mt-0.5 text-[13px] text-muted">{t('ss.ai.improveLead')}</p>
          <label className="mt-3 block text-[13px] font-semibold text-ink" htmlFor="ai-feedback">{t('ss.ai.feedback')}</label>
          <textarea id="ai-feedback" rows={3} value={text} onChange={(e) => setText(e.target.value)} maxLength={1500} placeholder={t('ss.ai.feedbackPh')}
            onKeyDown={(e) => { if (e.key === 'Enter' && (e.metaKey || e.ctrlKey)) send(); }}
            className="mt-1 w-full rounded-xl border-[1.5px] border-line bg-surface px-3 py-2 text-[14px] text-ink focus:border-brand focus:outline-none" />
          <div className="mt-2 flex flex-wrap gap-1.5">
            {QUICK.map((k) => (
              <button key={k} type="button" onClick={() => setText((x) => (x.trim() ? `${x.trim()} ${t(k)}` : t(k)))}
                className="inline-flex items-center gap-1 rounded-full border border-line px-2.5 py-1 text-[12px] font-medium text-ink hover:border-brand/50 hover:bg-brand-soft">
                <MessageSquarePlus className="size-3 text-brand" />{t(k)}
              </button>
            ))}
          </div>
          <div className="mt-3 flex flex-wrap items-center gap-3">
            <Button icon={<Sparkles className="size-4" />} loading={busy} disabled={disabled || text.trim().length < 10} onClick={send}>{busy ? t('ss.ai.improving') : t('ss.ai.improve')}</Button>
            {disabled && <span className="text-[12px] text-muted">{t('ls.saveFirst')}</span>}
          </div>
        </div>
        <aside className="border-t border-line bg-surface-2/60 p-4 text-[13px] lg:border-l lg:border-t-0">
          {a.prompt && (<>
            <p className="font-semibold text-ink">{t('ss.ai.madeFrom')}</p>
            <p className="mt-1 whitespace-pre-line text-muted">{a.prompt}</p>
          </>)}
          <p className={a.prompt ? 'mt-3 font-semibold text-ink' : 'font-semibold text-ink'}>{t('ss.ai.history')}</p>
          {(a.feedback?.length ?? 0) === 0 ? <p className="mt-1 text-muted">{t('ss.ai.noHistory')}</p> : (
            <ol className="mt-1 space-y-2">
              {[...(a.feedback ?? [])].reverse().map((f) => (
                <li key={f.at} className="rounded-lg bg-surface px-2.5 py-2">
                  <p className="text-ink">{f.text}</p>
                  <p className="mt-0.5 text-[11px] text-muted">{f.by} · {new Date(f.at).toLocaleString(intlLocale(locale))}</p>
                </li>
              ))}
            </ol>
          )}
        </aside>
      </div>
    </Card>
  );
}

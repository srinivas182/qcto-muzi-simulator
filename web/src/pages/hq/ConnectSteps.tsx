import { ExternalLink, HelpCircle } from 'lucide-react';
import type { MessageKey } from '@simuwork/core/locales/en';
import { useI18n } from '../../lib/i18n';

/**
 * V-3c (Srini, 15 Dec 2026: "it doesn't guide me how to connect"): numbered steps under an integration, from signing
 * up to pasting the key, with a link to the provider's own key page. Open by default until the service is connected.
 */
export function ConnectSteps({ steps, link, open }: { steps: MessageKey[]; link?: { href: string; label: MessageKey }; open: boolean }) {
  const { t } = useI18n();
  return (
    <details open={open} className="mt-4 rounded-xl border border-line bg-surface-2/60 p-4">
      <summary className="flex cursor-pointer items-center gap-2 text-[13px] font-semibold text-ink"><HelpCircle className="size-4 text-brand" />{t('cv.how.title')}</summary>
      <ol className="mt-3 list-decimal space-y-1.5 pl-5 text-[13px] text-ink">
        {steps.map((k) => <li key={k}>{t(k)}</li>)}
      </ol>
      {link && (
        <a href={link.href} target="_blank" rel="noreferrer noopener" className="mt-3 inline-flex items-center gap-1.5 text-[13px] font-semibold text-brand hover:underline">
          {t(link.label)}<ExternalLink className="size-3.5" />
        </a>
      )}
    </details>
  );
}

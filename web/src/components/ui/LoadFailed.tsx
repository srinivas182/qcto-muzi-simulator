import { Button } from './Button';
import { ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/**
 * Varad, 2 Jan 2027: pages kept "loading" (grey boxes for ever) when the server could not answer. Instead they say
 * so, with the server's reason when there is one and a way to try again.
 */
export function LoadFailed({ error, onRetry, message }: { error: unknown; onRetry: () => void; message?: string }) {
  const { t } = useI18n();
  const reason = error instanceof ApiError ? error.message : null;
  return (
    <div role="alert" className="space-y-2 p-5 text-[13px]">
      <p className="font-semibold text-ink">{message ?? t('common.loadFailed')}</p>
      {reason && <p className="text-muted">{reason}</p>}
      <Button size="sm" variant="secondary" onClick={onRetry}>{t('common.tryAgain')}</Button>
    </div>
  );
}

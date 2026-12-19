import { FlaskConical } from 'lucide-react';
import { useI18n } from '../../lib/i18n';
import { usePublicTenant } from '../../lib/session';

/**
 * Test servers only (OTP_TEST_CODE): every one-time code is the same number and none is sent by SMS or WhatsApp,
 * so each screen that asks for a code shows it here, with a button that fills it in.
 */
export function TestCodeHint({ onUse }: { onUse?: (code: string) => void }) {
  const { t } = useI18n();
  const code = usePublicTenant().data?.otp_test_code;
  if (!code) return null;
  return (
    <p role="note" className="flex flex-wrap items-center gap-2 rounded-xl bg-[#FFF4DC] px-3 py-2 text-[13px] text-[#6B4A00]">
      <FlaskConical className="size-4 shrink-0" />
      <span>{t('auth.testCode', { code })}</span>
      {onUse && <button type="button" className="ml-auto font-semibold underline" onClick={() => onUse(code)}>{t('auth.testCodeUse')}</button>}
    </p>
  );
}

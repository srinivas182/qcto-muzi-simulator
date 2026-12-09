import { forwardRef, useId, useState, type InputHTMLAttributes, type ReactNode } from 'react';
import { Eye, EyeOff } from 'lucide-react';
import { useI18n } from '../../lib/i18n';
import { cx } from './cx';

interface FieldProps extends InputHTMLAttributes<HTMLInputElement> {
  label: string;
  hint?: ReactNode;
  error?: string;
  trailing?: ReactNode;
}

export const inputClass =
  'h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-[15px] text-ink placeholder:text-muted/70 shadow-xs transition focus:border-brand focus:outline-none focus:ring-4 focus:ring-[var(--brand-ring)]';

export const Field = forwardRef<HTMLInputElement, FieldProps>(function Field(
  { label, hint, error, trailing, className, id, ...rest },
  ref,
) {
  const auto = useId();
  const fieldId = id ?? auto;
  const describedBy = error ? `${fieldId}-error` : hint ? `${fieldId}-hint` : undefined;

  return (
    <div className={className}>
      <div className="mb-1.5 flex items-center justify-between">
        <label htmlFor={fieldId} className="text-[13px] font-semibold text-ink">
          {label}
        </label>
        {trailing}
      </div>
      <RevealInput
        ref={ref}
        id={fieldId}
        aria-invalid={error ? true : undefined}
        aria-describedby={describedBy}
        className={cx(inputClass, error && 'border-[#C92A2F] focus:border-[#C92A2F] focus:ring-[#C92A2F]/15')}
        {...rest}
      />
      {error ? (
        <p id={`${fieldId}-error`} className="mt-1.5 text-[13px] font-medium text-[#C92A2F]" role="alert">
          {error}
        </p>
      ) : hint ? (
        <p id={`${fieldId}-hint`} className="mt-1.5 text-[13px] text-muted">
          {hint}
        </p>
      ) : null}
    </div>
  );
});

/**
 * An input that, for passwords and secret keys, has an eye button to show or hide what was typed. Any other
 * type is a plain input. The button is outside the tab order's way (after the input) and says what it does.
 */
export const RevealInput = forwardRef<HTMLInputElement, InputHTMLAttributes<HTMLInputElement>>(function RevealInput({ type, className, ...rest }, ref) {
  const { t } = useI18n();
  const [shown, setShown] = useState(false);
  if (type !== 'password') return <input ref={ref} type={type} className={className} {...rest} />;
  return (
    <div className="relative">
      <input ref={ref} type={shown ? 'text' : 'password'} className={cx('w-full', className, 'pr-11')} {...rest} />
      <button type="button" onClick={() => setShown((v) => !v)} aria-pressed={shown} aria-label={t(shown ? 'common.hidePassword' : 'common.showPassword')} title={t(shown ? 'common.hidePassword' : 'common.showPassword')}
        className="absolute inset-y-0 right-0 grid w-11 place-items-center rounded-r-xl text-muted hover:text-ink focus-visible:outline-2 focus-visible:outline-brand">
        {shown ? <EyeOff className="size-[18px]" /> : <Eye className="size-[18px]" />}
      </button>
    </div>
  );
});

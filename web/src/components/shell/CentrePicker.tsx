import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Building2 } from 'lucide-react';
import { chooseCentre, chosenCentre } from '../../lib/centre';
import { useI18n } from '../../lib/i18n';

/**
 * CS-2: "All centres / one centre". Shown to staff who work in two or more centres; narrows classes, learners,
 * applications and attendance to one centre (the server enforces each person's own centres either way).
 */
export function CentrePicker({ centres }: { centres: { id: string; name: string }[] }) {
  const { t } = useI18n();
  const qc = useQueryClient();
  const stored = chosenCentre();
  const [value, setValue] = useState(stored && centres.some((c) => c.id === stored) ? stored : '');
  if (centres.length < 2) return null;
  return (
    <label className="hidden h-9 items-center gap-1.5 rounded-xl border border-line bg-surface px-2.5 text-[13px] text-muted shadow-xs focus-within:border-brand/60 md:flex">
      <Building2 className="size-4" aria-hidden />
      <span className="sr-only">{t('shell.centre')}</span>
      <select
        value={value}
        onChange={(e) => {
          setValue(e.target.value);
          chooseCentre(e.target.value || null);
          void qc.invalidateQueries();
        }}
        className="max-w-40 bg-transparent font-semibold text-ink outline-none"
      >
        <option value="">{t('shell.centreAll')}</option>
        {centres.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
      </select>
    </label>
  );
}

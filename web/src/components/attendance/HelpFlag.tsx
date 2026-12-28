import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Hand } from 'lucide-react';
import { useToast } from '../ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/** HELP-1: "Needs help" next to a learner's name for the facilitator, with how long ago, the note, and Helped. */
export function HelpFlag({ session, mark, help, refresh }: { session: string; mark: string | null | undefined; help: { at: string; note: string | null }; refresh: unknown[] }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const done = useMutation({
    mutationFn: () => api(`/attendance-sessions/${session}/help/${mark ?? ''}/done`, { method: 'POST' }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: refresh }),
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const mins = Math.max(0, Math.round((Date.now() - Date.parse(help.at)) / 60000));
  return (
    <span className="inline-flex flex-wrap items-center gap-2 rounded-lg bg-[#FFF7E6] px-2 py-1 text-[12px] font-semibold text-[#8A5A00]" role="status">
      <Hand className="size-3.5" aria-hidden />{t('atp.needsHelp', { n: mins })}{help.note ? ` · ${help.note}` : ''}
      {mark && <button type="button" className="rounded-md bg-white px-2 py-0.5 text-ink shadow-sm disabled:opacity-50" disabled={done.isPending} onClick={() => done.mutate()}>{t('atp.helped')}</button>}
    </span>
  );
}

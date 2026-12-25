import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Smartphone } from 'lucide-react';
import { Button, useToast } from '../ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/**
 * 5c-4: approve a learner's check-in phone (best done face to face, with the learner holding the phone), or decline
 * it, or remove an active one, with a note. Approving a new phone stops the old one working.
 */
export function PhoneDecision({ id, name, replaces = false, active = false, blocked = false, invalidate }: { id: string; name: string; replaces?: boolean; active?: boolean; blocked?: boolean; invalidate: string[] }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const decide = useMutation({
    mutationFn: (body: { approve: boolean; note?: string }) => api(`/attendance-devices/${id}/decide`, { method: 'POST', body }),
    onSuccess: (_r, v) => { toast(t(v.approve ? 'atp.phoneApproved' : 'atp.phoneRemoved', { name })); for (const k of invalidate) void qc.invalidateQueries({ queryKey: [k] }); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const no = () => { const note = window.prompt(t(active ? 'atp.phoneRemoveWhy' : 'atp.phoneDeclineWhy', { name })); if (note && note.trim().length >= 3) decide.mutate({ approve: false, note: note.trim() }); };
  if (active) return <Button size="sm" variant="ghost" loading={decide.isPending} onClick={no}>{t('atp.phoneRemove')}</Button>;
  return (
    <span className="inline-flex items-center gap-1">
      {!blocked && <Button size="sm" icon={<Smartphone className="size-4" />} loading={decide.isPending && decide.variables?.approve} onClick={() => decide.mutate({ approve: true })}>{t(replaces ? 'atp.phoneApproveNew' : 'atp.phoneApprove')}</Button>}
      <Button size="sm" variant="ghost" onClick={no}>{t('atp.phoneDecline')}</Button>
    </span>
  );
}

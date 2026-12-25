import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { MailPlus, Send, UserRound } from 'lucide-react';
import type { Role } from '@simuwork/core';
import { Badge, Button, Card, Drawer, Field, inputClass, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { emailOk } from '../../lib/checks';
import { TwoStepResetButton, TwoStepTeamCard } from '../../components/security/TwoStepTeam';

/**
 * Sprint V1b: the HQ team on the Roles & staff page. HQ admins see who has HQ access and invite people by email,
 * for example a provider's subject experts as reviewers. The person chooses their own password from the email.
 */
interface Member { id: string; name: string; email: string | null; roles: { key: string; name: string }[]; status: string; joined: boolean }

export function HqTeam({ roles }: { roles: Role[] }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const team = useQuery({ queryKey: ['hq-team'], queryFn: async () => (await api<{ data: Member[] }>('/platform/team')).data });
  const [open, setOpen] = useState(false);
  const [emailLeft, setEmailLeft] = useState(false); // OB-13 (Varad #15)
  const [form, setForm] = useState({ name: '', email: '', role: 'sme_reviewer' });
  const fail = (e: unknown) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error');
  const invite = useMutation({
    mutationFn: async () => (await api<{ data: Member[] }>('/platform/team', { method: 'POST', body: form })).data,
    onSuccess: (data) => { qc.setQueryData(['hq-team'], data); setOpen(false); toast(t('hqt.invited', { email: form.email })); setForm({ name: '', email: '', role: 'sme_reviewer' }); },
    onError: fail,
  });
  const resend = useMutation({
    mutationFn: (m: Member) => api(`/platform/team/${m.id}/resend`, { method: 'POST' }),
    onSuccess: (_r, m) => toast(t('hqt.resent', { email: m.email ?? '' })), onError: fail,
  });
  const hqRoles = roles.filter((r) => r.scope === 'platform');

  return (
    <section className="mb-8" aria-labelledby="hq-team">
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 id="hq-team" className="text-[16px] font-bold text-ink">{t('hqt.title')}</h2>
          <p className="text-[13px] text-muted">{t('hqt.lead')}</p>
        </div>
        <Button size="sm" icon={<MailPlus className="size-4" />} onClick={() => setOpen(true)}>{t('hqt.invite')}</Button>
      </div>
      <div className="mb-3"><TwoStepTeamCard prefix="/platform" /></div>
      <Card className="divide-y divide-line">
        {(team.data ?? []).map((m) => (
          <div key={m.id} className="flex flex-wrap items-center gap-3 px-4 py-3">
            <span className="grid size-9 place-items-center rounded-full bg-surface-2"><UserRound className="size-4 text-muted" /></span>
            <span className="min-w-0 flex-1">
              <span className="block truncate text-[14px] font-semibold text-ink">{m.name}</span>
              <span className="block truncate text-[12px] text-muted">{m.email}</span>
            </span>
            <span className="flex flex-wrap gap-1.5">{m.roles.map((r) => <Badge key={r.key} tone="brand">{r.name}</Badge>)}</span>
            {m.joined ? <><Badge tone="success">{t('hqt.joined')}</Badge><TwoStepResetButton id={m.id} name={m.name} prefix="/platform" /></> : (
              <>
                <Badge tone="warning">{t('hqt.invitedBadge')}</Badge>
                <Button size="sm" variant="ghost" icon={<Send className="size-3.5" />} loading={resend.isPending && resend.variables?.id === m.id} onClick={() => resend.mutate(m)}>{t('hqt.resend')}</Button>
              </>
            )}
          </div>
        ))}
      </Card>
      <Drawer open={open} onClose={() => setOpen(false)} title={t('hqt.invite')} subtitle={t('hqt.inviteLead')}
        footer={<Button onClick={() => invite.mutate()} loading={invite.isPending} disabled={form.name.trim().length < 2 || !emailOk(form.email)}>{t('hqt.send')}</Button>}>
        <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); invite.mutate(); }}>
          <Field label={t('hqt.name')} value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} autoComplete="off" />
          <Field label={t('hqt.email')} type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} autoComplete="off"
            onBlur={() => setEmailLeft(true)} error={emailLeft && form.email !== '' && !emailOk(form.email) ? t('team.v.email') : undefined} />
          <div className="grid gap-1.5">
            <label htmlFor="hqt-role" className="text-[13px] font-semibold text-ink">{t('hqt.role')}</label>
            <select id="hqt-role" value={form.role} onChange={(e) => setForm({ ...form, role: e.target.value })} className={inputClass}>
              {hqRoles.map((r) => <option key={r.key} value={r.key}>{r.name}</option>)}
            </select>
            <p className="text-[12px] text-muted">{hqRoles.find((r) => r.key === form.role)?.description}</p>
          </div>
        </form>
      </Drawer>
    </section>
  );
}

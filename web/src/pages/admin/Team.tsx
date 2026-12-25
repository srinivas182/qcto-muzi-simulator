import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Building2, Copy, MailCheck, MailX, Pencil, Send, UserPlus } from 'lucide-react';
import { Badge, Button, Card, Drawer, EmptyState, Field, inputClass, PageHeader, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { emailOk } from '../../lib/checks';
import { TwoStepResetButton, TwoStepTeamCard } from '../../components/security/TwoStepTeam';

type Centre = { id: string; name: string };
type Person = { id: string; name: string; email: string | null; phone: string | null; joined: boolean; roles: { key: string; name: string }[]; centres: Centre[] | null };
type Mail = { sent_at: string | null; failed_at: string | null; error: string | null; message_id: string | null };
type Invited = { id: string; name: string; email: string | null; role: string; centres: Centre[] | null; expires_at: string; mail?: Mail };
export type TeamData = { staff: Person[]; invited: Invited[]; roles: { key: string; name: string }[]; centres: Centre[] };

const KEY = ['academy-team'] as const;

/**
 * CS-1: the academy's staff. Invite a facilitator, assessor, centre manager or other staff member by email with one
 * role, in every centre or only chosen centres; change it later. Staff of chosen centres see only those centres.
 */
export default function Team() {
  const { t } = useI18n();
  const q = useQuery({ queryKey: KEY, queryFn: async () => (await api<{ data: TeamData }>('/team')).data });
  const qc = useQueryClient();
  const toast = useToast();
  // 20 Dec 2026 (Srini): each invitation says whether its email went, or why not, and can be sent again.
  const [links, setLinks] = useState<Record<string, string>>({}); // invitation id → link, to copy and share on WhatsApp
  const resend = useMutation({
    mutationFn: async (i: Invited) => api<{ data: TeamData; invite?: { id: string; url: string | null } }>(`/team/invitations/${i.id}/resend`, { method: 'POST' }),
    onSuccess: (r, i) => { qc.setQueryData(KEY, r.data); if (r.invite?.url) setLinks((l) => ({ ...l, [r.invite!.id]: r.invite!.url! })); toast(t('team.sent', { email: i.email ?? '' })); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const [edit, setEdit] = useState<Person | 'new' | null>(null);
  const d = q.data;
  const roleName = (key: string) => d?.roles.find((r) => r.key === key)?.name ?? key;
  const where = (c: Centre[] | null) => (c === null ? t('team.allCentres') : c.map((x) => x.name).join(', '));

  return (
    <div className="sw-in">
      <PageHeader title={t('team.title')} lead={t('team.lead')} actions={<Button icon={<UserPlus className="size-4" />} disabled={!d} onClick={() => setEdit('new')}>{t('team.invite')}</Button>} />
      {!d ? <Skeleton className="h-48 rounded-2xl" /> : (
        <div className="space-y-6">
          <TwoStepTeamCard />
          {d.invited.length > 0 && (
            <Card className="p-5" role="region" aria-label={t('team.invited')}>
              <h2 className="text-[15px] font-bold text-ink">{t('team.invited')}</h2>
              <ul className="mt-2 divide-y divide-line">
                {d.invited.map((i) => (
                  <li key={i.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-[14px]" aria-label={i.name}>
                    <span className="min-w-0">
                      <span className="font-semibold text-ink">{i.name}</span> <span className="text-muted">{i.email}</span>
                      {i.mail?.failed_at ? <span className="mt-0.5 flex items-start gap-1.5 text-[12.5px] text-[#B42318]"><MailX className="mt-0.5 size-3.5 shrink-0" aria-hidden />{t('team.mailFailed', { reason: i.mail.error ?? '' })}</span>
                        : i.mail?.sent_at ? <span className="mt-0.5 flex items-center gap-1.5 text-[12.5px] text-muted"><MailCheck className="size-3.5 text-[#0B7A5C]" aria-hidden />{t('team.mailSent', { time: new Date(i.mail.sent_at).toLocaleString() })}{i.mail.message_id && <span className="font-mono text-[11.5px]" title={i.mail.message_id}> ID {i.mail.message_id.replace(/[<>]/g, '').slice(0, 24)}</span>}</span> : null}
                    </span>
                    <span className="flex flex-wrap items-center gap-2 text-[13px] text-muted">{roleName(i.role)} · {where(i.centres)} <Badge tone="warning">{t('team.notJoined')}</Badge>
                      <Button size="sm" variant="ghost" icon={<Send className="size-3.5" />} loading={resend.isPending && resend.variables?.id === i.id} onClick={() => resend.mutate(i)}>{t('team.resend')}</Button>
                      {links[i.id] && <Button size="sm" variant="ghost" icon={<Copy className="size-3.5" />} onClick={() => void navigator.clipboard?.writeText(links[i.id]!).then(() => toast(t('team.linkCopied')))}>{t('team.copyLink')}</Button>}
                    </span>
                  </li>
                ))}
              </ul>
            </Card>
          )}
          {d.staff.length === 0 ? <EmptyState icon={<UserPlus className="size-6" />} title={t('team.empty')} /> : (
            <Card className="divide-y divide-line" role="region" aria-label={t('team.title')}>
              {d.staff.map((p) => (
                <div key={p.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                  <span>
                    <span className="block text-[15px] font-semibold text-ink">{p.name}</span>
                    <span className="block text-[13px] text-muted">{[p.email, p.phone].filter(Boolean).join(' · ')}</span>
                  </span>
                  <span className="flex flex-wrap items-center gap-2 text-[13px]">
                    {p.roles.map((r) => <Badge key={r.key}>{r.name}</Badge>)}
                    <span className="inline-flex items-center gap-1 text-muted"><Building2 className="size-3.5" aria-hidden />{where(p.centres)}</span>
                    {!p.joined && <Badge tone="warning">{t('team.notJoined')}</Badge>}
                    {p.joined && <TwoStepResetButton id={p.id} name={p.name} />}
                    <Button variant="ghost" size="sm" aria-label={t('team.change', { name: p.name })} icon={<Pencil className="size-3.5" />} onClick={() => setEdit(p)} />
                  </span>
                </div>
              ))}
            </Card>
          )}
        </div>
      )}
      {edit && d && <PersonDrawer person={edit === 'new' ? null : edit} data={d} onClose={() => setEdit(null)} onLink={(id, url) => setLinks((l) => ({ ...l, [id]: url }))} />}
    </div>
  );
}

function PersonDrawer({ person, data, onClose, onLink }: { person: Person | null; data: TeamData; onClose: () => void; onLink: (id: string, url: string) => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [role, setRole] = useState(person?.roles[0]?.key ?? data.roles.find((r) => r.key === 'facilitator')?.key ?? data.roles[0]?.key ?? '');
  const [all, setAll] = useState(person ? person.centres === null : data.centres.length <= 1);
  const [picked, setPicked] = useState<string[]>(person?.centres?.map((c) => c.id) ?? []);
  const save = useMutation({
    mutationFn: async () => api<{ data: TeamData; invite?: { id: string; url: string | null } }>(person ? `/team/${person.id}` : '/team', { method: person ? 'PUT' : 'POST', body: {
      ...(person ? {} : { name, email }), role, centres: all ? null : picked,
    } }),
    onSuccess: (r) => { qc.setQueryData(KEY, r.data); if (r.invite?.url) onLink(r.invite.id, r.invite.url); toast(t(person ? 'team.saved' : 'team.sent', { email })); onClose(); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  // OB-13 (Varad #15): say why "Send invitation" is not ready, under the field, as soon as you leave it.
  const [left, setLeft] = useState<Record<string, boolean>>({});
  const nameBad = name.trim().length < 2;
  const emailBad = !emailOk(email);
  const ok = role !== '' && (all || picked.length > 0) && (person !== null || (!nameBad && !emailBad));
  return (
    <Drawer open onClose={onClose} title={person ? person.name : t('team.invite')} subtitle={person ? undefined : t('team.inviteHint')}
      footer={<Button loading={save.isPending} disabled={!ok} onClick={() => save.mutate()}>{t(person ? 'team.save' : 'team.send')}</Button>}>
      <div className="space-y-4">
        {!person && <>
          <Field label={t('team.name')} value={name} onChange={(e) => setName(e.target.value)} onBlur={() => setLeft((l) => ({ ...l, name: true }))} error={left.name && nameBad ? t('team.v.name') : undefined} />
          <Field label={t('team.email')} type="email" value={email} onChange={(e) => setEmail(e.target.value)} onBlur={() => setLeft((l) => ({ ...l, email: true }))}
            error={left.email && email !== '' && emailBad ? t('team.v.email') : left.email && email === '' ? t('team.v.emailNeeded') : undefined} />
        </>}
        <div>
          <label htmlFor="team-role" className="mb-1.5 block text-[13px] font-semibold text-ink">{t('team.role')}</label>
          <select id="team-role" className={inputClass} value={role} onChange={(e) => setRole(e.target.value)}>{data.roles.map((r) => <option key={r.key} value={r.key}>{r.name}</option>)}</select>
        </div>
        <fieldset className="space-y-2">
          <legend className="mb-1 text-[13px] font-semibold text-ink">{t('team.where')}</legend>
          <label className="flex items-center gap-2 text-[14px] text-ink"><input type="radio" name="where" className="size-4" checked={all} onChange={() => setAll(true)} />{t('team.allCentres')}</label>
          <label className="flex items-center gap-2 text-[14px] text-ink"><input type="radio" name="where" className="size-4" checked={!all} onChange={() => setAll(false)} />{t('team.someCentres')}</label>
          {!all && (
            <div className="ml-6 space-y-1.5">
              {data.centres.map((c) => (
                <label key={c.id} className="flex items-center gap-2 text-[14px] text-ink">
                  <input type="checkbox" className="size-4" checked={picked.includes(c.id)} onChange={(e) => setPicked(e.target.checked ? [...picked, c.id] : picked.filter((x) => x !== c.id))} />{c.name}
                </label>
              ))}
              <p className="text-[12px] text-muted">{t('team.someHint')}</p>
            </div>
          )}
        </fieldset>
      </div>
    </Drawer>
  );
}

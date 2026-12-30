import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { LogbookView } from '@simuwork/core';
import { API_BASE, ApiError, api } from '../lib/api';
import { useI18n } from '../lib/i18n';
import { PhoneInput } from './PhoneInput';
import { Button, cx, Drawer, inputClass, Skeleton, useToast } from './ui';

type Form = { employer: string; site: string; mentor_name: string; mentor_phone: string; mentor_email: string; mentor_no_email: boolean; confirm_by: 'link' | 'account'; mentor_user_id: string; starts_on: string; ends_on: string };

/** Staff: a learner's workplace placement and mentor, and how their logbook stands (Sprint 5.3). */
export function WorkplaceDrawer({ enrolmentId, learner, onClose }: { enrolmentId: string; learner: string; onClose: () => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['staff-logbook', enrolmentId], queryFn: () => api<{ data: LogbookView }>(`/enrolments/${enrolmentId}/logbook`) });
  const [edit, setEdit] = useState<Form | null>(null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const w = q.data?.data.workplace;
  const f: Form = edit ?? { employer: w?.employer ?? '', site: w?.site ?? '', mentor_name: w?.mentor_name ?? '', mentor_phone: w?.mentor_phone ?? '', mentor_email: w?.mentor_email ?? '', mentor_no_email: w?.mentor_no_email ?? false, confirm_by: w?.confirm_by ?? 'link', mentor_user_id: w?.mentor_user_id ?? '', starts_on: w?.starts_on ?? '', ends_on: w?.ends_on ?? '' };
  const mentors = (q.data?.data as (LogbookView & { mentors?: { id: string; name: string }[] }) | undefined)?.mentors ?? [];
  const link = useMutation({
    mutationFn: () => api<{ data: { channel: string } }>(`/enrolments/${enrolmentId}/workplace/mentor-link`, { method: 'POST' }),
    onSuccess: (r) => toast(t('wp.linkSent', { channel: r.data.channel })),
    onError: () => toast(t('common.error'), 'error'),
  });
  const set = (k: keyof Form, val: string) => setEdit({ ...f, [k]: val });
  const noEmail = f.confirm_by === 'link' && f.mentor_no_email;
  const save = useMutation({
    mutationFn: () => api<{ data: { mentor_link_sent?: string | null } }>(`/enrolments/${enrolmentId}/workplace`, { method: 'PUT', body: { ...f, site: f.site || null, ends_on: f.ends_on || null, mentor_email: noEmail ? null : f.mentor_email.trim() || null, mentor_user_id: f.confirm_by === 'account' ? f.mentor_user_id || null : null } }),
    // A new link mentor (or a changed cell number or email) gets the link on Save (30 Dec 2026): say so.
    onSuccess: (r) => { void qc.invalidateQueries({ queryKey: ['staff-logbook', enrolmentId] }); toast(r.data.mentor_link_sent ? t('wp.savedSent', { channel: r.data.mentor_link_sent }) : t('wp.saved')); onClose(); },
    onError: (e) => (e instanceof ApiError ? setErrors(e.errors) : toast(t('common.error'), 'error')),
  });
  const s = q.data?.data.summary;
  const field = (k: Exclude<keyof Form, 'mentor_no_email'>, label: string, type = 'text') => (
    <label className="block text-[13px] font-semibold text-ink">{label}
      <input type={type} className={cx(inputClass, 'mt-1')} value={f[k]} onChange={(e) => set(k, e.target.value)} aria-invalid={!!errors[k]} />
      {errors[k] && <span className="mt-1 block text-[12px] font-medium text-[#C92A2F]">{errors[k][0]}</span>}
    </label>
  );
  return (
    <Drawer open onClose={onClose} title={t('wp.title', { name: learner })} subtitle={t('wp.lead')}
      footer={<Button loading={save.isPending} onClick={() => { setErrors({}); save.mutate(); }}>{t('wp.save')}</Button>}>
      {!q.data ? <Skeleton className="h-64" /> : (
        <div className="space-y-4">
          {s && w && <p className="rounded-xl bg-surface-2 p-3 text-[13px] text-ink">{t('wp.summary', { days: s.confirmed_days, min: s.min_days ?? '—', hours: s.confirmed_hours, waiting: s.days - s.confirmed_days })}</p>}
          {w && (w.confirm_by === 'link' || (s && s.confirmed_days > 0)) && (
            <div className="flex flex-wrap gap-2">
              {w.confirm_by === 'link' && <Button size="sm" variant="secondary" loading={link.isPending} onClick={() => link.mutate()}>{t('wp.sendLinkAgain')}</Button>}
              {s && s.confirmed_days > 0 && <a className="inline-flex h-9 items-center rounded-xl border border-line px-3 text-[13px] font-semibold text-ink" href={`${API_BASE}/enrolments/${enrolmentId}/work-experience`}>{t('wp.statement')}</a>}
            </div>
          )}
          {field('employer', t('wp.employer'))}
          {field('site', t('wp.site'))}
          {field('mentor_name', t('wp.mentorName'))}
          <PhoneInput id="wp-mentor-phone" label={t('wp.mentorPhone')} countryLabel={t('auth.country')} value={f.mentor_phone} onChange={(full) => set('mentor_phone', full)} error={errors.mentor_phone?.[0]} />
          {/* MENTOR-1 (Srini, 29 Dec 2026): the link and code also go by email; required unless the mentor has none. */}
          {!noEmail && field('mentor_email', t('wp.mentorEmail'), 'email')}
          {f.confirm_by === 'link' && (
            <label className="flex items-start gap-2 text-[13px] text-ink">
              <input type="checkbox" className="mt-0.5 size-4 accent-[var(--brand-primary)]" checked={f.mentor_no_email} onChange={(e) => setEdit({ ...f, mentor_no_email: e.target.checked })} />
              <span>{t('wp.noEmail')}</span>
            </label>
          )}
          <div className="grid grid-cols-2 gap-3">{field('starts_on', t('wp.starts'), 'date')}{field('ends_on', t('wp.ends'), 'date')}</div>
          <fieldset>
            <legend className="text-[13px] font-semibold text-ink">{t('wp.confirmBy')}</legend>
            {(['link', 'account'] as const).map((m) => (
              <label key={m} className="mt-2 flex items-start gap-2 text-[13px] text-ink">
                <input type="radio" name="confirm_by" className="mt-0.5 size-4 accent-[var(--brand-primary)]" checked={f.confirm_by === m} onChange={() => setEdit({ ...f, confirm_by: m })} />
                <span>{t(m === 'link' ? 'wp.byLink' : 'wp.byAccount')}</span>
              </label>
            ))}
          </fieldset>
          {f.confirm_by === 'account' && (
            <label className="block text-[13px] font-semibold text-ink">{t('wp.mentorAccount')}
              <select className={cx(inputClass, 'mt-1 h-10')} value={f.mentor_user_id} onChange={(e) => set('mentor_user_id', e.target.value)}>
                <option value="">—</option>
                {mentors.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
              </select>
              {errors.mentor_user_id && <span className="mt-1 block text-[12px] font-medium text-[#C92A2F]">{errors.mentor_user_id[0]}</span>}
            </label>
          )}
        </div>
      )}
    </Drawer>
  );
}

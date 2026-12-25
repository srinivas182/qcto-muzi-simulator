import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ClipboardCheck } from 'lucide-react';
import type { PracticalSettingsData } from '@simuwork/core';
import { Card, cx, inputClass, Switch, useToast } from '../ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Patch = Partial<Pick<PracticalSettingsData, 'who' | 'role_keys' | 'user_ids' | 'recorder_may_sign' | 'photo_years'>>;

/**
 * PE-1 decisions (Srini, 25 Dec 2026): who may sign off practical work from class (everyone with the assessor's
 * sign-off right, chosen roles, or chosen people), whether the facilitator who recorded it may sign it off, and how
 * many years the photos are kept.
 */
export function PracticalSignoffCard() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['practical-settings'], queryFn: () => api<{ data: PracticalSettingsData }>('/academy/practical') });
  const save = useMutation({
    mutationFn: (body: Patch) => api<{ data: PracticalSettingsData }>('/academy/practical', { method: 'PATCH', body }),
    onSuccess: (r) => { qc.setQueryData(['practical-settings'], r); toast(t('acad.pr.saved')); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const s = q.data?.data;
  if (!s) return null;
  const toggle = (list: string[], v: string) => (list.includes(v) ? list.filter((x) => x !== v) : [...list, v]);
  return (
    <Card className="mt-6 space-y-4 p-5">
      <div className="flex items-start gap-3">
        <ClipboardCheck className="mt-0.5 size-5 shrink-0 text-brand" />
        <div className="flex-1"><p className="font-semibold text-ink">{t('acad.pr.title')}</p><p className="mt-1 text-[13px] text-muted">{t('acad.pr.lead')}</p></div>
      </div>
      <fieldset className="space-y-2">
        <legend className="text-[13px] font-semibold text-ink">{t('acad.pr.who')}</legend>
        {(['permission', 'roles', 'people'] as const).map((w) => (
          <label key={w} className="flex items-center gap-2 text-[14px] text-ink">
            <input type="radio" name="pr-who" checked={s.who === w} onChange={() => (w === 'roles' && s.role_keys.length === 0) || (w === 'people' && s.user_ids.length === 0) ? qc.setQueryData(['practical-settings'], { data: { ...s, who: w } }) : save.mutate({ who: w })} />
            {t(`acad.pr.who.${w}`)}
          </label>
        ))}
      </fieldset>
      {s.who === 'roles' && (
        <div className="flex flex-wrap gap-2">
          {s.roles.map((r) => (
            <button key={r.key} type="button" aria-pressed={s.role_keys.includes(r.key)} onClick={() => save.mutate({ who: 'roles', role_keys: toggle(s.role_keys, r.key) })}
              className={cx('rounded-full border px-3 py-1 text-[13px] font-semibold', s.role_keys.includes(r.key) ? 'border-brand bg-brand-soft text-brand' : 'border-line text-ink')}>{r.name}</button>
          ))}
        </div>
      )}
      {s.who === 'people' && (
        <ul className="max-h-56 space-y-1 overflow-y-auto">
          {s.staff.map((p) => (
            <li key={p.id}><label className="flex items-center gap-2 text-[14px] text-ink">
              <input type="checkbox" checked={s.user_ids.includes(p.id)} onChange={() => save.mutate({ who: 'people', user_ids: toggle(s.user_ids, p.id) })} />
              {p.name}<span className="text-[12px] text-muted">{p.roles.join(', ')}</span>
            </label></li>
          ))}
        </ul>
      )}
      <div className="flex items-start gap-3 border-t border-line pt-4">
        <div className="flex-1"><p className="font-semibold text-ink">{t('acad.pr.recorder')}</p><p className="mt-1 text-[13px] text-muted">{t('acad.pr.recorderLead')}</p></div>
        <Switch checked={s.recorder_may_sign} onChange={(v) => save.mutate({ recorder_may_sign: v })} label={t('acad.pr.recorder')} />
      </div>
      <label className="flex flex-wrap items-center gap-2 border-t border-line pt-4 text-[14px] text-ink">{t('acad.pr.years')}
        <select className={cx(inputClass, 'h-9 w-auto')} value={s.photo_years} onChange={(e) => save.mutate({ photo_years: Number(e.target.value) })}>
          {[1, 2, 3, 4, 5, 6, 7, 8, 9, 10].map((n) => <option key={n} value={n}>{t('acad.pr.yearsN', { n })}</option>)}
        </select>
      </label>
    </Card>
  );
}

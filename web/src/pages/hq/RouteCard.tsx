import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Route as RouteIcon } from 'lucide-react';
import type { ProgrammeRoute } from '@simuwork/core';
import { Button, Card, cx, inputClass, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { programmeKey } from './programmeApi';

const BODIES = ['QCTO', 'MICT SETA', 'Services SETA', 'ETDP SETA', 'INSETA', 'BANKSETA', 'CETA', 'merSETA', 'W&RSETA'];

/**
 * U7-0: the programme's route to certification. HQ sets it once (the import suggests it) and every training provider
 * and centre follows it: QCTO (Occupational Certificates: Statement of Results, Statement of Work Experience, EISA)
 * or legacy (unit standards: SETA exit verification, open for new classes until the last enrolment date).
 */
export function RouteCard({ code, route, canSet }: { code: string; route: ProgrammeRoute; canSet: boolean }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const start = route.route ?? route.suggested?.route ?? 'qcto';
  const [editing, setEditing] = useState(!route.confirmed && !route.automatic && canSet); // SF-4a-6: an automatic route needs no step
  const [form, setForm] = useState({ route: start, quality_body: route.quality_body ?? route.suggested?.body ?? (start === 'qcto' ? 'QCTO' : ''),
    quality_partner: route.quality_partner ?? '', last_enrolment: route.last_enrolment ?? '' });
  const save = useMutation({
    mutationFn: () => api<{ data: ProgrammeRoute }>(`/platform/programmes/${code}/route`, { method: 'PUT', body: { route: form.route, quality_body: form.quality_body || null,
      quality_partner: form.route === 'qcto' ? form.quality_partner || null : null, last_enrolment: form.route === 'legacy' ? form.last_enrolment || null : null } }),
    onSuccess: () => { toast(t('rt.saved')); setEditing(false); void qc.invalidateQueries({ queryKey: programmeKey(code) }); void qc.invalidateQueries({ queryKey: ['hq-programmes'] }); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const steps = (r: 'qcto' | 'legacy') => t(r === 'qcto' ? 'rt.stepsQcto' : 'rt.stepsLegacy');

  return (
    <Card className="mb-4 p-4" aria-label={t('rt.title')}>
      <div className="flex flex-wrap items-start gap-3">
        <RouteIcon aria-hidden className="mt-0.5 size-5 shrink-0 text-brand" />
        <div className="min-w-0 flex-1">
          <p className="text-[14px] font-bold text-ink">{t('rt.title')}</p>
          {route.route && !editing ? (
            <>
              <p className="text-[14px] text-ink">{t(route.route === 'qcto' ? 'rt.isQcto' : 'rt.isLegacy', { body: route.quality_body ?? '' })}
                {route.route === 'qcto' && route.quality_partner ? ` · ${t('rt.partnerIs', { partner: route.quality_partner })}` : ''}
                {route.route === 'legacy' && route.last_enrolment ? ` · ${t('rt.lastIs', { date: route.last_enrolment })}` : ''}</p>
              <p className="mt-0.5 text-[13px] text-muted">{steps(route.route)}</p>
              {route.automatic && <p className="mt-0.5 text-[12px] text-muted">{t('rt.automatic', { reason: route.suggested?.reason ?? '' })}</p>}
            </>
          ) : (
            <p className="text-[13px] text-muted">{route.suggested ? t('rt.suggested', { route: t(route.suggested.route === 'qcto' ? 'rt.qcto' : 'rt.legacy'), reason: route.suggested.reason }) : t('rt.notSet')}</p>
          )}
        </div>
        {canSet && !editing && <Button size="sm" variant="secondary" onClick={() => setEditing(true)}>{t(route.route ? 'rt.change' : 'rt.set')}</Button>}
      </div>
      {editing && (
        <div className="mt-3 grid gap-3 border-t border-line pt-3">
          <fieldset className="grid gap-2 sm:grid-cols-2">
            <legend className="sr-only">{t('rt.title')}</legend>
            {(['qcto', 'legacy'] as const).map((r) => (
              <label key={r} className={cx('flex cursor-pointer gap-2.5 rounded-xl border-[1.5px] p-3', form.route === r ? 'border-brand bg-brand-soft/60' : 'border-line')}>
                <input type="radio" name={`route-${code}`} className="mt-1" checked={form.route === r}
                  onChange={() => setForm((f) => ({ ...f, route: r, quality_body: r === 'qcto' ? 'QCTO' : f.quality_body === 'QCTO' || f.quality_body === '' ? (route.suggested?.body && route.suggested.body !== 'QCTO' ? route.suggested.body : '') : f.quality_body }))} />
                <span><span className="block text-[14px] font-semibold text-ink">{t(r === 'qcto' ? 'rt.qcto' : 'rt.legacy')}{route.suggested?.route === r ? ` · ${t('rt.suggestedTag')}` : ''}</span>
                  <span className="block text-[12px] text-muted">{steps(r)}</span></span>
              </label>
            ))}
          </fieldset>
          <div className="grid gap-3 sm:grid-cols-2">
            <label className="text-[13px] font-semibold text-ink">{t('rt.body')}
              <input list={`bodies-${code}`} className={cx(inputClass, 'mt-1')} value={form.quality_body} onChange={(e) => setForm((f) => ({ ...f, quality_body: e.target.value }))} placeholder={form.route === 'legacy' ? t('rt.bodyHint') : 'QCTO'} />
              <datalist id={`bodies-${code}`}>{BODIES.map((b) => <option key={b} value={b} />)}</datalist>
            </label>
            {form.route === 'qcto'
              ? <label className="text-[13px] font-semibold text-ink">{t('rt.partner')}<input className={cx(inputClass, 'mt-1')} value={form.quality_partner} onChange={(e) => setForm((f) => ({ ...f, quality_partner: e.target.value }))} placeholder={t('rt.partnerHint')} /></label>
              : <label className="text-[13px] font-semibold text-ink">{t('rt.last')}<input type="date" className={cx(inputClass, 'mt-1')} value={form.last_enrolment} onChange={(e) => setForm((f) => ({ ...f, last_enrolment: e.target.value }))} /></label>}
          </div>
          <p className="text-[12px] text-muted">{t('rt.funderNote')}</p>
          <div className="flex gap-2">
            <Button size="sm" loading={save.isPending} onClick={() => save.mutate()}>{t(route.confirmed ? 'rt.save' : 'rt.confirm')}</Button>
            {route.confirmed && <Button size="sm" variant="ghost" onClick={() => setEditing(false)}>{t('common.cancel')}</Button>}
          </div>
        </div>
      )}
    </Card>
  );
}

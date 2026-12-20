import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, ExternalLink } from 'lucide-react';
import type { ModerationItem } from '@simuwork/core';
import { Badge, Button, Card, cx, inputClass, PageHeader, Skeleton } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { ReasonBadge } from './Moderate';
import { intlLocale } from '@simuwork/core';

/** One item to moderate: the assessor's judgement, the evidence, and the moderator's verdict. */
export default function ModerateItem() {
  const { id = '' } = useParams();
  const { t, locale } = useI18n();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['moderation-item', id], queryFn: () => api<{ data: ModerationItem }>(`/moderation/${id}`) });
  const [verdict, setVerdict] = useState<'agreed' | 'sent_back' | null>(null);
  const [note, setNote] = useState('');
  const save = useMutation({
    mutationFn: () => api<{ data: ModerationItem }>(`/moderation/${id}`, { method: 'POST', body: { verdict, note: note || null } }),
    onSuccess: (r) => { qc.setQueryData(['moderation-item', id], { data: { ...q.data!.data, ...r.data } }); void qc.invalidateQueries({ queryKey: ['moderation'] }); },
  });
  const m = q.data?.data;
  if (!m) return <Skeleton className="h-96 max-w-3xl" />;
  const ev = m.evidence;
  const evidenceLink = m.subject_type === 'sitting' ? `/assess/sittings/${m.subject_id}` : ev?.attempt_id ? `/assess/runs/${ev.attempt_id}` : null;
  return (
    <div className="sw-in max-w-3xl space-y-4">
      <Link to="/moderate" className="inline-flex items-center gap-1 text-[13px] font-semibold text-brand"><ArrowLeft className="size-4" />{t('mo.back')}</Link>
      <PageHeader title={m.learner} lead={`${m.task?.title ?? ''} · ${t('mo.by', { name: m.assessor ?? '—' })}`} />
      <Card className="space-y-3 p-5">
        <div className="flex flex-wrap items-center gap-2">
          <ReasonBadge reason={m.reason} />
          {m.result && <Badge tone={m.result === 'competent' ? 'success' : 'warning'}>{t(m.result === 'competent' ? 'rv.competent' : 'rv.notYet')}</Badge>}
          {ev?.round && <span className="text-[13px] text-muted">{t('mo.round', { n: ev.round })}</span>}
          {ev?.score != null && <span className="text-[13px] text-muted">{t('rv.score', { n: ev.score })}</span>}
        </div>
        {m.appeal_text && <div className="rounded-xl bg-[#FCEBEB] p-3"><p className="text-[12px] font-bold text-[#C92A2F]">{t('mo.appealSays')}</p><p className="mt-1 text-[14px] text-ink">{m.appeal_text}</p></div>}
        {ev?.feedback && <div><p className="text-[12px] font-semibold text-muted">{t('mo.assessorFeedback')}</p><p className="text-[14px] text-ink">{ev.feedback}</p></div>}
        {ev?.observation && (
          <ul className="space-y-1 text-[14px]">
            {ev.observation.map((o) => <li key={o.item} className="flex items-start gap-2"><Badge tone={o.met ? 'success' : 'danger'}>{t(o.met ? 'rv.met' : 'rv.notMet')}</Badge><span className="text-ink">{o.item}{o.note ? ` — ${o.note}` : ''}</span></li>)}
          </ul>
        )}
        {evidenceLink && <Link to={evidenceLink} className="inline-flex items-center gap-1 text-[14px] font-semibold text-brand"><ExternalLink className="size-4" />{t('mo.openEvidence')}</Link>}
      </Card>
      {m.status !== 'open' ? (
        <Card className="p-5">
          <Badge tone={m.status === 'agreed' ? 'success' : 'danger'}>{t(`mo.status.${m.status}`)}</Badge>
          <p className="mt-2 text-[13px] text-muted">{t('mo.decidedBy', { name: m.moderator ?? '—', date: new Date(m.decided_at ?? m.at).toLocaleDateString(intlLocale(locale)) })}</p>
          {m.note && <p className="mt-2 text-[14px] text-ink">{m.note}</p>}
        </Card>
      ) : (
        <Card className="space-y-4 p-5">
          <h2 className="text-[16px] font-semibold text-ink">{t('mo.verdict')}</h2>
          <div role="radiogroup" aria-label={t('mo.verdict')} className="flex gap-2">
            {(['agreed', 'sent_back'] as const).map((v) => (
              <button key={v} type="button" role="radio" aria-checked={verdict === v} onClick={() => setVerdict(v)}
                className={cx('h-10 flex-1 rounded-xl border text-[14px] font-semibold', verdict === v ? (v === 'agreed' ? 'border-[#0E7C66] bg-[#E6F4F0] text-[#0E7C66]' : 'border-[#C92A2F] bg-[#FCEBEB] text-[#C92A2F]') : 'border-line text-ink')}>
                {t(m.reason === 'appeal' ? `mo.appeal.${v}` : `mo.do.${v}`)}
              </button>
            ))}
          </div>
          <label className="block text-[13px] font-semibold text-ink">{t(verdict === 'sent_back' ? 'mo.noteNeeded' : 'mo.note')}
            <textarea className={cx(inputClass, 'mt-1 min-h-24 py-2')} maxLength={1000} value={note} onChange={(e) => setNote(e.target.value)} />
          </label>
          {m.reason === 'appeal' && <p className="text-[12px] text-muted">{t('mo.learnerSees')}</p>}
          {save.isError && <p role="alert" className="text-[13px] text-[#C92A2F]">{save.error instanceof ApiError ? Object.values(save.error.errors)[0]?.[0] ?? save.error.message : t('common.error')}</p>}
          <Button disabled={verdict === null || (verdict === 'sent_back' && note.trim() === '')} loading={save.isPending} onClick={() => save.mutate()}>{t('mo.save')}</Button>
        </Card>
      )}
    </div>
  );
}

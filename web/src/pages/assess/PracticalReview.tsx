import { useState } from 'react';
import { Link } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, ClipboardCheck, MessageSquare } from 'lucide-react';
import type { PracticalReviewGroup } from '@simuwork/core';
import { Badge, Button, Card, cx, EmptyState, inputClass, PageHeader, Skeleton, useToast } from '../../components/ui';
import { API_BASE, api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

const FLAGS = ['outside_centre', 'no_location', 'marked_by_hand', 'old_photo', 'photo_reused', 'not_right'] as const;
const isFlag = (f: string): f is (typeof FLAGS)[number] => (FLAGS as readonly string[]).includes(f);
type Row = PracticalReviewGroup['records'][number];
/** Ready for "Approve all unflagged": done without help, every checklist item ticked in class, no flags. */
const clean = (r: Row) => r.may_sign && r.status === 'done' && r.flags.length === 0 && (r.task.items.length === 0 || (r.checklist?.length === r.task.items.length && r.checklist.every(Boolean)));

/**
 * PE-1b (approved by Srini, 25 Dec 2026): the assessor signs off the real work recorded in class, a class at a time.
 * Flagged records come first and are opened one by one; the rest can be approved together with one declaration.
 */
export default function PracticalReview() {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['assess-practical'], retry: false, queryFn: () => api<{ data: PracticalReviewGroup[] }>('/assess/practical') });
  const [picked, setPicked] = useState<string[]>([]);
  const [result, setResult] = useState<'competent' | 'not_yet'>('competent');
  const [feedback, setFeedback] = useState('');
  const [checked, setChecked] = useState(false);
  const [declared, setDeclared] = useState(false);
  const [error, setError] = useState('');
  const groups = q.data?.data;
  const rows = groups?.flatMap((g) => g.records) ?? [];
  const pickedFlagged = rows.some((r) => picked.includes(r.id) && r.flags.length > 0);
  const sign = useMutation({
    mutationFn: () => api<{ data: PracticalReviewGroup[]; decided: string[] }>('/assess/practical/decisions', { method: 'POST', body: { record_ids: picked, result, feedback: feedback.trim(), flags_checked: checked, declaration: declared } }),
    onSuccess: (r) => {
      qc.setQueryData(['assess-practical'], { data: r.data });
      toast(t('prv.signed', { n: r.decided.length }));
      setPicked([]); setFeedback(''); setChecked(false); setDeclared(false); setError('');
    },
    onError: (e) => setError(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error')),
  });
  const submit = () => {
    setError('');
    if (result === 'competent' && feedback.trim().length < 10) { setError(t('prv.needWell')); return; }
    if (result === 'not_yet' && feedback.trim().length < 3) { setError(t('prv.needNext')); return; }
    if (pickedFlagged && !checked) { setError(t('prv.needChecked')); return; }
    if (!declared) { setError(t('prv.needDeclare')); return; }
    sign.mutate();
  };

  if (q.isError) return <div className="sw-in max-w-3xl"><PageHeader title={t('prv.title')} /><Card className="p-5 text-[14px] text-muted">{t('prv.notYou')}</Card></div>;
  return (
    <div className="sw-in max-w-4xl space-y-4 pb-48">
      <Link to="/assess" className="inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('rv.title')}</Link>
      <PageHeader title={t('prv.title')} lead={t('prv.lead')} />
      {!groups ? <Skeleton className="h-64 rounded-2xl" /> : groups.length === 0 ? <EmptyState icon={<ClipboardCheck className="size-6" />} title={t('prv.none')} body={t('prv.noneBody')} /> : groups.map((g) => {
        const ready = g.records.filter(clean).map((r) => r.id);
        return (
          <Card key={g.session.id} className="p-0">
            <div className="flex flex-wrap items-center gap-2 border-b border-line px-4 py-3">
              <div className="min-w-0 flex-1">
                <p className="font-semibold text-ink">{g.session.class}{g.session.title ? ` · ${g.session.title}` : ''}</p>
                <p className="text-[13px] text-muted">{new Date(g.session.starts_at).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short', year: 'numeric' })} · {t('prv.count', { n: g.records.length })}</p>
              </div>
              {ready.length > 0 && <Button size="sm" variant="secondary" onClick={() => { setPicked(ready); setResult('competent'); }}>{t('prv.approveAll', { n: ready.length })}</Button>}
            </div>
            <ul className="divide-y divide-line">
              {g.records.map((r) => (
                <li key={r.id} className={cx('flex gap-3 px-4 py-3', r.flags.length > 0 && 'bg-[#FFF7E6]/60 dark:bg-[#8A5A00]/10')}>
                  <input type="checkbox" className="mt-1 size-5" aria-label={r.learner} disabled={!r.may_sign} checked={picked.includes(r.id)} onChange={() => setPicked((p) => (p.includes(r.id) ? p.filter((x) => x !== r.id) : [...p, r.id]))} />
                  <div className="min-w-0 flex-1 space-y-1">
                    <div className="flex flex-wrap items-center gap-1.5">
                      <span className="font-semibold text-ink">{r.learner}</span>
                      <Badge tone={r.status === 'done' ? 'success' : 'warning'}>{t(r.status === 'done' ? 'prv.done' : 'prv.withHelp')}</Badge>
                      {r.try > 1 && <span className="text-[12px] text-muted">{t('prv.try', { n: r.try })}</span>}
                      {r.flags.filter(isFlag).map((f) => <Badge key={f} tone="warning">{t(`prv.f.${f}`)}</Badge>)}
                      {!r.may_sign && <Badge>{t('prv.ownRecord')}</Badge>}
                    </div>
                    <p className="text-[13px] text-muted">{`${r.task.code} · ${r.task.title}`}{r.task.items.length > 0 ? ` · ${t('prv.ticked', { n: (r.checklist ?? []).filter(Boolean).length, of: r.task.items.length })}` : ''}</p>
                    {r.note && <p className="text-[14px] text-ink">{r.note}</p>}
                    {r.photo_ids.length > 0 && <div className="flex gap-1.5">{r.photo_ids.map((p) => <a key={p} href={`${API_BASE}/assess/practical-photos/${p}`} target="_blank" rel="noreferrer"><img src={`${API_BASE}/assess/practical-photos/${p}`} alt={t('prv.photoOf', { name: r.learner })} className="h-16 w-20 rounded-md object-cover" loading="lazy" /></a>)}</div>}
                    <p className="text-[11px] text-muted">{r.where}{r.by ? ` · ${r.by}` : ''}</p>
                    {r.replies > 0 && <p className="inline-flex items-center gap-1 text-[12px] text-muted"><MessageSquare className="size-3.5" />{t('prv.replies', { n: r.replies })}</p>}
                  </div>
                </li>
              ))}
            </ul>
          </Card>
        );
      })}

      {picked.length > 0 && (
        <Card role="dialog" aria-label={t('prv.signFor', { n: picked.length })} className="fixed inset-x-0 bottom-0 z-40 mx-auto max-h-[80vh] max-w-2xl space-y-3 overflow-y-auto rounded-b-none p-4 shadow-xl">
          <h2 className="font-bold text-ink">{t('prv.signFor', { n: picked.length })}</h2>
          <div className="flex gap-2" role="radiogroup" aria-label={t('prv.result')}>
            {(['competent', 'not_yet'] as const).map((k) => (
              <button key={k} type="button" role="radio" aria-checked={result === k} onClick={() => setResult(k)}
                className={cx('rounded-full border px-3 py-1.5 text-[13px] font-semibold', result === k ? 'border-brand bg-brand text-white' : 'border-line bg-surface text-ink hover:bg-surface-2')}>{t(k === 'competent' ? 'rv.competent' : 'rv.notYet')}</button>
            ))}
          </div>
          <div>
            <label htmlFor="prv-feedback" className="text-[13px] font-semibold text-ink">{t(result === 'competent' ? 'prv.feedbackWell' : 'prv.feedbackNext')}</label>
            <textarea id="prv-feedback" rows={3} maxLength={2000} className={cx(inputClass, 'mt-1 h-auto py-2')} value={feedback} onChange={(e) => setFeedback(e.target.value)} />
            {picked.length > 1 && <p className="mt-1 text-[12px] text-muted">{t('prv.sameFeedback', { n: picked.length })}</p>}
          </div>
          {pickedFlagged && <label className="flex items-start gap-2 text-[14px] text-ink"><input type="checkbox" className="mt-1 size-4" checked={checked} onChange={(e) => setChecked(e.target.checked)} />{t('prv.checkedFlags')}</label>}
          <label className="flex items-start gap-2 text-[14px] text-ink"><input type="checkbox" className="mt-1 size-4" checked={declared} onChange={(e) => setDeclared(e.target.checked)} />{t('prv.declare')}</label>
          {error && <p role="alert" className="text-[14px] font-semibold text-[#B42328]">{error}</p>}
          <div className="flex gap-2">
            <Button variant="ghost" onClick={() => { setPicked([]); setError(''); }}>{t('common.cancel')}</Button>
            <Button className="flex-1" loading={sign.isPending} onClick={submit}>{t('prv.sign', { n: picked.length })}</Button>
          </div>
        </Card>
      )}
    </div>
  );
}

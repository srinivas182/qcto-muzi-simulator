import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Share2 } from 'lucide-react';
import { Button, cx, inputClass, useToast } from '../ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

export type InterviewNote = { id: string; by: string | null; company: string | null; body: string | null; scores: Record<string, number> | null; shared: boolean; mine: boolean; at: string };
const CRITERIA = ['communication', 'attitude', 'computer'] as const;

/**
 * OB-5 (20 Dec 2026): interviewers' notes and a 1-5 score sheet on one interview. The academy can share one of its
 * own notes with the interviewing company; a company sees only its own notes and those shared with it.
 */
export function InterviewNotes({ notes, average, post, company, hasCompany }: { notes: InterviewNote[]; average: number | null; post: string; company: boolean; hasCompany: boolean }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const [body, setBody] = useState('');
  const [scores, setScores] = useState<Record<string, number>>({});
  const done = () => { void qc.invalidateQueries({ queryKey: ['interviews'] }); void qc.invalidateQueries({ queryKey: ['applications'] }); };
  const fail = (e: unknown) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error');
  const save = useMutation({ mutationFn: () => api(post, { method: 'POST', body: { body: body.trim() || null, scores } }),
    onSuccess: () => { toast(t('ivs.saved')); setBody(''); setScores({}); setOpen(false); done(); }, onError: fail });
  const share = useMutation({ mutationFn: (n: InterviewNote) => api(`/interview-notes/${n.id}`, { method: 'PATCH', body: { shared: !n.shared } }), onSuccess: done, onError: fail });
  return (
    <div className="mt-2 space-y-2 text-[13px]" aria-label={t('ivs.notes')}>
      {average !== null && <p className="font-semibold text-ink">{t('ivs.average', { n: average })}</p>}
      {notes.map((n) => (
        <div key={n.id} className="rounded-lg bg-surface-2 p-2.5">
          <p className="text-[12px] text-muted">{n.by ?? '—'}{n.company ? ` · ${n.company}` : ''} · {new Date(n.at).toLocaleDateString()}</p>
          {n.scores && <p className="mt-1 flex flex-wrap gap-1.5">{Object.entries(n.scores).map(([k, v]) => <span key={k} className="rounded-full bg-surface px-2 py-0.5 text-[12px] font-semibold text-ink">{t(`ivs.c.${k}` as 'ivs.c.communication')} {v}/5</span>)}</p>}
          {n.body && <p className="mt-1 whitespace-pre-wrap text-ink">{n.body}</p>}
          {!company && hasCompany && n.company === null && (
            <button type="button" className={cx('mt-1 inline-flex items-center gap-1 text-[12px] font-semibold', n.shared ? 'text-[#0B7A5C]' : 'text-brand')} aria-pressed={n.shared} onClick={() => share.mutate(n)}>
              <Share2 className="size-3" />{t(n.shared ? 'ivs.shared' : 'ivs.share')}
            </button>
          )}
        </div>
      ))}
      {!open ? <Button size="sm" variant="ghost" onClick={() => setOpen(true)}>{t('ivs.addNote')}</Button> : (
        <div className="space-y-2 rounded-lg border border-line p-2.5">
          {CRITERIA.map((c) => (
            <div key={c} role="radiogroup" aria-label={t(`ivs.c.${c}`)} className="flex flex-wrap items-center gap-1.5">
              <span className="w-36 text-ink">{t(`ivs.c.${c}`)}</span>
              {[1, 2, 3, 4, 5].map((v) => (
                <button key={v} type="button" role="radio" aria-checked={scores[c] === v} onClick={() => setScores({ ...scores, [c]: v })}
                  className={cx('size-8 rounded-lg border text-[13px] font-semibold', scores[c] === v ? 'border-brand bg-brand text-white' : 'border-line text-ink')}>{v}</button>
              ))}
            </div>
          ))}
          <textarea aria-label={t('ivs.noteText')} placeholder={t('ivs.noteText')} rows={3} maxLength={2000} value={body} onChange={(e) => setBody(e.target.value)} className={cx(inputClass, 'h-auto py-2')} />
          {!company && hasCompany && <p className="text-[12px] text-muted">{t('ivs.privateHint')}</p>}
          <div className="flex gap-2">
            <Button size="sm" loading={save.isPending} disabled={body.trim() === '' && Object.keys(scores).length === 0} onClick={() => save.mutate()}>{t('ivs.saveNote')}</Button>
            <Button size="sm" variant="ghost" onClick={() => setOpen(false)}>{t('common.cancel')}</Button>
          </div>
        </div>
      )}
    </div>
  );
}

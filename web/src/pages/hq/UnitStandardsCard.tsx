import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ClipboardPaste, ListChecks, Plus, Trash2 } from 'lucide-react';
import { Button, Card, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Row = { saqa_id: string; title: string; nqf_level: number; credits: number; kind: 'fundamental' | 'core' | 'elective' };
type CurriculumRow = Omit<Row, 'nqf_level' | 'credits'> & { nqf_level: number | null; credits: number | null };
type Data = { data: Row[]; curriculum?: CurriculumRow[]; from_curriculum?: boolean };
const KINDS = ['fundamental', 'core', 'elective'] as const;
const input = 'h-9 w-full rounded-lg border border-line bg-surface px-2 text-[13px] text-ink focus:border-brand focus:outline-none';

/**
 * SF-4a-2: a legacy programme's unit standards (SAQA ID, title, NQF level, credits). The SETA's Statement of Results and
 * transcript sheets list them for every learner. Filled from the imported curriculum when it has each level and credit
 * (20 Dec 2026); otherwise HQ loads the curriculum's list, completes it and saves. Pasting stays for corrections.
 */
export function UnitStandardsCard({ code, canSet }: { code: string; canSet: boolean }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const key = ['unit-standards', code];
  const q = useQuery({ queryKey: key, queryFn: async () => api<Data>(`/platform/programmes/${code}/unit-standards`) });
  const [rows, setRows] = useState<Row[] | null>(null);
  const [paste, setPaste] = useState('');
  const [skipped, setSkipped] = useState<string[]>([]);
  const err = (e: unknown) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error');
  const read = useMutation({
    mutationFn: async () => (await api<{ data: { rows: Row[]; skipped: string[] } }>('/platform/unit-standards/parse', { method: 'POST', body: { text: paste } })).data,
    onSuccess: (d) => { setRows([...(rows ?? []), ...d.rows]); setSkipped(d.skipped); setPaste(''); },
    onError: err,
  });
  const save = useMutation({
    mutationFn: async () => (await api<{ data: Row[] }>(`/platform/programmes/${code}/unit-standards`, { method: 'PUT', body: { rows } })).data,
    onSuccess: () => { void qc.invalidateQueries({ queryKey: key }); setRows(null); setSkipped([]); toast(t('ust.saved')); },
    onError: err,
  });
  const list = rows ?? q.data?.data ?? [];
  const curriculum = q.data?.curriculum ?? [];
  const useCurriculum = () => setRows(curriculum.map((r) => ({ ...r, nqf_level: r.nqf_level ?? ('' as unknown as number), credits: r.credits ?? ('' as unknown as number) })));
  const credits = list.reduce((n, r) => n + (Number(r.credits) || 0), 0);
  const set = (i: number, patch: Partial<Row>) => setRows(list.map((r, j) => (j === i ? { ...r, ...patch } : r)));
  return (
    <Card className="mt-4 p-5" role="region" aria-label={t('ust.title')}>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="flex items-center gap-2 text-[15px] font-bold text-ink"><ListChecks className="size-4 text-brand" aria-hidden />{t('ust.title')}</h2>
          <p className="mt-1 max-w-2xl text-[13px] text-muted">{t('ust.lead')}</p>
        </div>
        <p className="text-[13px] font-semibold text-ink">{t('ust.count', { n: list.length, credits })}</p>
      </div>
      {!rows && q.data?.from_curriculum && <p className="mt-2 text-[12px] text-muted">{t('ust.fromCurriculum')}</p>}
      {(() => { const n = list.filter((r) => r.nqf_level == null || r.credits == null || (r.nqf_level as unknown) === '' || (r.credits as unknown) === '').length;
        return n > 0 ? <p role="alert" className="mt-2 text-[13px] font-semibold text-[#8A5A00]">{t('ust.gaps', { n })}</p> : null; })()}
      {!rows && list.length === 0 && curriculum.length > 0 && canSet && (
        <div className="mt-3 flex flex-wrap items-center gap-3 rounded-xl border border-line p-3">
          <p className="text-[13px] text-ink">{t('ust.curriculumHas', { n: curriculum.length })}</p>
          <Button size="sm" onClick={useCurriculum}>{t('ust.useCurriculum')}</Button>
        </div>
      )}
      {list.length > 0 && (
        <div className="mt-3 overflow-x-auto">
          <table className="w-full min-w-[640px] text-left text-[13px]">
            <thead className="text-[12px] text-muted"><tr><th className="py-1 pr-2">{t('ust.saqa')}</th><th className="pr-2">{t('ust.name')}</th><th className="w-20 pr-2">{t('ust.level')}</th><th className="w-20 pr-2">{t('ust.credits')}</th><th className="w-32 pr-2">{t('ust.kind')}</th>{rows && <th className="w-10" />}</tr></thead>
            <tbody className="divide-y divide-line">
              {list.map((r, i) => rows ? (
                <tr key={i}>
                  <td className="py-1 pr-2"><input className={input} aria-label={t('ust.saqaOf', { n: i + 1 })} value={r.saqa_id} onChange={(e) => set(i, { saqa_id: e.target.value.replace(/\D/g, '') })} /></td>
                  <td className="pr-2"><input className={input} aria-label={t('ust.nameOf', { n: i + 1 })} value={r.title} onChange={(e) => set(i, { title: e.target.value })} /></td>
                  <td className="pr-2"><input className={input} inputMode="numeric" aria-label={t('ust.levelOf', { n: i + 1 })} value={r.nqf_level || ''} onChange={(e) => set(i, { nqf_level: Number(e.target.value.replace(/\D/g, '')) })} /></td>
                  <td className="pr-2"><input className={input} inputMode="numeric" aria-label={t('ust.creditsOf', { n: i + 1 })} value={r.credits || ''} onChange={(e) => set(i, { credits: Number(e.target.value.replace(/\D/g, '')) })} /></td>
                  <td className="pr-2"><select className={input} aria-label={t('ust.kindOf', { n: i + 1 })} value={r.kind} onChange={(e) => set(i, { kind: e.target.value as Row['kind'] })}>{KINDS.map((k) => <option key={k} value={k}>{t(`ust.k.${k}`)}</option>)}</select></td>
                  <td><button type="button" className="rounded p-1.5 text-muted hover:text-[#B42318]" aria-label={t('ust.remove', { n: i + 1 })} onClick={() => setRows(list.filter((_, j) => j !== i))}><Trash2 className="size-4" /></button></td>
                </tr>
              ) : (
                <tr key={r.saqa_id}><td className="py-1.5 pr-2 font-semibold text-ink">{r.saqa_id}</td><td className="pr-2 text-ink">{r.title}</td><td className="pr-2">{r.nqf_level}</td><td className="pr-2">{r.credits}</td><td className="pr-2 text-muted">{t(`ust.k.${r.kind}`)}</td></tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {list.length === 0 && <p className="mt-3 text-[13px] text-muted">{t('ust.none')}</p>}
      {canSet && (
        <div className="mt-4 space-y-3">
          <label className="block text-[13px] font-semibold text-ink">{t('ust.pasteLabel')}
            <textarea className="mt-1 block h-24 w-full rounded-lg border border-line bg-surface p-2 font-mono text-[12px] text-ink focus:border-brand focus:outline-none" placeholder={'114076\tInterpret and use information from texts\t4\t5'} value={paste} onChange={(e) => setPaste(e.target.value)} />
          </label>
          {skipped.length > 0 && <p className="text-[12px] text-muted">{t('ust.skipped', { n: skipped.length })}</p>}
          <div className="flex flex-wrap gap-2">
            <Button size="sm" variant="secondary" icon={<ClipboardPaste className="size-4" />} disabled={paste.trim() === ''} loading={read.isPending} onClick={() => read.mutate()}>{t('ust.read')}</Button>
            <Button size="sm" variant="secondary" icon={<Plus className="size-4" />} onClick={() => setRows([...list, { saqa_id: '', title: '', nqf_level: 4, credits: 1, kind: 'core' }])}>{t('ust.add')}</Button>
            {rows && <Button size="sm" loading={save.isPending} onClick={() => save.mutate()}>{t('ust.save')}</Button>}
            {rows && <Button size="sm" variant="ghost" onClick={() => { setRows(null); setSkipped([]); }}>{t('ust.cancel')}</Button>}
          </div>
        </div>
      )}
    </Card>
  );
}

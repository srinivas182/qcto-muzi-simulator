import { useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, FilePlus2, Minus } from 'lucide-react';
import { Button, Card, cx, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Kind = 'learner_guide' | 'workbook' | 'practical' | 'assessment' | 'memo';
type Mod = { module: string; title: string; outcomes: number; tasks: number; none: number; documents: Record<Kind, number>; files: { filename: string; kind: string; words: number }[] };
type Check_ = { modules: Mod[]; other: { filename: string; kind: string; words: number }[] };
const KINDS: Kind[] = ['learner_guide', 'workbook', 'practical', 'assessment', 'memo'];

/**
 * U6-2 "Pack check": per module, which of the documents lessons, simulators and assessments are built from were found,
 * and how many outcomes have class tasks; add or replace one document without importing the whole pack again. A
 * knowledge module needs a guide, a workbook and its summative with memo; a practical module needs the practical.
 */
export function PackCheck({ code, canEdit }: { code: string; canEdit: boolean }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const file = useRef<HTMLInputElement>(null);
  const [target, setTarget] = useState<string | null>(null);
  const q = useQuery({ queryKey: ['pack-check', code], queryFn: async () => (await api<{ data: Check_ }>(`/platform/programmes/${code}/pack-check`)).data });
  const add = useMutation({
    mutationFn: (f: File) => {
      const body = new FormData();
      body.append('file', f);
      if (target) body.append('module', target);
      return api<{ data: Check_ & { added: { filename: string; kind: string; module: string | null } } }>(`/platform/programmes/${code}/sources`, { method: 'POST', body });
    },
    onSuccess: (r) => { qc.setQueryData(['pack-check', code], r.data); toast(t('bq.added', { file: r.data.added.filename, module: r.data.added.module ?? '—' })); void qc.invalidateQueries({ queryKey: ['build', code] }); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const mods = q.data?.modules ?? [];
  if (mods.length === 0) return null;
  const needs = (m: Mod): Kind[] => (m.module.startsWith('KM') ? ['learner_guide', 'workbook', 'assessment', 'memo'] : m.module.startsWith('PM') ? ['practical'] : m.module.startsWith('WM') ? [] : ['learner_guide']);
  const gaps = mods.filter((m) => needs(m).some((k) => m.documents[k] === 0)).length;

  return (
    <Card className="mb-5 p-5" aria-label={t('bq.packTitle')}>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-[17px] font-bold text-ink">{t('bq.packTitle')}</h2>
          <p className="mt-0.5 max-w-2xl text-[13px] text-muted">{gaps === 0 ? t('bq.packAllGood') : t('bq.packGaps', { n: gaps })}</p>
        </div>
      </div>
      <input ref={file} type="file" accept=".docx,.doc,.pdf,.txt,.md" className="hidden" aria-label={t('bq.addDoc')}
        onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) add.mutate(f); }} />
      <div className="mt-3 overflow-x-auto">
        <table className="w-full min-w-[720px] text-left text-[13px]">
          <thead><tr className="border-b border-line text-muted">
            <th className="py-2 pr-3 font-semibold">{t('bq.module')}</th>
            {KINDS.map((k) => <th key={k} className="py-2 pr-2 text-center font-semibold">{t(`bq.kind.${k}`)}</th>)}
            <th className="py-2 pr-3 font-semibold">{t('bq.tasks')}</th>
            {canEdit && <th className="py-2"><span className="sr-only">{t('bq.addDoc')}</span></th>}
          </tr></thead>
          <tbody>
            {mods.map((m) => (
              <tr key={m.module} className="border-b border-line last:border-0">
                <td className="py-2 pr-3"><span className="font-semibold text-ink">{m.module}</span> <span className="text-muted">{m.title}</span></td>
                {KINDS.map((k) => {
                  const n = m.documents[k];
                  const needed = needs(m).includes(k);
                  return (
                    <td key={k} className="py-2 pr-2 text-center">
                      {n > 0
                        ? <span role="img" aria-label={t('bq.have', { kind: t(`bq.kind.${k}`) })} className="inline-grid size-6 place-items-center rounded-full bg-[#E7F6F0] text-[#0B7A5C]"><Check className="size-3.5" /></span>
                        : <span role="img" aria-label={t(needed ? 'bq.missing' : 'bq.notNeeded', { kind: t(`bq.kind.${k}`) })} className={cx('inline-grid size-6 place-items-center rounded-full', needed ? 'bg-[#FDECEC] text-[#B42328]' : 'text-line')}><Minus className="size-3.5" /></span>}
                    </td>
                  );
                })}
                <td className="py-2 pr-3 text-muted">{m.module.startsWith('WM') ? t('bq.logbook') : m.tasks + m.none === 0 ? t('bq.notRead') : t('bq.read', { n: m.tasks, of: m.outcomes })}</td>
                {canEdit && <td className="py-2 text-right"><Button size="sm" variant="ghost" icon={<FilePlus2 className="size-4" />} loading={add.isPending && target === m.module}
                  onClick={() => { setTarget(m.module); file.current?.click(); }}>{t('bq.addDoc')}</Button></td>}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <p className="mt-3 text-[12px] text-muted">{t('bq.packNote')}</p>
    </Card>
  );
}

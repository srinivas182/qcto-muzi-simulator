import { useEffect } from 'react';
import { useMutation } from '@tanstack/react-query';
import { GitCompare, Loader2 } from 'lucide-react';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

interface Outcome { code: string; statement: string }
export interface PackDiffData {
  published: number | null; documents: number;
  topics: { new: string[]; removed: string[]; kept: number };
  outcomes: { new: Outcome[]; removed: (Outcome & { content: number })[]; changed: { code: string; before: string; after: string }[]; kept: number };
  content_to_relink: number;
}

/**
 * U4-3: before a new curriculum pack replaces the published one, what changes: topics and outcomes new, removed or
 * reworded, and how much content is linked again through the crosswalk. Read only: nothing is saved.
 */
export function PackDiff({ code, file }: { code: string; file: File }) {
  const { t } = useI18n();
  const diff = useMutation({
    mutationFn: async (f: File) => { const body = new FormData(); body.append('file', f); return (await api<{ data: PackDiffData }>(`/platform/programmes/${code}/module-pack/diff`, { method: 'POST', body })).data; },
  });
  const { mutate } = diff;
  useEffect(() => { mutate(file); }, [file, mutate]);
  if (diff.isPending) return <p className="mt-2 flex items-center gap-2 text-[13px] text-muted"><Loader2 className="size-4 animate-spin" />{t('dif.reading')}</p>;
  if (diff.isError) return <p className="mt-2 text-[13px] font-semibold text-[#B42318]">{diff.error instanceof ApiError ? Object.values(diff.error.errors)[0]?.[0] ?? diff.error.message : t('common.error')}</p>;
  const d = diff.data;
  if (!d) return null;
  const list = (items: string[], max = 6) => (items.length === 0 ? null : <ul className="mt-1 list-disc pl-5 text-[12.5px] text-ink">{items.slice(0, max).map((x) => <li key={x}>{x}</li>)}{items.length > max && <li className="text-muted">{t('dif.more', { n: items.length - max })}</li>}</ul>);
  return (
    <section aria-label={t('dif.title')} className="mt-3 rounded-xl border border-line bg-surface p-3">
      <p className="flex items-center gap-2 text-[14px] font-bold text-ink"><GitCompare className="size-4 text-brand" />{d.published === null ? t('dif.first') : t('dif.title')}</p>
      {d.published !== null && (
        <>
          <p className="mt-1 text-[13px] text-ink">{t('dif.topics', { added: d.topics.new.length, removed: d.topics.removed.length, kept: d.topics.kept })}</p>
          {list(d.topics.new.map((x) => `+ ${x}`))}{list(d.topics.removed.map((x) => `− ${x}`))}
          <p className="mt-2 text-[13px] text-ink">{t('dif.outcomes', { added: d.outcomes.new.length, removed: d.outcomes.removed.length, changed: d.outcomes.changed.length, kept: d.outcomes.kept })}</p>
          {list(d.outcomes.changed.map((x) => `${x.code}: ${x.after}`))}
          {d.content_to_relink > 0 && <p className="mt-2 text-[13px] font-semibold text-[#B45309]">{t('dif.relink', { n: d.content_to_relink })}</p>}
          {d.topics.new.length + d.outcomes.new.length > 0 && <p className="mt-1 text-[12.5px] text-muted">{t('dif.generate')}</p>}
        </>
      )}
      {d.published === null && <p className="mt-1 text-[13px] text-muted">{t('dif.firstLead', { topics: d.topics.new.length, outcomes: d.outcomes.new.length })}</p>}
    </section>
  );
}

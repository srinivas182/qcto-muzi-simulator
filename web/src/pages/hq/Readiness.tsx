import { useState } from 'react';
import { Link } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Sparkles, Wallet } from 'lucide-react';
import { Button, Card, cx, Drawer, inputClass, Skeleton, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { can, useSession } from '../../lib/session';

type Status = 'ready' | 'partly' | 'missing';
interface Topic { number: number; title: string; lessons: number; simulators: number; questions: number; status: Status }
interface Row { code: string; title: string; version: number | null; topics: Topic[]; ready: number; partly: number; missing: number; percent: number }
interface Month { spent: number; budget: number | null; left: number | null; calls: number }
interface Estimate { counts: Record<string, number>; estimate: { items: number; zar: number }; month: Month; ai: boolean }
type Kind = 'lesson' | 'simulator' | 'assessment';

const TONE: Record<Status, string> = { ready: 'bg-[#0B7A5C]', partly: 'bg-[#E5A100]', missing: 'bg-[#B42318]' };
const rand = (n: number) => `R${n.toFixed(2)}`;

/**
 * U4-1: HQ sees at a glance what is ready per programme and topic (a live lesson, a live simulator and enough quiz
 * questions), and generates what is missing in one click, with the cost and this month's AI budget shown first.
 */
export default function Readiness() {
  const { t } = useI18n();
  const { data: session } = useSession();
  const q = useQuery({ queryKey: ['hq-readiness'], queryFn: async () => (await api<{ data: { programmes: Row[]; month: Month } }>('/platform/readiness')).data });
  const [generate, setGenerate] = useState<Row | null>(null);
  const d = q.data;
  return (
    <div className="sw-in space-y-5">
      <div>
        <h1 className="text-[26px] font-bold tracking-tight text-ink">{t('rd.title')}</h1>
        <p className="text-[14px] text-muted">{t('rd.lead')}</p>
      </div>
      {!d ? <Skeleton className="h-72 rounded-2xl" /> : (
        <>
          <Budget month={d.month} canEdit={can(session, 'settings.manage')} />
          <Card className="overflow-x-auto p-0">
            <table className="w-full text-left text-[13px]">
              <thead className="text-muted"><tr><th className="px-4 py-2.5">{t('rd.programme')}</th><th className="px-2 py-2.5">{t('rd.ready')}</th><th className="px-2 py-2.5">{t('rd.topics')}</th><th className="px-4 py-2.5" /></tr></thead>
              <tbody>{d.programmes.map((p) => (
                <tr key={p.code} className="border-t border-line align-middle text-ink">
                  <td className="px-4 py-3"><Link to={`/hq/programmes/${p.code}`} className="font-semibold hover:text-brand">{p.title}</Link>{p.version === null && <span className="block text-[12px] text-muted">{t('rd.noVersion')}</span>}</td>
                  <td className="w-40 px-2 py-3">
                    <span className="font-bold">{p.percent}%</span>
                    <span className="mt-1 block h-2 rounded-full bg-surface-2"><span className="block h-2 rounded-full bg-[#0B7A5C]" style={{ width: `${p.percent}%` }} /></span>
                    <span className="mt-0.5 block text-[11px] text-muted">{t('rd.counts', { ready: p.ready, partly: p.partly, missing: p.missing })}</span>
                  </td>
                  <td className="px-2 py-3">
                    <div className="flex max-w-xl flex-wrap gap-1">
                      {p.topics.map((x) => <span key={x.number} role="img" aria-label={t('rd.topicCell', { n: x.number, title: x.title, status: t(`rd.st.${x.status}`), lessons: x.lessons, sims: x.simulators, questions: x.questions })} title={`${x.number}. ${x.title}`} className={cx('size-4 rounded', TONE[x.status])} />)}
                    </div>
                  </td>
                  <td className="px-4 py-3 text-right">{p.version !== null && p.ready < p.topics.length && can(session, 'content.author') && <Button size="sm" icon={<Sparkles className="size-4" />} onClick={() => setGenerate(p)}>{t('rd.generate')}</Button>}</td>
                </tr>
              ))}</tbody>
            </table>
          </Card>
          <p className="flex flex-wrap gap-3 text-[12px] text-muted">{(['ready', 'partly', 'missing'] as const).map((s) => <span key={s} className="inline-flex items-center gap-1.5"><span className={cx('size-3 rounded', TONE[s])} />{t(`rd.st.${s}`)}</span>)}</p>
        </>
      )}
      {generate && <Generate row={generate} onClose={() => setGenerate(null)} />}
    </div>
  );
}

function Budget({ month, canEdit }: { month: Month; canEdit: boolean }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [value, setValue] = useState(month.budget === null ? '' : String(month.budget));
  const save = useMutation({
    mutationFn: () => api('/platform/readiness/budget', { method: 'PUT', body: { zar: value.trim() === '' ? null : Number(value) } }),
    onSuccess: () => { toast(t('rd.budgetSaved')); void qc.invalidateQueries({ queryKey: ['hq-readiness'] }); },
    onError: () => toast(t('common.error'), 'error'),
  });
  return (
    <Card className="flex flex-wrap items-end gap-4 p-4">
      <Wallet className="size-6 text-brand" />
      <div className="min-w-0 flex-1">
        <p className="text-[13px] text-muted">{t('rd.spent')}</p>
        <p className="text-[20px] font-bold text-ink">{rand(month.spent)}{month.budget !== null && <span className="text-[14px] font-semibold text-muted"> / {rand(month.budget)} · {t('rd.left', { zar: rand(month.left ?? 0) })}</span>}</p>
        <p className="text-[12px] text-muted">{t('rd.estimateNote')}</p>
      </div>
      {canEdit && (
        <form className="flex items-end gap-2" onSubmit={(e) => { e.preventDefault(); save.mutate(); }}>
          <label className="text-[12px] font-semibold text-muted">{t('rd.budget')}<input value={value} onChange={(e) => setValue(e.target.value.replace(/[^0-9.]/g, ''))} inputMode="decimal" placeholder={t('rd.noBudget')} className={cx(inputClass, 'mt-1 h-9 w-36')} /></label>
          <Button size="sm" variant="secondary" type="submit" loading={save.isPending}>{t('rd.saveBudget')}</Button>
        </form>
      )}
    </Card>
  );
}

function Generate({ row, onClose }: { row: Row; onClose: () => void }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const [kinds, setKinds] = useState<Kind[]>(['lesson', 'simulator', 'assessment']);
  const est = useQuery({ queryKey: ['hq-build-estimate', row.code, kinds.join()], enabled: kinds.length > 0,
    queryFn: async () => (await api<{ data: Estimate }>(`/platform/programmes/${row.code}/build/estimate?${kinds.map((k) => `kinds[]=${k}`).join('&')}`)).data });
  const start = useMutation({
    mutationFn: () => api(`/platform/programmes/${row.code}/build`, { method: 'POST', body: { kinds, videos: false } }),
    onSuccess: () => { toast(t('rd.started')); void qc.invalidateQueries({ queryKey: ['hq-readiness'] }); onClose(); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const e = est.data;
  const over = !!e && e.month.left !== null && e.estimate.zar > e.month.left;
  return (
    <Drawer open onClose={onClose} title={t('rd.generateTitle', { title: row.title })} subtitle={t('rd.generateLead')}
      footer={<div className="flex w-full justify-end gap-2"><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button>
        <Button loading={start.isPending} disabled={!e || !e.ai || over || e.estimate.items === 0} onClick={() => start.mutate()}>{t('rd.start', { n: e?.estimate.items ?? 0 })}</Button></div>}>
      <fieldset className="grid gap-2">
        <legend className="text-[13px] font-bold text-ink">{t('rd.what')}</legend>
        {(['lesson', 'simulator', 'assessment'] as const).map((k) => (
          <label key={k} className="flex items-center gap-2 text-[14px] text-ink">
            <input type="checkbox" checked={kinds.includes(k)} onChange={(x) => setKinds((ks) => (x.target.checked ? [...ks, k] : ks.filter((y) => y !== k)))} />
            {t(`rd.kind.${k}`)}{e && kinds.includes(k) ? <span className="text-muted"> · {t('rd.missingN', { n: e.counts[k] ?? 0 })}</span> : null}
          </label>
        ))}
      </fieldset>
      {e && (
        <div className="mt-4 rounded-xl bg-surface-2 p-3 text-[14px] text-ink">
          <p>{t('rd.cost', { n: e.estimate.items, zar: rand(e.estimate.zar) })}</p>
          <p className="mt-1 text-[13px] text-muted">{e.month.budget === null ? t('rd.noBudgetSet', { spent: rand(e.month.spent) }) : t('rd.budgetLine', { spent: rand(e.month.spent), budget: rand(e.month.budget), left: rand(e.month.left ?? 0) })}</p>
          {!e.ai && <p className="mt-2 font-semibold text-[#B42318]">{t('rd.noAi')}</p>}
          {over && <p className="mt-2 font-semibold text-[#B42318]">{t('rd.over')}</p>}
          <p className="mt-2 text-[12px] text-muted">{t('rd.publishNote')}</p>
        </div>
      )}
    </Drawer>
  );
}

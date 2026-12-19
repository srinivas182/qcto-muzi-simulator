import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Sparkles } from 'lucide-react';
import { Button, Card, cx, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Plan = {
  version: number | null; outcomes: number; material: boolean; live_as_made: boolean;
  make: { lessons: number; simulators: number; jobs: number; questions: number; tests: number; repairs?: number; quizzes?: number; quiz_questions?: number; pools?: number; pool_jobs?: number; };
  ai: { zar: number; items: number; ready: boolean };
  videos: { minutes: number; zar: number | null; ready: boolean; balance: { amount: number; currency: string } | null };
  month: { spent: number; budget: number | null; left: number | null }; fits: boolean;
};
const rand = (n: number) => `R${n.toFixed(2)}`;

/**
 * U6-4: one plan after an import. What the build makes, what the AI costs against this month's budget, and (only when
 * presenter videos are ticked) the video minutes and their cost, separately, with the video account's balance. One
 * button builds it all; HQ chooses whether each item goes live as it is made or waits for the experts' review.
 */
export function PlanCard({ code, canBuild, canGoLive }: { code: string; canBuild: boolean; canGoLive: boolean }) {
  const { t } = useI18n();
  const toast = useToast();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['plan', code], queryFn: async () => (await api<{ data: Plan }>(`/platform/programmes/${code}/plan`)).data });
  const [videos, setVideos] = useState(false);
  const [live, setLive] = useState<boolean | null>(null);
  const build = useMutation({
    mutationFn: async (p: Plan) => {
      const goLive = live ?? p.live_as_made;
      if (canGoLive && goLive !== p.live_as_made) await api(`/platform/programmes/${code}/pilot`, { method: 'PUT', body: { on: goLive } });
      return api(`/platform/programmes/${code}/build`, { method: 'POST', body: { kinds: ['lesson', 'simulator', 'assessment'], videos } });
    },
    onSuccess: () => { toast(t('bq.planStarted')); for (const k of [['plan', code], ['build', code], ['hq-readiness']]) void qc.invalidateQueries({ queryKey: k }); },
    onError: (e) => toast(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t('common.error'), 'error'),
  });
  const p = q.data;
  if (!p || p.version === null) return null;
  const m = p.make;
  const nothing = m.lessons + m.simulators + m.tests + (m.repairs ?? 0) === 0;
  const total = p.ai.zar + (videos && p.videos.zar !== null ? p.videos.zar : 0);
  const goLive = live ?? p.live_as_made;

  return (
    <Card className="mb-5 p-5" aria-label={t('bq.planTitle')}>
      <h2 className="text-[17px] font-bold text-ink">{t('bq.planTitle')}</h2>
      {nothing ? <p className="mt-1 text-[14px] text-muted">{t('bq.planNothing')}</p> : (
        <>
          <p className="mt-1 text-[14px] text-ink">{t('bq.planMakes', { lessons: m.lessons, jobs: m.jobs, questions: m.questions })}</p>
          {(m.repairs ?? 0) > 0 && <p className="mt-0.5 text-[14px] text-ink">{t('bq.planRepairs', { n: m.repairs ?? 0 })}</p>}
          {(m.quizzes ?? 0) > 0 && <p className="mt-0.5 text-[14px] text-ink">{t('bq.planQuizzes', { n: m.quizzes ?? 0, q: m.quiz_questions ?? 0 })}</p>}
          {(m.pools ?? 0) > 0 && <p className="mt-0.5 text-[14px] text-ink">{t('bq.planPools', { n: m.pools ?? 0, jobs: m.pool_jobs ?? 0 })}</p>}
          <p className="mt-0.5 text-[13px] text-muted">{t(p.material ? 'bq.planFromClass' : 'bq.planFromOutcomes')}</p>
          <dl className="mt-3 grid gap-2 sm:grid-cols-2">
            <div className="rounded-xl bg-surface-2 p-3">
              <dt className="text-[12px] font-semibold text-muted">{t('bq.planAi')}</dt>
              <dd className="text-[20px] font-bold text-ink">≈ {rand(p.ai.zar)}</dd>
              <dd className="text-[12px] text-muted">{p.month.left === null ? t('bq.planNoBudget') : t('bq.planBudget', { left: p.month.left.toFixed(2) })}</dd>
            </div>
            <div className={cx('rounded-xl p-3', videos ? 'bg-surface-2' : 'border border-dashed border-line')}>
              <dt className="text-[12px] font-semibold text-muted">{t('bq.planVideos')}</dt>
              {videos ? <>
                <dd className="text-[20px] font-bold text-ink">{p.videos.zar !== null ? `≈ ${rand(p.videos.zar)}` : t('bq.planMinutes', { n: p.videos.minutes })}</dd>
                <dd className="text-[12px] text-muted">{p.videos.zar !== null ? t('bq.planMinutes', { n: p.videos.minutes }) : t('bq.planNoVideoPrice')}{p.videos.balance ? ` · ${t('bq.planBalance', { amount: p.videos.balance.amount.toFixed(2), currency: p.videos.balance.currency.toUpperCase() })}` : ''}</dd>
              </> : <dd className="text-[13px] text-muted">{t('bq.planVideosOff')}</dd>}
            </div>
          </dl>
          <div className="mt-3 grid gap-2 text-[14px] text-ink">
            <label className="flex items-center gap-2"><input type="checkbox" className="size-4" checked={videos} disabled={!p.videos.ready || m.lessons === 0} onChange={(e) => setVideos(e.target.checked)} />
              {t('bq.planWithVideos')}{!p.videos.ready && <span className="text-[12px] text-muted"> · {t('bq.planNoAvatar')}</span>}</label>
            {canGoLive && (
              <fieldset className="flex flex-wrap gap-x-5 gap-y-1">
                <legend className="sr-only">{t('bq.planWhen')}</legend>
                <label className="flex items-center gap-2"><input type="radio" name={`live-${code}`} checked={goLive} onChange={() => setLive(true)} />{t('bq.planLiveNow')}</label>
                <label className="flex items-center gap-2"><input type="radio" name={`live-${code}`} checked={!goLive} onChange={() => setLive(false)} />{t('bq.planLiveAfter')}</label>
              </fieldset>
            )}
          </div>
          {!p.ai.ready && <p className="mt-2 text-[13px] font-semibold text-[#B42318]">{t('rd.noAi')}</p>}
          {!p.fits && <p className="mt-2 text-[13px] font-semibold text-[#B42318]">{t('rd.over')}</p>}
          {canBuild && <Button className="mt-4" icon={<Sparkles className="size-4" />} loading={build.isPending} disabled={!p.ai.ready || !p.fits} onClick={() => build.mutate(p)}>{t('bq.planBuild', { zar: rand(total) })}</Button>}
        </>
      )}
    </Card>
  );
}

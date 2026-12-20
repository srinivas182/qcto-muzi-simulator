import { Link, useParams } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Flame, Medal, Star, Target, TrendingUp, Users } from 'lucide-react';
import { levelProgress, type LearnRewards, intlLocale } from '@simuwork/core';
import { BadgeTile, LevelRing } from '../../components/rewards/Rewards';
import { Button, Card, cx, Skeleton } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

const ORDER = { weak: 0, growing: 1, untried: 2, strong: 3 } as const;
const TONE = { weak: 'bg-[#FDECEC] text-[#9B1C1C]', growing: 'bg-[#FFF4E5] text-[#8A5A00]', untried: 'bg-surface-2 text-muted', strong: 'bg-[#E6F4EC] text-[#14532D]' } as const;

/** Learner: my level, XP, streak, weekly goal, stars and badges in one programme (Sprint W3.3). */
export default function Rewards() {
  const { eid = '' } = useParams();
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['learn-rewards', eid], queryFn: () => api<{ data: LearnRewards }>(`/learn/enrolments/${eid}/rewards`) });
  const r = q.data?.data;
  return (
    <div className="sw-in mx-auto max-w-2xl space-y-4">
      <Link to={`/learn/enrolments/${eid}`} className="inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted hover:text-ink"><ArrowLeft className="size-4" />{t('lp.allLessons')}</Link>
      <h1 className="text-[26px] font-bold tracking-tight text-ink">{t('rw.title')}</h1>
      {!r ? <Skeleton className="h-72 rounded-2xl" /> : (
        <>
          <div className="relative overflow-hidden rounded-2xl bg-nav p-6 text-white shadow-sm">
            <div aria-hidden className="absolute -right-10 -top-10 size-48 rounded-full bg-[#F5B301] opacity-30 blur-[60px]" />
            <div className="relative flex items-center gap-5">
              <LevelRing xp={r.xp} level={r.level} size={88} />
              <div className="min-w-0 flex-1">
                <p className="text-[12px] font-semibold uppercase tracking-wide text-white/70">{t('rw.levelN', { n: r.level.number })}</p>
                <p className="text-[24px] font-extrabold">{t(`rw.level.${r.level.id}`)}</p>
                <p className="text-[14px] text-white/80">{r.level.next === null ? t('rw.xpTop', { xp: r.xp }) : t('rw.toNext', { n: r.level.next - r.xp })}</p>
                <div className="mt-2 h-2 overflow-hidden rounded-full bg-white/15"><div className="h-full rounded-full bg-[#F5B301]" style={{ width: `${Math.round(100 * levelProgress(r.xp, r.level))}%` }} /></div>
              </div>
            </div>
          </div>
          <div className="grid gap-3 sm:grid-cols-3">
            <Card className="p-4"><Flame aria-hidden className={r.streak.days > 0 ? 'size-7 fill-[#FF7A1A] text-[#FF7A1A]' : 'size-7 text-muted'} /><p className="mt-1 text-[20px] font-bold text-ink">{t('rw.streak', { n: r.streak.days })}</p><p className="text-[13px] text-muted">{t(r.streak.today ? 'rw.streakToday' : 'rw.streakKeep')}</p></Card>
            <Card className="p-4"><Target aria-hidden className="size-7 text-brand" /><p className="mt-1 text-[20px] font-bold text-ink">{t('rw.week', { done: Math.min(r.week.done, r.week.goal), goal: r.week.goal })}</p><p className="text-[13px] text-muted">{t(r.week.done >= r.week.goal ? 'rw.weekDone' : 'rw.weekLead')}</p></Card>
            <Card className="p-4"><Star aria-hidden className="size-7 fill-[#F5B301] text-[#F5B301]" /><p className="mt-1 text-[20px] font-bold text-ink">{t('rw.starsCount', { n: r.stars.earned, max: r.stars.max })}</p><p className="text-[13px] text-muted">{t('rw.starsLead')}</p></Card>
          </div>
          {r.strengths.length > 0 && (
            <Card className="p-5">
              <h2 className="text-[17px] font-bold text-ink">{t('rw.strengths')}</h2>
              <p className="text-[13px] text-muted">{t('rw.strengthsLead')}</p>
              <ul className="mt-3 divide-y divide-line">
                {[...r.strengths].sort((a, b) => ORDER[a.status] - ORDER[b.status]).map((o) => (
                  <li key={o.outcome} className="flex flex-wrap items-center gap-3 py-2.5">
                    <span className={cx('rounded-full px-2.5 py-0.5 text-[12px] font-bold', TONE[o.status])}>{t(`rw.st.${o.status}`)}</span>
                    <span className="min-w-0 flex-1 text-[14px] text-ink"><span className="font-mono text-[12px] text-muted">{o.outcome}</span> {o.text}</span>
                    {o.status !== 'strong' && <Link to={`/learn/enrolments/${eid}/simulators/${o.practise}`} className="text-[13px] font-semibold text-brand hover:underline">{t('rw.practise')}</Link>}
                  </li>
                ))}
              </ul>
            </Card>
          )}
          <Card className="p-5">
            <h2 className="text-[17px] font-bold text-ink">{t('rw.badges', { n: r.badges.filter((b) => b.earned).length, max: r.badges.length })}</h2>
            <div className="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
              {r.badges.map((b) => <BadgeTile key={b.id} id={b.id} earned={b.earned} />)}
            </div>
          </Card>
          <League eid={eid} />
          <p className="text-center text-[13px] text-muted">{t('rw.fair')}</p>
        </>
      )}
    </div>
  );
}

interface LeagueData {
  joined: boolean; rows: { rank: number; you: boolean; xp: number; name: string | null }[]; resets: string;
  /** W6.3 */
  improved?: { name: string | null; you: boolean; gain: number } | null;
  rush?: { rank: number; best: number; you: boolean; name: string | null }[];
}

/** The class league (W3.5): your class only, this week's XP, names only for those who joined. */
function League({ eid }: { eid: string }) {
  const { t, locale } = useI18n();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['learn-league', eid], queryFn: () => api<{ data: LeagueData }>(`/learn/enrolments/${eid}/league`) });
  const join = useMutation({
    mutationFn: (on: boolean) => api('/learn/me/league', { method: 'PUT', body: { on } }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['learn-league', eid] }),
  });
  const d = q.data?.data;
  if (!d) return null;
  const resets = new Date(d.resets).toLocaleDateString(intlLocale(locale), { weekday: 'long', day: 'numeric', month: 'long' });
  return (
    <Card className="p-5">
      <div className="flex flex-wrap items-center gap-2">
        <h2 className="flex flex-1 items-center gap-2 text-[17px] font-bold text-ink"><Users className="size-5 text-brand" />{t('rw.league')}</h2>
        <Button size="sm" variant={d.joined ? 'ghost' : 'primary'} loading={join.isPending} onClick={() => join.mutate(!d.joined)}>{t(d.joined ? 'rw.leagueLeave' : 'rw.leagueJoin')}</Button>
      </div>
      <p className="mt-1 text-[13px] text-muted">{t(d.joined ? 'rw.leagueIn' : 'rw.leagueLead')} {t('rw.leagueResets', { date: resets })}</p>
      <ol className="mt-3 divide-y divide-line rounded-xl border border-line">
        {d.rows.map((r) => (
          <li key={`${r.rank}-${r.you}`} className={cx('flex items-center gap-3 px-4 py-2.5 text-[14px]', r.you && 'bg-brand/5 font-semibold')}>
            <span className="w-7 text-center font-bold text-muted">{r.rank <= 3 ? <Medal aria-hidden className={cx('mx-auto size-5', ['text-[#F5B301]', 'text-[#9CA3AF]', 'text-[#B45309]'][r.rank - 1])} /> : r.rank}</span>
            <span className="flex-1 text-ink">{r.you ? t('rw.leagueYou') : r.name}</span>
            <span className="tabular-nums text-ink">{t('rw.xpWeek', { n: r.xp })}</span>
          </li>
        ))}
      </ol>
      {d.improved && (
        <p className="mt-3 flex items-center gap-2 rounded-xl bg-[#E6F4F0] px-3 py-2 text-[14px] text-[#0E7C66]">
          <TrendingUp aria-hidden className="size-5" />
          <span>{t('rw.improved', { name: d.improved.you ? t('rw.leagueYou') : d.improved.name ?? '', gain: d.improved.gain })}</span>
        </p>
      )}
      {d.rush && d.rush.length > 0 && (
        <div className="mt-3">
          <p className="flex items-center gap-1.5 text-[13px] font-bold text-ink"><Flame aria-hidden className="size-4 text-[#F97316]" />{t('rw.rushTop')}</p>
          <ol className="mt-1 space-y-0.5 text-[14px]">
            {d.rush.map((r) => <li key={r.rank} className={cx('flex justify-between', r.you && 'font-semibold')}><span>{r.rank}. {r.you ? t('rw.leagueYou') : r.name}</span><span className="tabular-nums">{r.best}</span></li>)}
          </ol>
        </div>
      )}
    </Card>
  );
}

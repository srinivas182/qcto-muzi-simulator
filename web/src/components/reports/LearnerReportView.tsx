import { Link } from 'react-router';
import { CalendarCheck, CircleCheck, CircleDashed, FileDown, Flame, Gamepad2, GraduationCap, Briefcase, BookOpen, Star } from 'lucide-react';
import type { LearnerReport, SkillStatus } from '@simuwork/core';
import { BadgeTile, LevelRing, Stars } from '../rewards/Rewards';
import { Badge, Card, cx } from '../ui';
import { API_BASE } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

const VALUE: Record<SkillStatus, number> = { strong: 1, growing: 0.66, weak: 0.33, untried: 0.08 };
const COLOUR: Record<SkillStatus, string> = { strong: '#16A34A', growing: '#F59E0B', weak: '#DC2626', untried: '#9CA3AF' };

/** A skills radar: one spoke per outcome, further out = stronger. Labels are the outcome codes; the list below has the words. */
function Radar({ items }: { items: LearnerReport['strengths'] }) {
  const { t } = useI18n();
  const n = items.length;
  if (n < 3) return null;
  const R = 110;
  const at = (i: number, r: number) => { const a = (2 * Math.PI * i) / n - Math.PI / 2; return [130 + r * Math.cos(a), 130 + r * Math.sin(a)] as const; };
  const shape = items.map((s, i) => at(i, R * VALUE[s.status]).join(',')).join(' ');
  return (
    <svg viewBox="0 0 260 260" className="mx-auto w-full max-w-[300px]" role="img" aria-label={t('rep.radar')}>
      {[0.33, 0.66, 1].map((k) => <polygon key={k} points={items.map((_, i) => at(i, R * k).join(',')).join(' ')} fill="none" stroke="var(--sw-line)" strokeWidth={1} />)}
      {items.map((_, i) => { const [x, y] = at(i, R); return <line key={i} x1={130} y1={130} x2={x} y2={y} stroke="var(--sw-line)" strokeWidth={1} />; })}
      <polygon points={shape} fill="var(--brand-primary)" fillOpacity={0.22} stroke="var(--brand-primary)" strokeWidth={2} />
      {items.map((s, i) => { const [x, y] = at(i, R * VALUE[s.status]); return <circle key={s.outcome} cx={x} cy={y} r={4} fill={COLOUR[s.status]} />; })}
      {n <= 14 && items.map((s, i) => { const [x, y] = at(i, R + 14); return <text key={s.outcome} x={x} y={y} fontSize={9} textAnchor="middle" dominantBaseline="middle" fill="var(--sw-muted)">{s.outcome.replace(/^[A-Z]+-/, '')}</text>; })}
    </svg>
  );
}

/**
 * One learner on one page (Sprint 9.2): the learner sees it as "My report" (a player profile with the next
 * quest); staff, moderators and verifiers see the same facts.
 */
export function LearnerReportView({ r, eid, mode }: { r: LearnerReport; eid: string; mode: 'learner' | 'staff' }) {
  const { t } = useI18n();
  const learner = mode === 'learner';
  const order: Record<SkillStatus, number> = { weak: 0, growing: 1, untried: 2, strong: 3 };
  const comp = (['knowledge', 'practical', 'workplace'] as const);
  return (
    <div className="space-y-4">
      <div className="relative overflow-hidden rounded-2xl bg-nav p-6 text-white">
        <div aria-hidden className="absolute -right-10 -top-10 size-48 rounded-full bg-brand opacity-40 blur-[60px]" />
        <div className="relative flex flex-wrap items-center gap-5">
          <LevelRing xp={r.rewards.xp} level={r.rewards.level} size={84} />
          <div className="min-w-0 flex-1">
            <p className="text-[12px] font-semibold uppercase tracking-wide text-white/70">{r.learner.programme} · {r.learner.cohort}</p>
            <p className="text-[24px] font-extrabold">{r.learner.name}</p>
            <p className="flex flex-wrap items-center gap-x-4 gap-y-1 text-[14px] text-white/85">
              <span>{t('rw.levelN', { n: r.rewards.level.number })} · {t(`rw.level.${r.rewards.level.id}`)}</span>
              <span className="inline-flex items-center gap-1"><Star className="size-4 fill-[#F5B301] text-[#F5B301]" />{t('rw.starsCount', { n: r.rewards.stars.earned, max: r.rewards.stars.max })}</span>
              <span className="inline-flex items-center gap-1"><Flame className="size-4 fill-[#FF7A1A] text-[#FF7A1A]" />{t('rw.streak', { n: r.rewards.streak.days })}</span>
            </p>
          </div>
          <a href={`${API_BASE}/enrolments/${eid}/report.pdf`} className="inline-flex h-10 items-center gap-2 rounded-xl bg-white/10 px-4 text-[14px] font-semibold text-white hover:bg-white/20"><FileDown className="size-4" />{t('rep.pdf')}</a>
        </div>
      </div>

      {r.next && (
        <Card className="flex flex-wrap items-center gap-4 border-brand/40 bg-brand-soft p-5">
          <span className="grid size-12 place-items-center rounded-2xl bg-brand text-white"><Gamepad2 className="size-6" /></span>
          <div className="min-w-0 flex-1">
            <p className="text-[12px] font-bold uppercase tracking-wide text-brand">{t(learner ? 'rep.quest' : 'rep.questStaff')}</p>
            <p className="font-semibold text-ink">{r.next.title}</p>
            <p className="text-[13px] text-muted">{t('rep.questWhy', { outcome: r.next.text })}</p>
          </div>
          {learner && <Link to={`/learn/enrolments/${eid}/simulators/${r.next.activity_id}`} className="inline-flex h-11 items-center rounded-xl bg-brand px-5 text-[15px] font-bold text-white hover:opacity-90">{t('rep.play')}</Link>}
        </Card>
      )}

      <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        {([
          [GraduationCap, 'rep.progress', `${r.learner.progress}%`, false],
          [CalendarCheck, 'rep.attendance', r.attendance.rate === null ? '–' : `${r.attendance.rate}%`, r.attendance.at_risk],
          [BookOpen, 'rep.lessons', `${r.lessons.done}/${r.lessons.of}`, false],
          [Briefcase, 'rep.workplace', r.workplace.min_days ? `${r.workplace.confirmed_days}/${r.workplace.min_days}` : String(r.workplace.confirmed_days), false],
        ] as const).map(([Icon, k, v, warn]) => (
          <Card key={k} className={cx('p-4', warn && 'border-[#F5A3A3] bg-[#FDECEC]')}><Icon className="size-5 text-brand" /><p className="mt-1 text-[22px] font-bold tabular-nums text-ink">{v}</p><p className="text-[12px] text-muted">{t(k)}</p></Card>
        ))}
      </div>

      {r.strengths.length > 0 && (
        <Card className="grid gap-4 p-5 md:grid-cols-[300px_1fr]">
          <div><h2 className="text-[17px] font-bold text-ink">{t('rep.skills')}</h2><Radar items={r.strengths} /></div>
          <ul className="divide-y divide-line self-start">
            {[...r.strengths].sort((a, b) => order[a.status] - order[b.status]).map((o) => (
              <li key={o.outcome} className="flex items-center gap-3 py-2">
                <span className="size-2.5 shrink-0 rounded-full" style={{ background: COLOUR[o.status] }} aria-hidden />
                <span className="min-w-0 flex-1 text-[14px] text-ink"><span className="font-mono text-[12px] text-muted">{o.outcome}</span> {o.text}</span>
                <span className="text-[12px] font-semibold text-muted">{t(`rw.st.${o.status}`)}</span>
                {learner && o.status !== 'strong' && o.practise && <Link to={`/learn/enrolments/${eid}/simulators/${o.practise}`} className="text-[13px] font-semibold text-brand hover:underline">{t('rw.practise')}</Link>}
              </li>
            ))}
          </ul>
        </Card>
      )}

      <Card className="p-5">
        <h2 className="text-[17px] font-bold text-ink">{t('rep.simulators')}</h2>
        <ul className="mt-2 divide-y divide-line">
          {r.simulators.map((s) => (
            <li key={s.id} className="flex items-center gap-3 py-2.5">
              <span className="min-w-0 flex-1"><span className="block font-semibold text-ink">{s.title}</span><span className="text-[12px] text-muted">{s.code} · {t('rep.runs', { n: s.runs })}</span></span>
              <span className="text-[14px] font-semibold tabular-nums text-ink">{s.runs ? `${s.best}%` : '–'}</span>
              <Stars n={s.stars} size="sm" />
            </li>
          ))}
        </ul>
      </Card>

      <Card className="p-5">
        <h2 className="text-[17px] font-bold text-ink">{t('rep.readiness')}</h2>
        <ol className="mt-3 grid gap-2 sm:grid-cols-4">
          {comp.map((c) => {
            const d = r.readiness.components[c];
            return (
              <li key={c} className={cx('rounded-xl border p-3', d?.done ? 'border-[#86D5A8] bg-[#E6F6F1]' : 'border-line')}>
                {d?.done ? <CircleCheck className="size-5 text-[#0B7A5C]" /> : <CircleDashed className="size-5 text-muted" />}
                <p className="mt-1 font-semibold text-ink">{t(`rep.comp.${c}`)}</p>
                <p className="text-[12px] text-muted">{t('rep.tasksDone', { n: d?.competent ?? 0, of: d?.tasks ?? 0 })}</p>
              </li>
            );
          })}
          <li className={cx('rounded-xl border p-3', r.readiness.sor ? 'border-[#86D5A8] bg-[#E6F6F1]' : 'border-line')}>
            {r.readiness.sor ? <CircleCheck className="size-5 text-[#0B7A5C]" /> : <CircleDashed className="size-5 text-muted" />}
            <p className="mt-1 font-semibold text-ink">{t('rep.sor')}</p>
            <p className="text-[12px] text-muted">{r.readiness.sor ? r.readiness.sor.number : t(r.readiness.sor_ready ? 'rep.sorReady' : 'rep.notYet')}</p>
          </li>
        </ol>
        <ul className="mt-4 divide-y divide-line">
          {r.tasks.map((x) => (
            <li key={x.id} className="flex items-center gap-3 py-2 text-[14px]">
              <span className="font-mono text-[12px] text-muted">{x.code}</span>
              <span className="min-w-0 flex-1 text-ink">{x.title}</span>
              {x.result === 'competent' ? <Badge tone="success">{t('rep.competent')}</Badge> : x.result === 'not_yet' ? <Badge tone="warning">{t('rep.notYetCompetent')}</Badge> : <Badge>{t('rep.notAssessed')}</Badge>}
            </li>
          ))}
        </ul>
      </Card>

      {r.rewards.badges.length > 0 && (
        <Card className="p-5">
          <h2 className="text-[17px] font-bold text-ink">{t('rep.badges')}</h2>
          <div className="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">{r.rewards.badges.map((b) => <BadgeTile key={b.id} id={b.id} earned />)}</div>
        </Card>
      )}
    </div>
  );
}

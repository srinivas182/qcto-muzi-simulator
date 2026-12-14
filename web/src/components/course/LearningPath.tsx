import { useState } from 'react';
import { Link } from 'react-router';
import { BookOpen, Box, Check, ChevronDown, ClipboardCheck, Play, RotateCcw, Sparkles, Timer } from 'lucide-react';
import type { LearnActivity, LearnPath, PathMock, PathNext, PathRecap, PathUnit } from '@simuwork/core';
import { Badge, cx } from '../ui';
import { useI18n } from '../../lib/i18n';

const href = (eid: string, a: { kind: string; id: string }) => `/learn/enrolments/${eid}/${a.kind === 'lesson' ? 'lessons' : 'simulators'}/${a.id}`;
const practiceHref = (eid: string, kind: 'practice' | 'recap' | 'mock', n: number) => `/learn/enrolments/${eid}/practice/${kind}/${n}`;

/** Where the "Up next" button goes. */
function nextHref(eid: string, n: PathNext): string {
  if (n.kind === 'practice') return practiceHref(eid, 'practice', n.unit);
  if (n.kind === 'recap') return practiceHref(eid, 'recap', n.checkpoint);
  if (n.kind === 'mock') return practiceHref(eid, 'mock', 1);
  return href(eid, n);
}

/** A small progress ring around the unit number. */
function Ring({ percent, done, n, current }: { percent: number; done: boolean; n: number; current: boolean }) {
  const r = 20;
  const c = 2 * Math.PI * r;
  return (
    <span className="relative grid size-12 shrink-0 place-items-center">
      <svg viewBox="0 0 48 48" className="absolute inset-0 -rotate-90" aria-hidden="true">
        <circle cx="24" cy="24" r={r} fill="none" strokeWidth="4" className="stroke-line" />
        <circle cx="24" cy="24" r={r} fill="none" strokeWidth="4" strokeLinecap="round" className={done ? 'stroke-[#1E7A46]' : 'stroke-brand'} strokeDasharray={c} strokeDashoffset={c * (1 - percent / 100)} />
      </svg>
      <span className={cx('grid size-9 place-items-center rounded-full text-[14px] font-bold', done ? 'bg-[#1E7A46] text-white' : current ? 'bg-brand text-white' : 'bg-surface-2 text-ink')}>
        {done ? <Check className="size-5" /> : n || '+'}
      </span>
    </span>
  );
}

function StepRow({ eid, a }: { eid: string; a: LearnActivity }) {
  const { t } = useI18n();
  const Icon = a.kind === 'lesson' ? BookOpen : Box;
  return (
    <li>
      <Link to={href(eid, a)} className="flex items-center gap-3 rounded-xl px-2 py-2 hover:bg-surface-2">
        <span className={cx('grid size-8 shrink-0 place-items-center rounded-lg', a.status === 'done' ? 'bg-[#E6F4EC] text-[#1E7A46]' : 'bg-brand-soft text-brand')}>
          {a.status === 'done' ? <Check className="size-4" /> : <Icon className="size-4" />}
        </span>
        <span className="min-w-0 flex-1">
          <span className="block truncate text-[14px] font-semibold text-ink">{a.title}</span>
          <span className="block text-[12px] text-muted">{t('lp.minutes', { n: a.minutes })}{a.required ? '' : ` · ${t('lp.optional')}`}{a.best_score !== null ? ` · ${t('lp.best', { n: a.best_score })}` : ''}</span>
        </span>
        <span className="text-[12px] font-semibold text-muted">{t(`lp.status.${a.status}`)}</span>
      </Link>
    </li>
  );
}

function UnitStop({ eid, u, current, open, onToggle }: { eid: string; u: PathUnit; current: boolean; open: boolean; onToggle: () => void }) {
  const { t } = useI18n();
  const title = u.number === 0 ? t('pth.more') : u.title ?? t('pth.unit', { n: u.number });
  return (
    <li className={cx('rounded-2xl border bg-surface transition', current ? 'border-brand shadow-[0_0_0_3px_var(--color-brand-soft)]' : 'border-line')}>
      <button type="button" onClick={onToggle} aria-expanded={open} className="flex w-full items-center gap-3 p-3.5 text-left">
        <Ring percent={u.percent} done={u.done} n={u.number} current={current} />
        <span className="min-w-0 flex-1">
          {u.number > 0 && <span className="block text-[12px] font-semibold text-muted">{t('pth.unit', { n: u.number })}{u.credits ? ` · ${u.credits} cr` : ''}</span>}
          <span className="block text-[15px] font-semibold leading-snug text-ink">{title}</span>
          <span className="block text-[12px] text-muted">{u.done ? t('pth.done') : `${u.percent}% · ${t('pth.minutes', { n: u.minutes })}`}</span>
        </span>
        <ChevronDown className={cx('size-5 shrink-0 text-muted transition', open && 'rotate-180')} />
      </button>
      {open && (
        <div className="grid gap-3 border-t border-line px-3.5 pb-3.5 pt-3">
          {u.lessons.length > 0 && (
            <section><h4 className="mb-1 px-2 text-[12px] font-bold text-muted">1 · {t('pth.watch')}</h4><ul>{u.lessons.map((a) => <StepRow key={a.id} eid={eid} a={a} />)}</ul></section>
          )}
          {u.simulators.length > 0 && (
            <section><h4 className="mb-1 px-2 text-[12px] font-bold text-muted">2 · {t('pth.practise')}</h4><ul>{u.simulators.map((a) => <StepRow key={a.id} eid={eid} a={a} />)}</ul></section>
          )}
          {u.check && (
            <section>
              <h4 className="mb-1 px-2 text-[12px] font-bold text-muted">3 · {t('pth.check')}</h4>
              <Link to={practiceHref(eid, 'practice', u.number)} className="flex items-center gap-3 rounded-xl px-2 py-2 hover:bg-surface-2">
                <span className={cx('grid size-8 shrink-0 place-items-center rounded-lg', u.check.done ? 'bg-[#E6F4EC] text-[#1E7A46]' : 'bg-brand-soft text-brand')}>
                  {u.check.done ? <Check className="size-4" /> : <ClipboardCheck className="size-4" />}
                </span>
                <span className="min-w-0 flex-1">
                  <span className="block text-[14px] font-semibold text-ink">{t('pth.checkTitle', { n: u.check.questions })}</span>
                  <span className="block text-[12px] text-muted">{u.check.best === null ? t('pth.notYet') : t('pth.best', { n: u.check.best })}</span>
                </span>
              </Link>
            </section>
          )}
        </div>
      )}
    </li>
  );
}

/** P3-3: the mock summative, the last stop: questions from every unit, timed like the real one. */
function MockStop({ eid, m }: { eid: string; m: PathMock }) {
  const { t } = useI18n();
  return (
    <li>
      <Link to={practiceHref(eid, 'mock', 1)} className={cx('flex items-center gap-3 rounded-2xl border-[1.5px] p-3.5', m.done ? 'border-[#1E7A46]/40 bg-[#E6F4EC]/40' : 'border-nav bg-surface')}>
        <span className={cx('grid size-12 shrink-0 place-items-center rounded-full text-white', m.done ? 'bg-[#1E7A46]' : 'bg-nav')}>{m.done ? <Check className="size-5" /> : <Timer className="size-5" />}</span>
        <span className="min-w-0 flex-1">
          <span className="block text-[15px] font-semibold text-ink">{t('pth.mock')}</span>
          <span className="block text-[12px] text-muted">{t('pth.mockLead', { n: m.questions, minutes: m.minutes })}</span>
        </span>
        {m.best !== null && <Badge tone={m.done ? 'success' : 'warning'}>{t('pth.best', { n: m.best })}</Badge>}
      </Link>
    </li>
  );
}

function RecapStop({ eid, r }: { eid: string; r: PathRecap }) {
  const { t } = useI18n();
  return (
    <li>
      <Link to={practiceHref(eid, 'recap', r.number)} className={cx('flex items-center gap-3 rounded-2xl border-[1.5px] border-dashed p-3.5', r.done ? 'border-[#1E7A46]/40 bg-[#E6F4EC]/40' : 'border-[#C9A24B] bg-[#FFF8E6] dark:bg-[#C9A24B]/10')}>
        <span className={cx('grid size-12 shrink-0 place-items-center rounded-full', r.done ? 'bg-[#1E7A46] text-white' : 'bg-[#C9A24B] text-white')}>{r.done ? <Check className="size-5" /> : <RotateCcw className="size-5" />}</span>
        <span className="min-w-0 flex-1">
          <span className="block text-[15px] font-semibold text-ink">{t('pth.recap', { n: r.number })}</span>
          <span className="block text-[12px] text-muted">{t('pth.recapLead', { units: r.covers.join(', '), n: r.questions })}</span>
        </span>
        {r.best !== null && <Badge tone={r.done ? 'success' : 'warning'}>{t('pth.best', { n: r.best })}</Badge>}
      </Link>
    </li>
  );
}

/** J1: the programme as a path of units in the same rhythm (watch, practise, check), with recap checkpoints. */
export function LearningPathView({ eid, path }: { eid: string; path: LearnPath }) {
  const { t } = useI18n();
  const units = path.stops.filter((s): s is PathUnit => s.type === 'unit');
  const current = (units.find((s) => !s.done && s.number > 0) ?? units.find((s) => !s.done))?.number ?? null;
  const [open, setOpen] = useState<Set<number>>(() => new Set(current !== null ? [current] : []));
  const toggle = (n: number) => setOpen((s) => { const x = new Set(s); if (x.has(n)) x.delete(n); else x.add(n); return x; });
  const n = path.next;
  const nextTitle = !n ? null : n.kind === 'practice' ? t('pth.nextPractice', { n: n.unit }) : n.kind === 'recap' ? t('pth.nextRecap', { n: n.checkpoint }) : n.kind === 'mock' ? t('pth.mock') : n.title;
  return (
    <>
      {n ? (
        <Link to={nextHref(eid, n)} className="mt-4 flex items-center gap-4 rounded-2xl bg-nav p-4 text-white hover:brightness-110">
          <span className="grid size-12 shrink-0 place-items-center rounded-full bg-white/15"><Play className="size-6" /></span>
          <span className="min-w-0 flex-1">
            <span className="block text-[12px] font-semibold text-white/75">{t('pth.upNext')}</span>
            <span className="block text-[16px] font-bold leading-snug">{nextTitle}</span>
            <span className="block text-[12px] text-white/75">{t('pth.minutes', { n: n.minutes })}</span>
          </span>
          <span className="rounded-lg bg-white px-3 py-1.5 text-[13px] font-bold text-nav">{'started' in n && n.started ? t('pth.continue') : t('pth.start')}</span>
        </Link>
      ) : (
        <p className="mt-4 flex items-center gap-2 rounded-2xl bg-[#E6F4EC] p-4 text-[15px] font-semibold text-[#1E7A46]"><Sparkles className="size-5" />{t('pth.allDone')}</p>
      )}
      <ol className="mt-4 grid gap-2.5" aria-label={t('lp.title')}>
        {path.stops.map((s) => s.type === 'unit'
          ? <UnitStop key={`u${s.number}`} eid={eid} u={s} current={s.number === current} open={open.has(s.number)} onToggle={() => toggle(s.number)} />
          : s.type === 'mock' ? <MockStop key="mock" eid={eid} m={s} /> : <RecapStop key={`r${s.number}`} eid={eid} r={s} />)}
      </ol>
    </>
  );
}

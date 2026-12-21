import { useState } from 'react';
import { Link } from 'react-router';
import { CircleCheck, PlayCircle, TriangleAlert } from 'lucide-react';
import type { ScenarioContent } from '@simuwork/core';
import { Button, Card } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

type Row = { id: string; code: string; title: string; content: ScenarioContent; draft: ScenarioContent | null };
type Result = { id: string; code: string; title: string; which: 'live' | 'draft'; problems: { variant: string | null; step: string; problem: string }[] };

/**
 * Srini, 21 Dec 2026: "cross check all simulators … so the team can validate simulator by simulator". Plays every
 * simulator's guided path for every variant (live content and any draft) and lists each step a learner could not
 * do, with a link straight to that simulator in Scenario Studio.
 */
export function SimulatorCheck({ code }: { code: string }) {
  const { t } = useI18n();
  const [busy, setBusy] = useState(false);
  const [out, setOut] = useState<{ checked: number; bad: Result[] } | null>(null);
  const run = async () => {
    setBusy(true);
    try {
      const [{ auditScenario }, list] = await Promise.all([import('../../sim/audit'), api<{ data: Row[] }>(`/platform/programmes/${code}/simulator-check`)]);
      const bad: Result[] = [];
      for (const r of list.data) {
        for (const [which, c] of [['live', r.content], ['draft', r.draft]] as const) {
          if (!c || !Array.isArray((c as { steps?: unknown }).steps)) continue;
          let problems: Result['problems'];
          try { problems = auditScenario(c); } catch (e) { problems = [{ variant: null, step: '-', problem: `the simulator could not start (${(e as Error).message})` }]; }
          if (problems.length > 0) bad.push({ id: r.id, code: r.code, title: r.title, which, problems });
        }
      }
      setOut({ checked: list.data.length, bad });
    } finally { setBusy(false); }
  };
  return (
    <Card className="mb-4 p-5" role="region" aria-label={t('chk.title')}>
      <div className="flex flex-wrap items-start gap-3">
        <div className="min-w-0 flex-1">
          <h2 className="text-[15px] font-bold text-ink">{t('chk.title')}</h2>
          <p className="text-[13px] text-muted">{t('chk.lead')}</p>
        </div>
        <Button icon={<PlayCircle className="size-4" />} loading={busy} onClick={() => void run()}>{t('chk.run')}</Button>
      </div>
      {out && (out.bad.length === 0 ? (
        <p role="status" className="mt-3 flex items-center gap-2 rounded-xl bg-[#E8F7EF] px-3 py-2 text-[14px] font-semibold text-[#0E7C66]"><CircleCheck className="size-4" />{t('chk.allGood', { n: out.checked })}</p>
      ) : (
        <div role="status" className="mt-3 space-y-2">
          <p className="flex items-center gap-2 text-[14px] font-semibold text-[#B42318]"><TriangleAlert className="size-4" />{t('chk.someBad', { bad: out.bad.length, n: out.checked })}</p>
          <ul className="space-y-2">
            {out.bad.map((r) => (
              <li key={`${r.id}-${r.which}`} className="rounded-xl border border-line p-3">
                <Link to={`/hq/programmes/${code}/scenarios/${r.id}`} className="font-semibold text-brand hover:underline">{r.code} · {r.title}</Link>
                {r.which === 'draft' && <span className="ml-2 text-[12px] text-muted">{t('chk.draft')}</span>}
                <ul className="mt-1 space-y-0.5 text-[13px] text-ink">{r.problems.map((p, i) => <li key={i}>{t('chk.step', { step: p.step, variant: p.variant ?? '-' })}: {p.problem}</li>)}</ul>
              </li>
            ))}
          </ul>
        </div>
      ))}
    </Card>
  );
}

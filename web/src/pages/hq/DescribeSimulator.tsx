import { useState } from 'react';
import { useNavigate } from 'react-router';
import { useMutation, useQuery } from '@tanstack/react-query';
import { Lightbulb, Sparkles, Wand2 } from 'lucide-react';
import type { StudioScenarioDetail } from '@simuwork/core';
import { Button, Card, useToast } from '../../components/ui';
import { api, ApiError } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/** Ready-made use cases to show what a good description looks like (content, so kept in plain English). */
const EXAMPLES: Record<string, string[]> = {
  'technical-support': [
    'A bookkeeper in Durban says her laptop shows "No Internet" but her phone works on the same Wi-Fi. The learner finds that the laptop has a static IP, sets it back to automatic and confirms she can open the accounting site.',
    'A school office PC beeps three times and won’t start after a cleaner moved it. The learner works safely, reseats the RAM and tests the PC before handing it back.',
  ],
  'cellphone-repair': [
    'A taxi driver’s phone gets very hot while charging and the back is lifting. The learner stops charging, explains the swollen-battery risk to the customer and books a safe battery replacement without opening it at the counter.',
    'A customer brings a phone that fell in the sink an hour ago. The learner powers it off, removes the SIM and case, explains why rice doesn’t help, and opens a water-damage job card.',
  ],
  'laptop-pc-repair': ['A student’s laptop is very slow and the fan is loud. The learner checks the storage health, swaps the old hard drive for an SSD safely and tells the student how to back up next time.'],
  'business-process-outsourcing': ['An angry customer phones because her debit order went off twice. The learner greets her, verifies her identity before discussing the account, apologises, logs a refund request and gives a reference number.'],
  'cybersecurity-defender': ['An employee reports an email from "SARS" asking her to confirm her banking details. The learner checks the sender and link, reports the phishing email and warns the team.'],
};
const GENERIC = ['A new customer arrives with a common problem in this job. The learner works safely, finds the cause step by step, fixes it, and explains what they did in plain words.'];

type Programme = { code: string; title: string; count: number };

/**
 * W11: "Describe it, and AI drafts it." HQ picks a programme and describes a real job in a few sentences; the AI
 * chooses the workplace scene, steps, outcomes, skill family and difficulty, and saves a draft simulator. The studio
 * opens on it to preview, improve with feedback, have an expert review it, and publish. Nothing goes live by itself.
 */
export default function DescribeSimulator({ programmes }: { programmes: Programme[] }) {
  const { t } = useI18n();
  const toast = useToast();
  const navigate = useNavigate();
  const [code, setCode] = useState(programmes[0]?.code ?? '');
  const [text, setText] = useState('');
  const ai = useQuery({ queryKey: ['settings-ai-ready'], queryFn: () => api<{ data: { configured: boolean } }>('/platform/settings/ai').catch(() => ({ data: { configured: true } })), staleTime: 60_000 });
  const create = useMutation({
    mutationFn: () => api<{ data: StudioScenarioDetail }>(`/platform/programmes/${code}/simulators/describe`, { method: 'POST', body: { description: text.trim() } }),
    onSuccess: (r) => { toast(t('ss.ai.created')); navigate(`/hq/programmes/${code}/scenarios/${r.data.id}`); },
    onError: (e) => toast(e instanceof ApiError ? e.message : t('common.error'), 'error'),
  });
  const examples = EXAMPLES[code] ?? GENERIC;
  const off = ai.data?.data.configured === false;
  const current = programmes.find((p) => p.code === code);

  return (
    <Card className="relative mb-6 overflow-hidden p-0">
      <div aria-hidden className="pointer-events-none absolute -right-16 -top-20 size-56 rounded-full bg-brand opacity-15 blur-[70px]" />
      <div className="relative p-5 sm:p-6">
        <div className="flex items-start gap-3">
          <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-nav text-white"><Wand2 className="size-5" /></span>
          <div>
            <h2 className="text-[17px] font-bold text-ink">{t('ss.ai.newTitle')}</h2>
            <p className="mt-0.5 max-w-2xl text-[13px] text-muted">{t('ss.ai.newLead')}</p>
          </div>
        </div>
        <div className="mt-4 grid gap-3 md:grid-cols-[16rem_minmax(0,1fr)] md:gap-5">
          <label className="grid min-w-0 content-start gap-1 text-[13px] font-semibold text-ink">{t('ss.ai.programme')}
            <select value={code} onChange={(e) => setCode(e.target.value)} className="h-10 w-full min-w-0 truncate rounded-lg border-[1.5px] border-line bg-surface px-3 text-[14px] font-normal text-ink focus:border-brand focus:outline-none">
              {programmes.map((p) => <option key={p.code} value={p.code}>{p.title}</option>)}
            </select>
            {current && <span className="text-[12px] font-normal text-muted">{t('ss.ai.count', { n: current.count })}</span>}
          </label>
          <label className="grid min-w-0 gap-1 text-[13px] font-semibold text-ink">{t('ss.ai.describe')}
            <textarea rows={4} value={text} onChange={(e) => setText(e.target.value)} maxLength={1500} placeholder={t('ss.ai.placeholder')}
              className="w-full rounded-xl border-[1.5px] border-line bg-surface px-3 py-2 text-[14px] font-normal text-ink focus:border-brand focus:outline-none" />
          </label>
        </div>
        <div className="mt-3 md:pl-[17rem]">
          <p className="flex items-center gap-1.5 text-[12px] font-semibold text-muted"><Lightbulb className="size-3.5" />{t('ss.ai.examples')}</p>
          <div className="mt-1.5 flex flex-col gap-1.5">
            {examples.map((ex) => (
              <button key={ex} type="button" onClick={() => setText(ex)} className="rounded-lg border border-line px-3 py-2 text-left text-[13px] text-ink transition hover:border-brand/50 hover:bg-brand-soft">{ex}</button>
            ))}
          </div>
          <div className="mt-4 flex flex-wrap items-center gap-3">
            <Button icon={<Sparkles className="size-4" />} loading={create.isPending} disabled={off || text.trim().length < 20 || !code} onClick={() => create.mutate()}>
              {create.isPending ? t('ss.ai.creating') : t('ss.ai.create')}
            </Button>
            {off && <span className="text-[13px] text-muted">{t('ss.ai.off')}</span>}
          </div>
        </div>
      </div>
    </Card>
  );
}

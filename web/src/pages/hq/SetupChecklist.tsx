import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import { Bot, Box, Building2, CheckCircle2, ChevronRight, Globe, Mail, MicVocal, ShieldCheck, Video, type LucideIcon } from 'lucide-react';
import { Badge, Card, cx } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import type { MessageKey } from '@simuwork/core/locales/en';

type Step = { id: 'email' | 'ai' | 'academy' | 'website' | 'simulators' | 'review' | 'voices' | 'avatar'; done: boolean; to: string; required: boolean; count?: number; of?: number };

const ICONS: Record<Step['id'], LucideIcon> = { email: Mail, ai: Bot, academy: Building2, website: Globe, simulators: Box, review: ShieldCheck, voices: MicVocal, avatar: Video };
const TITLES: Record<Step['id'], [MessageKey, MessageKey]> = {
  email: ['hs.email', 'hs.emailBody'], ai: ['hs.ai', 'hs.aiBody'], academy: ['hs.academy', 'hs.academyBody'], website: ['hs.website', 'hs.websiteBody'],
  simulators: ['hs.simulators', 'hs.simulatorsBody'], review: ['hs.review', 'hs.reviewBody'], voices: ['hs.voices', 'hs.voicesBody'], avatar: ['hs.avatar', 'hs.avatarBody'],
};

/**
 * W11: HQ's set-up checklist. Each step says whether it is done, why it matters, and opens the page where it is done,
 * in the order a new HQ admin should work. The next step to do is highlighted.
 */
export default function SetupChecklist() {
  const { t } = useI18n();
  const q = useQuery({ queryKey: ['hq-setup'], queryFn: () => api<{ data: { steps: Step[]; done: number; total: number } }>('/platform/setup') });
  const d = q.data?.data;
  if (!d) return null;
  const next = d.steps.find((s) => !s.done && s.required) ?? d.steps.find((s) => !s.done);
  const pct = Math.round((d.done / d.total) * 100);

  return (
    <section className="mb-10" aria-labelledby="hq-setup">
      <div className="mb-3 flex flex-wrap items-end justify-between gap-2">
        <div>
          <h2 id="hq-setup" className="text-[17px] font-bold text-ink">{t('hs.title')}</h2>
          <p className="text-[13px] text-muted">{next ? t('hs.lead') : t('hs.allDone')}</p>
        </div>
        <div className="flex items-center gap-3">
          <span className="text-[13px] font-semibold text-ink">{t('hs.progress', { done: d.done, total: d.total })}</span>
          <span className="h-2 w-32 overflow-hidden rounded-full bg-surface-2" role="progressbar" aria-valuenow={pct} aria-valuemin={0} aria-valuemax={100}>
            <span className="block h-full rounded-full bg-brand transition-[width]" style={{ width: `${pct}%` }} />
          </span>
        </div>
      </div>
      <Card className="overflow-hidden p-0">
        <ol className="divide-y divide-line">
          {d.steps.map((s) => {
            const Icon = ICONS[s.id];
            const [title, body] = TITLES[s.id];
            const isNext = s.id === next?.id;
            return (
              <li key={s.id}>
                <Link to={s.to} className={cx('flex items-center gap-3 px-5 py-3.5 transition hover:bg-surface-2', isNext && 'bg-brand-soft/60')}>
                  <span className={cx('flex size-9 shrink-0 items-center justify-center rounded-xl', s.done ? 'bg-[#E6F6F1] text-[#0B7A5C] dark:bg-[#0B7A5C]/20 dark:text-[#5FD3B1]' : isNext ? 'bg-brand text-white' : 'bg-surface-2 text-muted')}>
                    {s.done ? <CheckCircle2 className="size-5" /> : <Icon className="size-4" />}
                  </span>
                  <span className="min-w-0 flex-1">
                    <span className={cx('block font-semibold', s.done ? 'text-muted line-through decoration-1' : 'text-ink')}>{t(title)}</span>
                    <span className="block text-[13px] text-muted">{t(body, { n: s.count ?? 0, of: s.of ?? 0 })}</span>
                  </span>
                  {!s.done && <Badge tone={s.required ? 'warning' : 'neutral'}>{t(s.required ? 'hs.required' : 'hs.optional')}</Badge>}
                  <ChevronRight className="size-4 shrink-0 text-muted" />
                </Link>
              </li>
            );
          })}
        </ol>
      </Card>
    </section>
  );
}

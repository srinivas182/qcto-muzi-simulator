import { useEffect } from 'react';
import { Hand } from 'lucide-react';
import { useI18n } from '../../lib/i18n';
import { HelpFlag } from './HelpFlag';

type Asking = { key: string; name: string; mark_id?: string | null; help?: { at: string; note: string | null } | null };

/**
 * HELP-2 (Varad, 28 Dec 2026): learners asking for help stand out at the top of Practical work and the register, and
 * the browser tab flashes so a facilitator on another tab notices. Each has its own Helped button.
 */
export function HelpBar({ session, learners, refresh }: { session: string; learners: Asking[]; refresh: unknown[] }) {
  const { t } = useI18n();
  const asking = learners.filter((l) => !!l.help);
  const n = asking.length;
  useEffect(() => {
    if (n === 0) return;
    const before = document.title;
    let on = false;
    const timer = window.setInterval(() => { on = !on; document.title = on ? `✋ ${t('atp.helpBar', { n })}` : before; }, 1200);
    return () => { window.clearInterval(timer); document.title = before; };
  }, [n, t]);
  if (n === 0) return null;
  return (
    <div role="alert" className="space-y-2 rounded-2xl border-2 border-[#F59E0B] bg-[#FFF7E6] p-4">
      <p className="flex items-center gap-2 text-[16px] font-bold text-[#8A5A00]"><Hand className="size-5 motion-safe:animate-pulse" aria-hidden />{t('atp.helpBar', { n })}</p>
      <ul className="space-y-1.5">
        {asking.map((l) => (
          <li key={l.key} className="flex flex-wrap items-center gap-2">
            <span className="text-[15px] font-semibold text-ink">{l.name}</span>
            <HelpFlag session={session} mark={l.mark_id} help={l.help!} refresh={refresh} />
          </li>
        ))}
      </ul>
    </div>
  );
}

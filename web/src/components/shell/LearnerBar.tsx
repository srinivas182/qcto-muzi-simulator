import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate } from 'react-router';
import { Bell, Flame } from 'lucide-react';
import type { LearnHomeData, LearnMessages } from '@simuwork/core';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';
import { Popover } from './Menus';
import { intlLocale } from '@simuwork/core';

/**
 * U5-1b (preview L1): the learner's top bar has the streak and a bell for facilitator messages.
 * The streak is the busiest programme's; opening the bell marks the messages read.
 */
export function LearnerBar() {
  return (
    <>
      <Streak />
      <MessagesBell />
    </>
  );
}

function Streak() {
  const { t } = useI18n();
  const home = useQuery({ queryKey: ['learn-home'], queryFn: () => api<{ data: LearnHomeData }>('/learn/home') });
  const days = Math.max(0, ...(home.data?.data.enrolments ?? []).map((e) => e.rewards?.streak.days ?? 0));
  if (days < 1) return null;
  return (
    <span className="mr-1 hidden items-center gap-1 rounded-full bg-[#FFF1DB] px-2.5 py-1 text-[12px] font-bold text-[#B45309] sm:inline-flex dark:bg-[#B45309]/20 dark:text-[#F5C26B]">
      <Flame className="size-3.5" aria-hidden />{t('lh4.streak', { n: days })}
    </span>
  );
}

/**
 * Varad, 31 Dec 2026: tapping a message opens the page it is about. Messages from a facilitator, and older ones
 * that do not say, open the course.
 */
export function messageLink(m: { kind?: string | null; enrolment_id: string }): string {
  const course = `/learn/enrolments/${m.enrolment_id}`;
  switch (m.kind) {
    case 'phone_approved': return '/learn/check-in';
    case 'practical_recorded': case 'practical_reply': return '/learn/practical';
    case 'workplace_placed': case 'workplace_queried': case 'workplace_part_confirmed': return `${course}/logbook`;
    case 'induction_ready': return `${course}/induction`;
    default: return course;
  }
}

export function useMessages() {
  return useQuery({ queryKey: ['learn-messages'], queryFn: async () => (await api<{ data: LearnMessages }>('/learn/messages')).data, staleTime: 60_000 });
}

function MessagesBell() {
  const { t, locale } = useI18n();
  const qc = useQueryClient();
  const box = useMessages();
  const go = useNavigate();
  const read = useMutation({ mutationFn: () => api('/learn/messages/read', { method: 'POST' }), onSuccess: () => void qc.invalidateQueries({ queryKey: ['learn-messages'] }) });
  const unread = box.data?.unread ?? 0;
  return (
    <Popover
      button={(open, toggle) => (
        <button
          onClick={() => { if (!open && unread > 0) read.mutate(); toggle(); }}
          aria-expanded={open}
          aria-haspopup="menu"
          aria-label={unread > 0 ? t('lh4.bellUnread', { n: unread }) : t('lh4.bell')}
          className="relative inline-flex size-9 items-center justify-center rounded-xl text-muted hover:bg-surface-2 hover:text-ink"
        >
          <Bell className="size-[18px]" aria-hidden />
          {unread > 0 && <span className="absolute right-1 top-1 grid min-w-4 place-items-center rounded-full bg-[#DC2626] px-1 text-[10px] font-bold leading-4 text-white">{unread}</span>}
        </button>
      )}
    >
      {(close) => (
        <div className="w-80 max-w-[85vw] p-1.5">
          <p className="px-1 pb-2 text-[13px] font-bold text-ink">{t('lh4.messages')}</p>
          {(box.data?.items ?? []).length === 0 ? <p className="px-1 pb-2 text-[13px] text-muted">{t('lh4.noMessages')}</p> : (
            <ul className="grid max-h-80 gap-1 overflow-y-auto">
              {box.data!.items.map((m) => (
                <li key={m.id}>
                  <button type="button" onClick={() => { close(); void go(messageLink(m)); }}
                    className={(m.read ? '' : 'bg-brand-soft/60 ') + 'w-full rounded-lg px-2 py-1.5 text-left hover:bg-surface-2 focus-visible:outline-2 focus-visible:outline-brand'}>
                    <span className="block text-[12px] text-muted">{m.from ?? t('lh4.facilitator')} · {m.programme} · {new Date(m.at).toLocaleDateString(intlLocale(locale), { day: 'numeric', month: 'short' })}</span>
                    <span className="block text-[14px] text-ink">{m.body}</span>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </Popover>
  );
}

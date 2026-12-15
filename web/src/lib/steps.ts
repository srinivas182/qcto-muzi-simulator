import { useQuery } from '@tanstack/react-query';
import { BookOpen, Briefcase, ClipboardCheck, Compass, Dumbbell } from 'lucide-react';
import { courseSteps, type LearnPath, type StepKind, type TopicStep } from '@simuwork/core';
import { api } from './api';
import { guided } from './guided';
import { useI18n } from './i18n';

/** U1-1: the icon and colour for each kind of step, the same in the outline and on the Next buttons. */
export const STEP_ICON: Record<StepKind, typeof BookOpen> = { lesson: BookOpen, guided: Compass, practice: Dumbbell, job: Briefcase, quiz: ClipboardCheck };
export const STEP_TONE: Record<StepKind, string> = {
  lesson: 'bg-[#E8F0FF] text-[#1D4ED8]', guided: 'bg-[#FFF2DB] text-[#9A5B00]', practice: 'bg-[#E6F7F1] text-[#0B7A5C]',
  job: 'bg-[#F3E8FF] text-[#7C3AED]', quiz: 'bg-[#FFE8EC] text-[#B42318]',
};

/** Where a step opens. Simulators carry ?run= (start that mode straight away) and ?step= (which step this is). */
export function stepHref(eid: string, s: TopicStep): string {
  if (s.kind === 'lesson') return `/learn/enrolments/${eid}/lessons/${s.activity}`;
  if (s.kind === 'quiz') return `/learn/enrolments/${eid}/practice/practice/${s.unit}`;
  return `/learn/enrolments/${eid}/simulators/${s.activity}?${s.locked ? '' : `run=${s.kind}&`}step=${encodeURIComponent(s.key)}`;
}

/** The learner's steps through the whole course, from the learning path (shared cache with the course player). */
export function useSteps(eid: string): TopicStep[] | null {
  const path = useQuery({ queryKey: ['learn-path', eid], queryFn: () => api<{ data: LearnPath }>(`/learn/enrolments/${eid}/path`) });
  const p = path.data?.data;
  return p ? courseSteps(eid, p, new Set(guided.watched(eid))) : null;
}

export function useStepLabel() {
  const { t } = useI18n();
  return (s: TopicStep) => (s.kind === 'quiz' ? t('cp.step.quiz') : `${t(`cp.step.${s.kind}`)}: ${s.title}`);
}


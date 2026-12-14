import AsyncStorage from '@react-native-async-storage/async-storage';
import NetInfo from '@react-native-community/netinfo';
import type { PracticeQuestion } from '@simuwork/core';
import { api, ApiError } from './api';

/**
 * J2: practice tests and recaps taken with no signal. The phone marks them straight away (the answers are in the
 * offline pack), keeps them, and sends them with the moment they were taken once it is online, so they count on
 * the learning path. Tests older than two weeks are dropped (the server would refuse them).
 */
export interface QueuedRun { eid: string; kind: 'practice' | 'recap' | 'mock'; n: number; answers: { key: string; choice: number }[]; done_at: string }
const KEY = 'sw.practice.queue';
const MAX_AGE = 14 * 24 * 3600_000;

const load = async (): Promise<QueuedRun[]> => { try { return JSON.parse((await AsyncStorage.getItem(KEY)) ?? '[]') as QueuedRun[]; } catch { return []; } };

export async function queueRun(run: QueuedRun): Promise<void> {
  await AsyncStorage.setItem(KEY, JSON.stringify([...(await load()), run]));
}

/** Marks a test on the phone, like the server does. */
export function markLocally(questions: PracticeQuestion[], chosen: Record<string, number>): { score: number; correct: number; total: number } {
  const asked = questions.filter((q) => q.key in chosen);
  const correct = asked.filter((q) => chosen[q.key] === q.answer).length;
  const total = Math.max(1, asked.length);
  return { score: Math.round((correct * 100) / total), correct, total: asked.length };
}

let flushing: Promise<number> | null = null;

/** Sends what waits; returns how many were sent. Keeps a run when the phone is offline, drops it when refused. */
export function syncPractice(): Promise<number> {
  flushing ??= (async () => {
    const waiting = await load();
    const keep: QueuedRun[] = [];
    let sent = 0;
    for (const r of waiting) {
      if (Date.now() - Date.parse(r.done_at) > MAX_AGE) continue;
      try {
        await api(`/learn/enrolments/${r.eid}/practice/${r.kind}/${r.n}`, { method: 'POST', body: { answers: r.answers, done_at: r.done_at } });
        sent++;
      } catch (e) {
        if (e instanceof ApiError && e.status === 0) keep.push(r); // still offline: try again later
      }
    }
    await AsyncStorage.setItem(KEY, JSON.stringify(keep));
    return sent;
  })().finally(() => { flushing = null; });
  return flushing;
}

NetInfo.addEventListener((s) => { if (s.isConnected) void syncPractice(); });

/**
 * P2c: code that runs on our server (C++). The page that shows the simulator says where to send it (the learner's
 * enrolment, the gallery, or HQ's draft), and the server runs the job's own checks.
 */
import { createContext } from 'react';
import type { ScenarioContent } from '@simuwork/core';
import type { RunResult } from '../desk/code';

/** Which checks to run: the visible ones, all of them (submit), or the preview's call; `set` is a new-data set. */
export type Which = 'visible' | 'all' | 'preview';
/** `job`: an AI practice job made from this one (P2d), run with its own checks. */
export type ServerRun = (code: string, which: Which, set: number, job?: string) => Promise<RunResult>;

export const ServerRunContext = createContext<ServerRun | null>(null);

/** A run that could not reach the runner, as a result the workbench can show. */
export const runFailed = (message: string): RunResult => ({ results: [], logs: [], error: message, timedOut: false });

/** Runs on the server through an endpoint that knows the job (the learner's enrolment, or the gallery). */
export function serverRunVia(path: string, api: <T>(path: string, init: { method: 'POST'; body: unknown }) => Promise<T>): ServerRun {
  return async (code, which, set, job) => {
    try {
      return (await api<{ data: RunResult }>(path, { method: 'POST', body: { code, which, set, ...(job ? { job } : {}) } })).data;
    } catch (e) {
      return runFailed(e instanceof Error ? e.message : String(e));
    }
  };
}

/**
 * P2c-2: the learner's final code, kept by the page so a real-job attempt carries it to the server, which re-runs
 * it before the attempt counts.
 */
export const FinalCodeContext = createContext<{ current: string | null } | null>(null);

/** P2d: a coding practice job made by AI and proven by our code runner. Practice only. */
export interface AiJob { id: string; targets: string[]; content: ScenarioContent }

/** Asks for an AI practice job aimed at these mistake tags, not one of the `seen` ids. */
export type AiJobMaker = (tags: string[], seen: string[]) => Promise<AiJob>;

export const AiJobContext = createContext<AiJobMaker | null>(null);

/** P2d-2: mistake tags to aim an AI job at straight away (from "Practise my weak spots"). */
export const AiAutoContext = createContext<string[] | null>(null);

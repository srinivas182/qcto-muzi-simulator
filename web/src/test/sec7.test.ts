import { afterEach, describe, expect, it, vi } from 'vitest';
import { downloadFile, setConfirmer } from '../lib/api';

describe('SEC-7 bulk exports ask "Confirm it\'s you" first', () => {
  afterEach(() => { setConfirmer(null); vi.unstubAllGlobals(); });

  it('asks, then downloads by itself', async () => {
    const calls: string[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      calls.push(url);
      return calls.length === 1
        ? new Response(JSON.stringify({ code: 'confirm_needed', methods: ['password'] }), { status: 428, headers: { 'Content-Type': 'application/json' } })
        : new Response('name,mark\n', { status: 200 });
    }));
    const asked: string[][] = [];
    setConfirmer(async (methods) => { asked.push(methods); return true; });
    const created = vi.fn(() => 'blob:x');
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: created, revokeObjectURL: vi.fn() }));
    await downloadFile('/applications.csv', 'applications.csv');
    expect(asked).toEqual([['password']]);
    expect(calls).toHaveLength(2);
    expect(created).toHaveBeenCalledTimes(1);
  });

  it('does not download when the person cancels', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ code: 'confirm_needed', methods: ['password'] }), { status: 428 })));
    setConfirmer(async () => false);
    await expect(downloadFile('/applications.csv', 'a.csv')).rejects.toThrow('Download failed (428)');
  });
});

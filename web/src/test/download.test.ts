import { afterEach, describe, expect, it, vi } from 'vitest';
import { downloadWhenReady } from '../lib/download';

afterEach(() => vi.unstubAllGlobals());

describe('downloads built in the background', () => {
  it('polls the export until the ZIP is ready, then saves it', async () => {
    const replies = [
      new Response(JSON.stringify({ data: { export_id: 'x1', status: 'building' } }), { status: 202 }),
      new Response(JSON.stringify({ data: { export_id: 'x1', status: 'building' } }), { status: 202 }),
      new Response('ZIP', { status: 200, headers: { 'Content-Disposition': 'attachment; filename="poe-pilot.zip"' } }),
    ];
    const fetchMock = vi.fn(async (_url: string) => replies.shift()!);
    vi.stubGlobal('fetch', fetchMock);
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: () => 'blob:1', revokeObjectURL: () => undefined }));
    const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined);
    const waiting = vi.fn();
    await downloadWhenReady('/cohorts/c1/portfolio', waiting, async () => undefined);
    expect(waiting).toHaveBeenCalledOnce();
    expect(fetchMock.mock.calls.map(([u]) => String(u))).toEqual(['/api/v1/cohorts/c1/portfolio', '/api/v1/exports/x1', '/api/v1/exports/x1']);
    expect(click).toHaveBeenCalledOnce();
  });
});

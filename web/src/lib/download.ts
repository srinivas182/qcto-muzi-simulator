import { API_BASE } from './api';

/**
 * Download a file the server may build in the background (Sprint 5.6): a 200 is the file; a 202 gives an export
 * id to poll until the file is ready. Calls onWaiting while it waits.
 */
export async function downloadWhenReady(path: string, onWaiting: () => void, wait = (ms: number) => new Promise((r) => setTimeout(r, ms))): Promise<void> {
  const get = (p: string) => fetch(API_BASE + p, { credentials: 'same-origin', headers: { Accept: 'application/json, application/zip', 'X-Requested-With': 'XMLHttpRequest', 'X-Client': 'web' } });
  let res = await get(path);
  if (res.status === 202) {
    onWaiting();
    const { data } = (await res.json()) as { data: { export_id: string } };
    for (let i = 0; i < 200; i++) {
      await wait(3000);
      res = await get(`/exports/${data.export_id}`);
      if (res.status !== 202) break;
    }
  }
  if (!res.ok) throw new Error(`download-failed-${res.status}`);
  const name = /filename="?([^";]+)"?/.exec(res.headers.get('Content-Disposition') ?? '')?.[1] ?? 'export.zip';
  const url = URL.createObjectURL(await res.blob());
  const a = Object.assign(document.createElement('a'), { href: url, download: name });
  document.body.append(a);
  a.click();
  a.remove();
  URL.revokeObjectURL(url);
}

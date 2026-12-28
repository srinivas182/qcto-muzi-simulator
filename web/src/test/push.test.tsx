import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { NotifyCard } from '../components/learn/NotifyCard';
import { Providers, createQueryClient } from '../app/Providers';

/** A browser that can do web push, with nothing subscribed yet. */
function pushBrowser(permission: NotificationPermission = 'default', answer: NotificationPermission = 'granted') {
  let sub: { endpoint: string; toJSON: () => unknown; unsubscribe: () => Promise<boolean> } | null = null;
  const pushManager = {
    getSubscription: vi.fn(async () => sub),
    subscribe: vi.fn(async () => {
      sub = { endpoint: 'https://fcm.googleapis.com/fcm/send/abc', toJSON: () => ({ endpoint: 'https://fcm.googleapis.com/fcm/send/abc', keys: { p256dh: 'BPk', auth: 'au' } }), unsubscribe: vi.fn(async () => { sub = null; return true; }) };
      return sub;
    }),
  };
  const reg = { pushManager };
  vi.stubGlobal('PushManager', function PushManager() {});
  vi.stubGlobal('Notification', Object.assign(function Notification() {}, { permission, requestPermission: vi.fn(async () => answer) }));
  Object.defineProperty(navigator, 'serviceWorker', { configurable: true, value: { getRegistration: vi.fn(async () => (sub || pushManager.subscribe.mock.calls.length ? reg : undefined)), register: vi.fn(async () => reg), ready: Promise.resolve(reg) } });
  vi.stubGlobal('fetch', vi.fn(async (url: string) => new Response(JSON.stringify(String(url).endsWith('/push/key') ? { data: { key: 'BOrK' } } : {}), { status: 200, headers: { 'Content-Type': 'application/json' } })));
  return pushManager;
}

const show = (save: (on: boolean, sub: unknown, endpoint: string) => Promise<void>) => render(<Providers client={createQueryClient()}><NotifyCard save={save} /></Providers>);

describe('PUSH-1 "Are you still here?" notifications', () => {
  afterEach(() => { vi.unstubAllGlobals(); Reflect.deleteProperty(navigator, 'serviceWorker'); });

  it('asks once, subscribes with the server key, hands the subscription over, and can be turned off', async () => {
    const pm = pushBrowser();
    const save = vi.fn(async () => undefined);
    show(save);
    fireEvent.click(await screen.findByRole('button', { name: 'Turn on notifications' }));
    expect(await screen.findByText('Notifications are on for this device.')).toBeInTheDocument();
    expect(pm.subscribe).toHaveBeenCalledWith(expect.objectContaining({ userVisibleOnly: true }));
    expect(save).toHaveBeenCalledWith(true, { endpoint: 'https://fcm.googleapis.com/fcm/send/abc', keys: { p256dh: 'BPk', auth: 'au' } }, 'https://fcm.googleapis.com/fcm/send/abc');
    fireEvent.click(screen.getByRole('button', { name: 'Turn off' }));
    await waitFor(() => expect(save).toHaveBeenLastCalledWith(false, null, 'https://fcm.googleapis.com/fcm/send/abc'));
    expect(await screen.findByRole('button', { name: 'Turn on notifications' })).toBeInTheDocument();
  });

  it('explains blocked notifications instead of offering a button that cannot work', async () => {
    pushBrowser('denied');
    show(vi.fn());
    expect(await screen.findByText(/blocked for this site/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Turn on notifications' })).not.toBeInTheDocument();
  });

  it('on an iPhone browser tab, says to add Julo to the Home Screen first', async () => {
    vi.spyOn(navigator, 'userAgent', 'get').mockReturnValue('Mozilla/5.0 (iPhone; CPU iPhone OS 17_2 like Mac OS X) Safari');
    show(vi.fn());
    expect(await screen.findByText(/Add to Home Screen/)).toBeInTheDocument();
  });
});

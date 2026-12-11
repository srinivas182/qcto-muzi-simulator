import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { createQueryClient, Providers } from '../app/Providers';
import { PresenterPicker } from '../pages/hq/PresenterPicker';
import { mockApi } from './harness';
import { useEffect, type ReactNode } from 'react';
import { useI18n } from '../lib/i18n';

/** HQ screens load HQ's text part (the shell does this for platform staff). */
function Hq({ children }: { children: ReactNode }) {
  const { needHq } = useI18n();
  useEffect(() => needHq(), [needHq]);
  return children;
}

const catalogue = {
  avatars: [
    { id: 'Abigail_2024', name: 'Abigail', gender: 'female', image: null, video: null },
    { id: 'Josh_2024', name: 'Josh', gender: 'male', image: null, video: null },
  ],
  voices: [
    { id: 'v_f', name: 'Lerato', language: 'English', gender: 'female', sample: null },
    { id: 'v_m', name: 'Themba', language: 'English', gender: 'male', sample: null },
    { id: 'v_clone', name: 'Mr Dlamini voice', language: '', gender: '', sample: null },
  ],
};

describe('Presenter picker (A5)', () => {
  it('opens on the presenter\'s gender and saves the chosen face and voice without typing ids', async () => {
    mockApi({ '/platform/settings/avatar/catalogue': { data: catalogue } });
    const onUse = vi.fn();
    render(<Providers client={createQueryClient()}><Hq><PresenterPicker name="Thandi" gender="female" open onClose={() => {}} current={null} onUse={onUse} saving={false} /></Hq></Providers>);
    expect(await screen.findByText('Abigail')).toBeInTheDocument();
    expect(screen.queryByText('Josh')).not.toBeInTheDocument();
    expect(screen.getByText('Mr Dlamini voice')).toBeInTheDocument(); // a voice copy with no gender stays listed
    const use = await screen.findByRole('button', { name: 'Use for Thandi' });
    expect(use).toBeDisabled();
    fireEvent.click(screen.getByRole('button', { name: /Abigail/ }));
    fireEvent.click(screen.getByRole('button', { name: /^Lerato/ }));
    await waitFor(() => expect(use).toBeEnabled());
    fireEvent.click(use);
    expect(onUse).toHaveBeenCalledWith('Abigail_2024|v_f');
  });
});

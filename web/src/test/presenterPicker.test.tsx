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

  it('P3: one card per person, search by name or tag, Standard-quality looks only, and the person\'s own voice picked', async () => {
    const look = (id: string, name: string, extra: object = {}) => ({ id, name, gender: 'female', image: null, video: null, engines: ['avatar_iii', 'avatar_iv'], group: 'g_jeyla', tags: ['educator'], voice: 'v_jeyla', ...extra });
    mockApi({ '/platform/settings/avatar/catalogue': { data: {
      avatars: [look('j1', 'Jeyla Office'), look('j2', 'Jeyla Studio'), look('j3', 'Jeyla Lifelike', { engines: ['avatar_iv'] }),
        { id: 'a1', name: 'Agustina L1 Side', gender: 'female', image: null, video: null, engines: ['avatar_iv'], group: 'g_ag', tags: [], voice: null }],
      voices: [{ id: 'v_f', name: 'Lerato', language: 'en', gender: 'female', sample: null }, { id: 'v_jeyla', name: 'Jeyla voice', language: 'en', gender: 'female', sample: null }],
    } } });
    const onUse = vi.fn();
    render(<Providers client={createQueryClient()}><Hq><PresenterPicker name="Thandi" gender="female" open onClose={() => {}} current={null} onUse={onUse} saving={false} /></Hq></Providers>);
    // Agustina has only Lifelike looks, so she is hidden by default; Jeyla is one card with her 2 Standard looks.
    expect(await screen.findByText('2 looks')).toBeInTheDocument();
    expect(screen.queryByText('Agustina')).not.toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Search by name or tag (e.g. teacher)'), { target: { value: 'educator' } });
    fireEvent.click(await screen.findByRole('button', { name: /Jeyla.*2 looks/ }));
    fireEvent.click(await screen.findByRole('button', { name: /Jeyla Studio/ }));
    expect(screen.getByText("This presenter's own voice")).toBeInTheDocument();
    const use = screen.getByRole('button', { name: 'Use for Thandi' });
    await waitFor(() => expect(use).toBeEnabled());
    fireEvent.click(use);
    expect(onUse).toHaveBeenCalledWith('j2|v_jeyla');
    fireEvent.click(screen.getByLabelText('Standard quality only'));
    fireEvent.change(screen.getByLabelText('Search by name or tag (e.g. teacher)'), { target: { value: '' } });
    expect(await screen.findByText('Agustina')).toBeInTheDocument();
  });

  it('P4: typing keeps focus in the search box; a match hidden by Standard-only is offered; a looks with no gender stays; a partial list says so', async () => {
    mockApi({ '/platform/settings/avatar/catalogue': { data: {
      complete: false,
      avatars: [
        { id: 'k1', name: 'Kofi Teacher', gender: '', image: null, video: null, engines: ['avatar_iii'], group: 'g_k', tags: ['african'], voice: null },
        { id: 'z1', name: 'Zola Office', gender: 'female', image: null, video: null, engines: ['avatar_iv'], group: 'g_z', tags: ['african', 'educator'], voice: null },
      ],
      voices: [{ id: 'v_f', name: 'Lerato', language: 'en', gender: 'female', sample: null }],
    } } });
    render(<Providers client={createQueryClient()}><Hq><PresenterPicker name="Thandi" gender="female" open onClose={() => {}} current={null} onUse={() => {}} saving={false} /></Hq></Providers>);
    expect(await screen.findByText(/Loading HeyGen's full list/)).toBeInTheDocument();
    expect(screen.getByText('Kofi')).toBeInTheDocument(); // no gender recorded: kept under Women
    const box = screen.getByLabelText('Search by name or tag (e.g. teacher)');
    box.focus();
    fireEvent.change(box, { target: { value: 'z' } });
    fireEvent.change(box, { target: { value: 'zola' } });
    expect(document.activeElement).toBe(box); // the drawer no longer pulls focus back on every key
    expect(await screen.findByText(/full list is still loading/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Show 1 matching looks outside Standard quality' }));
    expect(await screen.findByText('Zola')).toBeInTheDocument();
    expect(screen.getByLabelText('Standard quality only')).not.toBeChecked();
  });

  it('P5: a close spelling still finds the presenter, exact matches first', async () => {
    const { matchScore } = await import('../pages/hq/PresenterPicker');
    expect(matchScore(' jeyla office educator', 'jyle')).toBe(1);
    expect(matchScore(' jeyla office', 'jayla')).toBe(1);
    expect(matchScore(' jeyla office', 'jela')).toBe(1);
    expect(matchScore(' jeyla office', 'jeyla')).toBe(0);
    expect(matchScore(' jeyla office', 'tom')).toBe(-1);
    expect(matchScore(' jeyla office', 'xyzw')).toBe(-1);
    mockApi({ '/platform/settings/avatar/catalogue': { data: {
      avatars: [{ id: 'j1', name: 'Jeyla Office', gender: 'female', image: null, video: null, engines: ['avatar_iii'], group: 'g_j', tags: [], voice: null },
        { id: 'r1', name: 'Rhea Studio', gender: 'female', image: null, video: null, engines: ['avatar_iii'], group: 'g_r', tags: [], voice: null }],
      voices: [],
    } } });
    render(<Providers client={createQueryClient()}><Hq><PresenterPicker name="Thandi" gender="female" open onClose={() => {}} current={null} onUse={() => {}} saving={false} /></Hq></Providers>);
    fireEvent.change(await screen.findByLabelText('Search by name or tag (e.g. teacher)'), { target: { value: 'jyle' } });
    expect(await screen.findByText('Jeyla')).toBeInTheDocument();
    expect(screen.queryByText('Rhea')).not.toBeInTheDocument();
  });

  it('P6: Refresh from HeyGen brings a presenter just made there to the top, under Yours', async () => {
    const a = (id: string, name: string, own = false) => ({ id, name, gender: 'female', image: null, video: null, engines: ['avatar_iii'], group: `g_${id}`, tags: [], voice: null, own });
    mockApi({
      '/platform/settings/avatar/catalogue': { data: { avatars: [a('r1', 'Rhea')], voices: [] } },
      '/platform/settings/avatar/catalogue/refresh': { data: { avatars: [a('t1', 'Thandi', true), a('r1', 'Rhea')], voices: [] } },
    });
    render(<Providers client={createQueryClient()}><Hq><PresenterPicker name="Thandi" gender="female" open onClose={() => {}} current={null} onUse={() => {}} saving={false} /></Hq></Providers>);
    expect(await screen.findByText(/Made your own presenter in HeyGen/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Refresh from HeyGen' }));
    expect(await screen.findByText('Thandi')).toBeInTheDocument();
    expect(screen.getAllByText('Yours').length).toBeGreaterThan(0);
  });

  it('13 Dec: an own photo avatar is named after the person, found by search, and Mine shows only your own', async () => {
    const own = { id: 'look_lab', name: 'Professional in the computer lab', gender: 'female', image: null, video: null, engines: ['avatar_iv'], group: 'g_thandi', group_name: 'Thandi', tags: [], voice: null, own: true };
    mockApi({ '/platform/settings/avatar/catalogue': { data: { avatars: [{ id: 'r1', name: 'Rhea', gender: 'female', image: null, video: null, engines: ['avatar_iii'], group: 'g_r', tags: [], voice: null }, own], voices: [] } } });
    render(<Providers client={createQueryClient()}><Hq><PresenterPicker name="Thandi" gender="female" open onClose={() => {}} current={null} onUse={() => {}} saving={false} /></Hq></Providers>);
    expect(await screen.findByText('Thandi')).toBeInTheDocument(); // not "Professional"
    fireEvent.change(screen.getByRole('textbox', { name: /Search by name or tag/ }), { target: { value: 'thandi' } });
    await waitFor(() => expect(screen.queryByText('Rhea')).not.toBeInTheDocument());
    fireEvent.change(screen.getByRole('textbox', { name: /Search by name or tag/ }), { target: { value: '' } });
    expect(await screen.findByText('Rhea')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Mine (1)' }));
    await waitFor(() => expect(screen.queryByText('Rhea')).not.toBeInTheDocument());
    expect(screen.getByText('Thandi')).toBeInTheDocument();
  });

  it('13 Dec: voices can be searched by name or accent', async () => {
    mockApi({ '/platform/settings/avatar/catalogue': { data: { avatars: [], voices: [
      { id: 'v1', name: 'Annie - Lifelike', language: 'en', gender: 'female', sample: null },
      { id: 'v2', name: 'Zanele - South African', language: 'en-ZA', gender: 'female', sample: null },
    ] } } });
    render(<Providers client={createQueryClient()}><Hq><PresenterPicker name="Thandi" gender="female" open onClose={() => {}} current={null} onUse={() => {}} saving={false} /></Hq></Providers>);
    expect(await screen.findByText('Annie - Lifelike')).toBeInTheDocument();
    fireEvent.change(screen.getByRole('textbox', { name: /Search voices/ }), { target: { value: 'south africa' } });
    await waitFor(() => expect(screen.queryByText('Annie - Lifelike')).not.toBeInTheDocument());
    expect(screen.getByText('Zanele - South African')).toBeInTheDocument();
  });
});

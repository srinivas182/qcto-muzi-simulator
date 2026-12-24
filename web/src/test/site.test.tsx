import { act, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import type { ApplicationsPage, SiteEditor } from '@simuwork/core';
import { whatsappLink } from '@simuwork/core';
import { mockApi, nav, renderAt, session } from './harness';

const editor: SiteEditor = {
  draft: {
    enabled: true, layout: 'bold', hero: { headline: 'Learn the job on real-work simulators', subline: 'Ubuntu', image_url: null },
    why: [{ title: 'Practise first', text: 'Simulators' }], programmes: [{ code: 'technical-support', pitch: '', cost: '', intake: '', requirements: '' }],
    faqs: [], contact: { phone: '', email: '', whatsapp: '', address: '', hours: '' }, show_stats: true, show_simulators: true,
  },
  published: false, published_at: null, changed: false,
  offered: [{ code: 'technical-support', title: 'Technical Support' }, { code: 'systems-support', title: 'Systems Support' }], centres: [],
};

const page: ApplicationsPage = {
  data: [
    { id: 'a1', status: 'new', first_names: 'Thando', surname: 'Mokoena', id_type: 'sa_id', id_last4: '9087', phone: '+27821234567', email: null,
      programme: { code: 'technical-support', title: 'Technical Support' }, centre: null, start: 'February', highest_grade: 'grade_12', heard_from: 'whatsapp',
      locale: 'en', note: null, learner_id: null, created_at: new Date(Date.now() - 3 * 86_400_000).toISOString() },
  ],
  counts: { new: 1, contacted: 0, accepted: 0, waitlist: 0, declined: 0 },
  classes: [{ id: 'c1', name: 'TS February', programme: 'technical-support', starts_on: '2027-02-03' }, { id: 'c2', name: 'Drones', programme: 'drone-piloting-repairs', starts_on: '2027-02-03' }],
};

describe('Provider website (Sprint 10)', () => {
  it('WT-4: a centre manager writes their centre page', async () => {
    const puts: unknown[] = [];
    mockApi({
      '/centre-pages': { data: [{ id: 'c2', name: 'Pinetown', url: 'https://ubuntu.julocodesimulators.com/centres/pinetown', page: { show: true, about: '', hours: '', whatsapp: '', photo: null } }] },
      '/centre-pages/c2': (init?: RequestInit) => { puts.push(JSON.parse(String(init?.body))); return { data: { show: true, about: 'Next to the taxi rank.', hours: 'Mon–Fri', whatsapp: '', photo: null } }; },
    }, session({ permissions: ['centres.page'], navigation: nav('admin', 'admin.centresite') }));
    renderAt('/admin/centresite');
    expect(await screen.findByRole('heading', { name: 'Pinetown' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'View page' })).toHaveAttribute('href', 'https://ubuntu.julocodesimulators.com/centres/pinetown');
    fireEvent.change(screen.getByLabelText('About this centre (leave an empty line between paragraphs)'), { target: { value: 'Next to the taxi rank.' } });
    fireEvent.change(screen.getByLabelText('Opening hours, e.g. Mon–Fri 08:00–17:00'), { target: { value: 'Mon–Fri' } });
    fireEvent.click(screen.getByRole('button', { name: 'Save' }));
    await waitFor(() => expect(puts).toEqual([{ show: true, about: 'Next to the taxi rank.', hours: 'Mon–Fri', whatsapp: '', photo: null }]));
    expect(await screen.findByText('Saved. It’s live on your website.')).toBeInTheDocument();
  });

  it('WT-3: reorders and hides home page sections, and writes for employers and the about page', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const puts: { draft: Record<string, unknown> }[] = [];
    mockApi({
      '/site': (init?: RequestInit) => {
        if (init?.method === 'PUT') { puts.push(JSON.parse(String(init.body))); return { data: { ...editor, changed: true } }; }
        return { data: { ...editor, draft: { ...editor.draft, layout: 'jacaranda' } } };
      },
      '/site/preview': '<html><body>preview</body></html>',
    }, session({ permissions: ['branding.manage'], navigation: nav('admin', 'admin.website') }));
    renderAt('/admin/website');
    fireEvent.click(await screen.findByRole('button', { name: 'Move For employers up' }));
    fireEvent.click(screen.getByRole('switch', { name: 'Show Ways to pay' }));
    fireEvent.change(screen.getByLabelText('What you do for employers (one per line, up to 6)'), { target: { value: 'Learnerships\nSETA paperwork' } });
    expect(screen.getByText('Your photos')).toBeInTheDocument();
    await act(async () => { vi.advanceTimersByTime(900); });
    await waitFor(() => expect(puts.length).toBeGreaterThan(0));
    const last = puts.at(-1)!.draft as { sections: { key: string; on: boolean }[]; employers: { points: string[] } };
    expect(last.sections.map((r) => r.key).slice(3, 6)).toEqual(['openings', 'employers', 'why']);
    expect(last.sections.find((r) => r.key === 'funding')?.on).toBe(false);
    expect(last.employers.points).toEqual(['Learnerships', 'SETA paperwork']);
    vi.useRealTimers();
  });

  it('edits the draft, saves it after a pause, previews it and publishes', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const puts: unknown[] = [];
    const calls = mockApi({
      '/site': (init?: RequestInit) => {
        if (init?.method === 'PUT') { puts.push(JSON.parse(String(init.body))); return { data: { ...editor, changed: true } }; }
        return { data: editor };
      },
      '/site/preview': '<html><body>preview</body></html>',
      '/site/publish': { data: { ...editor, published: true, published_at: new Date().toISOString() } },
    }, session({ permissions: ['branding.manage'], navigation: nav('admin', 'admin.website') }));
    renderAt('/admin/website');
    const headline = await screen.findByLabelText('Headline');
    expect(screen.getByText('Not published yet')).toBeInTheDocument();
    fireEvent.change(headline, { target: { value: 'Become an IT technician' } });
    fireEvent.click(screen.getByRole('checkbox', { name: 'Systems Support' }));
    fireEvent.click(screen.getByRole('button', { name: /Warm/ }));
    await act(async () => { vi.advanceTimersByTime(900); });
    await waitFor(() => expect(puts).toHaveLength(1));
    const sent = puts[0] as { draft: SiteEditor['draft'] };
    expect(sent.draft.hero.headline).toBe('Become an IT technician');
    expect(sent.draft.layout).toBe('warm');
    expect(sent.draft.programmes.map((p) => p.code)).toEqual(['technical-support', 'systems-support']);
    expect(screen.getByTitle('Preview')).toBeInTheDocument();
    expect(calls.mock.calls.some(([u]) => String(u).includes('/site/preview?page=home'))).toBe(true);

    fireEvent.click(screen.getByRole('button', { name: 'Publish' }));
    expect(await screen.findByText('Your website is live.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'View site' })).toBeInTheDocument();
    expect(screen.getByText(/Developed and Maintained by Mayura Consultancy Services/, { selector: 'p' })).toBeInTheDocument();
    vi.useRealTimers();
  });

  it('C6b: lists the free sign-ups from the Try page as leads, with an email inviting each to apply', async () => {
    mockApi({
      '/applications': page,
      '/preview-signups': { data: [{ id: 's1', name: 'Thandi', email: 'thandi@example.com', confirmed: true, programme: { code: 'technical-support', title: 'Technical Support', slug: 'technical-support' },
        jobs: 2, best: 85, signed_up_at: new Date().toISOString(), last_seen_at: new Date().toISOString() }] },
    }, session({ permissions: ['learners.manage'], navigation: nav('admin', 'admin.applications') }));
    renderAt('/admin/applications');
    expect(await screen.findByRole('heading', { name: /Free sign-ups/ })).toBeInTheDocument();
    expect(screen.getByText(/2 jobs played · best 85%/)).toBeInTheDocument();
    expect(screen.getByText('Email confirmed')).toBeInTheDocument();
    const invite = screen.getByRole('link', { name: 'Invite to apply' }).getAttribute('href') ?? '';
    expect(invite).toMatch(/^mailto:thandi@example\.com\?subject=/);
    expect(decodeURIComponent(invite)).toContain('/apply/technical-support?from=preview');
  });

  it('works through an application: call, WhatsApp, and accept into a class with the invitation to share', async () => {
    const calls = mockApi({
      '/applications': page,
      '/applications/a1/accept': { data: { ...page.data[0], status: 'accepted' }, learner_id: 'l1', invite_url: 'https://ubuntu.simuwork.test/invite/abc' },
    }, session({ permissions: ['learners.manage'], navigation: nav('admin', 'admin.applications') }));
    renderAt('/admin/applications');
    fireEvent.click(await screen.findByRole('button', { name: /Thando Mokoena/ }));
    expect(screen.getByText('Waiting 3 days')).toBeInTheDocument();
    const drawer = screen.getByRole('dialog');
    expect(within(drawer).getByRole('link', { name: 'WhatsApp' }).getAttribute('href')).toContain('https://wa.me/27821234567?text=');
    expect(within(drawer).getByText('•••• 9087')).toBeInTheDocument();
    // Only classes for the programme they applied for.
    expect(within(drawer).queryByRole('option', { name: 'Drones' })).toBeNull();
    fireEvent.click(within(drawer).getByRole('button', { name: 'Accept into a class' }));
    await waitFor(() => expect(calls.mock.calls.some(([u, i]) => String(u).includes('/applications/a1/accept') && JSON.parse(String((i as RequestInit).body)).cohort_id === 'c1')).toBe(true));
    expect(await within(drawer).findByRole('link', { name: 'Send the invitation on WhatsApp' })).toHaveAttribute('href', whatsappLink('+27821234567', 'https://ubuntu.simuwork.test/invite/abc'));
  });

  it('U7-3a: shows the identity checks and the certified copy age', async () => {
    const withChecks = { ...page, data: [{ ...page.data[0], checks: { id_read: true, names_match: true, certified: 'warn', existing_learner: true }, has_id_document: true, has_certified_copy: true, certified_on: '2026-10-15' }] };
    mockApi({ '/applications': withChecks }, session({ permissions: ['learners.manage'], navigation: nav('admin', 'admin.applications') }));
    renderAt('/admin/applications');
    fireEvent.click(await screen.findByRole('button', { name: /Thando Mokoena/ }));
    const checks = within(screen.getByRole('dialog')).getByLabelText('Identity checks');
    for (const text of ['ID read from its photo', 'Names match the ID', 'Certified copy is 3–6 months old (2026-10-15): ask for a newer one', 'Already a learner at this provider']) {
      expect(checks).toHaveTextContent(text);
    }
    expect(within(checks).getByRole('button', { name: 'View ID' })).toBeInTheDocument();
  });

  it('20 Dec 2026: a typed SA ID, one file for ID and certified copy, a CV shown on the page, and new applications counted', async () => {
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: () => 'blob:cv', revokeObjectURL: () => undefined }));
    const typed = { ...page, counts: { ...page.counts, new: 2 }, data: [{ ...page.data[0], checks: { id_read: false }, id_type: 'sa_id' as const, has_id_document: true, has_certified_copy: true, certified_same: true, has_cv: true, certified_on: '2026-12-01' }] };
    mockApi({ '/applications': typed, '/applications/a1/documents/cv': { ok: true }, '/nav/counts': { data: { 'admin.applications': 2 } } }, session({ permissions: ['learners.manage'], navigation: nav('admin', 'admin.applications') }));
    renderAt('/admin/applications');
    expect(await screen.findByText(/2 new application\(s\) waiting for a call/)).toBeInTheDocument();
    expect(await screen.findByLabelText('2 waiting for you')).toBeInTheDocument(); // on the menu
    fireEvent.click(await screen.findByRole('button', { name: /Thando Mokoena/ }));
    const checks = within(screen.getByRole('dialog')).getByLabelText('Identity checks');
    expect(checks).toHaveTextContent('SA ID number typed: check it against the photo');
    expect(within(checks).getByRole('button', { name: 'View ID (also the certified copy)' })).toBeInTheDocument();
    expect(within(checks).queryByRole('button', { name: 'View certified copy' })).toBeNull();
    fireEvent.click(within(checks).getByRole('button', { name: 'View CV' }));
    expect(await screen.findByTitle('View CV')).toHaveAttribute('src', 'blob:cv');
    vi.unstubAllGlobals();
  });

  it('OB-11: shows the answers in words, opens a Word CV as a PDF, and opens "Add time" right below with labelled hours and minutes', async () => {
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: () => 'blob:cv', revokeObjectURL: () => undefined }));
    const one = { ...page, data: [{ ...page.data[0], heard_from: 'taster', highest_grade: 'grade_12', has_cv: true, checks: { id_read: true } }] };
    const calls = mockApi({ '/applications': one, '/applications/a1/documents/cv': { ok: true }, '/interviews': { data: { free: 0, interviews: [], slots: [] } }, '/projects': { data: [] } },
      session({ permissions: ['learners.manage'], navigation: nav('admin', 'admin.applications') }));
    renderAt('/admin/applications');
    fireEvent.click(await screen.findByRole('button', { name: /Thando Mokoena/ }));
    const drawer = screen.getByRole('dialog');
    expect(within(drawer).getByText('I tried a simulator on your website')).toBeInTheDocument();
    expect(within(drawer).getByText('Grade 12 (matric)')).toBeInTheDocument();
    fireEvent.click(within(drawer).getByRole('button', { name: 'View CV' }));
    await waitFor(() => expect(calls.mock.calls.some(([u]) => String(u).includes('/applications/a1/documents/cv?as=pdf'))).toBe(true));
    fireEvent.click(await screen.findByRole('button', { name: 'Add time' }));
    const form = await screen.findByRole('form', { name: 'Add time' });
    expect(within(form).getByLabelText('Hour')).toBeInTheDocument();
    expect(within(form).getByLabelText('Minute')).toBeInTheDocument();
    await waitFor(() => expect(document.activeElement).toBe(within(form).getByLabelText('Date')));
    vi.unstubAllGlobals();
  });
});

import { render, screen } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { useEffect } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { PackDiff } from '../pages/hq/PackDiff';
import { I18nProvider, useI18n } from '../lib/i18n';

function HqWords({ children }: { children: React.ReactNode }) { const { needHq } = useI18n(); useEffect(() => needHq(), [needHq]); return <>{children}</>; }

/** U4-3: a new pack shows what it changes before anything is saved. */
describe('U4-3 pack diff', () => {
  it('lists new and removed topics, reworded outcomes and the content to link again', async () => {
    vi.spyOn(globalThis, 'fetch').mockImplementation(async () => Response.json({ data: {
      published: 2, documents: 40, content_to_relink: 3,
      topics: { new: ['US 14953 Install a local area network'], removed: ['KM-01 Old module'], kept: 30 },
      outcomes: { new: [{ code: 'TS-US14953', statement: 'Install a LAN' }], removed: [{ code: 'TS-M1.1', statement: 'Old', content: 3 }], changed: [{ code: 'TS-US14919', before: 'A', after: 'Resolve user problems' }], kept: 90 },
    } }));
    render(<QueryClientProvider client={new QueryClient()}><I18nProvider><HqWords><PackDiff code="technical-support" file={new File(['x'], 'ts.zip')} /></HqWords></I18nProvider></QueryClientProvider>);
    expect(await screen.findByText('Topics: 1 new, 1 removed, 30 kept.', {}, { timeout: 4000 })).toBeInTheDocument();
    expect(screen.getByText('+ US 14953 Install a local area network')).toBeInTheDocument();
    expect(screen.getByText('Outcomes: 1 new, 1 removed, 1 reworded, 90 the same.')).toBeInTheDocument();
    expect(screen.getByText('TS-US14919: Resolve user problems')).toBeInTheDocument();
    expect(screen.getByText(/3 lessons and simulators are linked to removed outcomes/)).toBeInTheDocument();
    vi.restoreAllMocks();
  });
});

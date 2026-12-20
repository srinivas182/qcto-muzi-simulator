import { useEffect } from 'react';

/**
 * OB-4 (Srini, 20 Dec 2026): after buying, the invoice opens at once with its payment options (card, EFT details,
 * upload the proof), instead of a toast that sends the academy to Billing. The page that shows it listens here.
 */
type Listener = (invoiceId: string) => void;
const listeners = new Set<Listener>();

export function payNow(invoiceId: string): void {
  listeners.forEach((l) => l(invoiceId));
}

export function usePayNow(listener: Listener): void {
  useEffect(() => {
    listeners.add(listener);
    return () => { listeners.delete(listener); };
  }, [listener]);
}

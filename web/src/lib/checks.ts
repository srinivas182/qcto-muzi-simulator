/**
 * OB-13 (Varad #4, #5, #15): the same field checks everywhere, shown as you type instead of after pressing the button.
 * The server checks again; these only save a round trip.
 */
export const emailOk = (v: string): boolean => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.trim());

/** A passport number: 6 to 20 letters and digits (as the server checks). */
export const passportOk = (v: string): boolean => /^[A-Z0-9]{6,20}$/.test(v.replace(/\s/g, '').toUpperCase());

import { fireEvent, screen } from '@testing-library/react';

/** OB-1: the first sign-up step's new fields (billing address, mobile, codes, password). */
export async function fillAcademyStep({ link = false }: { link?: boolean } = {}) {
  fireEvent.change(await screen.findByLabelText('Street address'), { target: { value: '12 Vilakazi Street' } });
  fireEvent.change(screen.getByLabelText('Town or city'), { target: { value: 'Soweto' } });
  fireEvent.change(screen.getByLabelText('Province'), { target: { value: 'Gauteng' } });
  fireEvent.change(screen.getByLabelText('Postal code'), { target: { value: '1804' } });
  fireEvent.change(screen.getByLabelText('Mobile number'), { target: { value: '082 123 4567' } });
  if (!link) fireEvent.change(screen.getByLabelText('Code from your email'), { target: { value: '123456' } });
  fireEvent.change(screen.getByLabelText('Code from your phone'), { target: { value: '123456' } });
  fireEvent.change(screen.getByLabelText('Password (at least 10 characters)'), { target: { value: 'a-strong-pass-1' } });
  fireEvent.change(screen.getByLabelText('Type the password again'), { target: { value: 'a-strong-pass-1' } });
}

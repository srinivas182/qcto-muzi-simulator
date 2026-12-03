import { useLocalSearchParams } from 'expo-router';
import { CheckIn } from '../src/learn/CheckIn';

/** Opened by scanning a class register's QR code from the app's scanner (Sprint 8.3). */
export default function CheckInScreen() {
  const { s, c } = useLocalSearchParams<{ s?: string; c?: string }>();
  return <CheckIn session={s} code={c} />;
}

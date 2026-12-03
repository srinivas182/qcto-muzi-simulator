import { useLocalSearchParams } from 'expo-router';
import { CheckIn } from '../../../src/learn/CheckIn';

/** Learner: check in to this class and see my attendance (Sprint 8.3). */
export default function AttendanceScreen() {
  const { eid } = useLocalSearchParams<{ eid: string }>();
  return <CheckIn eid={eid} />;
}

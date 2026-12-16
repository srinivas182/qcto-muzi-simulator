import { Navigate } from 'react-router';

/** U5-3 (preview H1): readiness now lives on the Programmes page (the table, the topic grid and Generate missing). */
export default function Readiness() {
  return <Navigate to="/hq/programmes" replace />;
}

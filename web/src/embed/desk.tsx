/**
 * The app's offline desktop simulator (Sprint 6.2), built like the 3D view: one HTML file (scripts/build-embed.mjs)
 * in the offline pack, opened in a WebView. The app runs the scenario and scoring; this page only draws the desk.
 *   app → page   {type: 'state', sceneId, scene, holding, text?}
 *   page → app   {type: 'ready'}   {type: 'tap', id}   {type: 'type', id, text}
 */
import { StrictMode, useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import Desk, { type DeskText } from '../sim/desk/Desk';
import './desk.css';

type Incoming = { type: 'state'; sceneId: string; scene: Record<string, string>; holding: string | null; text?: DeskText };
type Bridge = { postMessage: (data: string) => void };
const send = (msg: object) => (window as unknown as { ReactNativeWebView?: Bridge }).ReactNativeWebView?.postMessage(JSON.stringify(msg));

function App() {
  const [m, setM] = useState<Incoming | null>(null);
  useEffect(() => {
    const receive = (raw: unknown) => {
      try {
        const x = (typeof raw === 'string' ? JSON.parse(raw) : raw) as Incoming;
        if (x.type === 'state') setM(x);
      } catch { /* not ours */ }
    };
    const a = (e: MessageEvent) => receive(e.data);
    window.addEventListener('message', a);
    document.addEventListener('message', a as EventListener); // Android WebView
    send({ type: 'ready' });
    return () => { window.removeEventListener('message', a); document.removeEventListener('message', a as EventListener); };
  }, []);
  if (!m) return null;
  return <Desk sceneId={m.sceneId} state={m.scene} holding={m.holding} text={m.text} onTap={(id) => send({ type: 'tap', id })} onType={(id, text) => send({ type: 'type', id, text })} />;
}

createRoot(document.getElementById('root')!).render(<StrictMode><App /></StrictMode>);

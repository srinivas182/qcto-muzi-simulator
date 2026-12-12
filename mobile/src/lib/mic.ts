import { useEffect, useRef, useState } from 'react';
import { AudioQuality, IOSOutputFormat, requestRecordingPermissionsAsync, setAudioModeAsync, useAudioRecorder, type RecordingOptions } from 'expo-audio';
import { api, ApiError } from './api';

/**
 * M1: speak instead of typing (simulator replies, the Ask assistant). Records a short clip, sends it once to the
 * server, which turns it into words with the speech service and keeps nothing (POPIA). The microphone permission is
 * asked only when the learner first taps the button.
 */
const SPEECH: RecordingOptions = {
  // Speech, not music: mono, 16 kHz, 32 kbit/s AAC, about 80 KB for 20 seconds.
  extension: '.m4a', sampleRate: 16000, numberOfChannels: 1, bitRate: 32000,
  android: { outputFormat: 'mpeg4', audioEncoder: 'aac' },
  ios: { outputFormat: IOSOutputFormat.MPEG4AAC, audioQuality: AudioQuality.MEDIUM, linearPCMBitDepth: 16, linearPCMIsBigEndian: false, linearPCMIsFloat: false },
  web: {},
};
const MAX_SECONDS = 20;

export type MicState = 'idle' | 'listening' | 'sending' | 'blocked' | 'failed';

/** `path`: '/learn/listen' (simulators) or '/assistant/listen' (Ask). `onText` gets the words. */
export function useMic(path: string, locale: string, onText: (text: string) => void) {
  const recorder = useAudioRecorder(SPEECH);
  const [state, setState] = useState<MicState>('idle');
  const [error, setError] = useState<string | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const done = useRef(onText);
  useEffect(() => { done.current = onText; }, [onText]);
  useEffect(() => () => { if (timer.current) clearTimeout(timer.current); }, []);

  const stop = async () => {
    if (timer.current) clearTimeout(timer.current);
    if (!recorder.isRecording) return;
    setState('sending');
    try {
      await recorder.stop();
      await setAudioModeAsync({ allowsRecording: false });
      const uri = recorder.uri;
      if (!uri) throw new Error('no recording');
      const form = new FormData();
      form.append('audio', { uri, name: 'speech.m4a', type: 'audio/mp4' } as unknown as Blob);
      form.append('locale', locale);
      const text = (await api<{ data: { text: string } }>(path, { method: 'POST', body: form })).data.text.trim();
      setState('idle');
      if (text) done.current(text); else { setError(null); setState('failed'); }
    } catch (e) {
      setError(e instanceof ApiError ? e.message : null);
      setState('failed');
    }
  };

  const start = async () => {
    setError(null);
    const { granted } = await requestRecordingPermissionsAsync();
    if (!granted) { setState('blocked'); return; }
    try {
      await setAudioModeAsync({ allowsRecording: true, playsInSilentMode: true });
      await recorder.prepareToRecordAsync();
      recorder.record();
      setState('listening');
      timer.current = setTimeout(() => { void stop(); }, MAX_SECONDS * 1000);
    } catch {
      setState('failed');
    }
  };

  return { state, error, start, stop: () => { void stop(); } };
}

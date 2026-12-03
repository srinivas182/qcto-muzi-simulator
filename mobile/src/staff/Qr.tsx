import { useMemo } from 'react';
import Svg, { Path, Rect } from 'react-native-svg';
import qrcode from 'qrcode-generator';

/** A QR code drawn with SVG on the phone (no network, no image). */
export function Qr({ text, size = 240, label }: { text: string; size?: number; label: string }) {
  const m = useMemo(() => {
    const qr = qrcode(0, 'M');
    qr.addData(text);
    qr.make();
    const n = qr.getModuleCount();
    let d = '';
    for (let r = 0; r < n; r++) for (let c = 0; c < n; c++) if (qr.isDark(r, c)) d += `M${c + 4} ${r + 4}h1v1h-1z`;
    return { n: n + 8, d };
  }, [text]);
  return (
    <Svg width={size} height={size} viewBox={`0 0 ${m.n} ${m.n}`} accessibilityLabel={label} accessibilityRole="image">
      <Rect width="100%" height="100%" fill="#fff" />
      <Path d={m.d} fill="#090c1c" />
    </Svg>
  );
}

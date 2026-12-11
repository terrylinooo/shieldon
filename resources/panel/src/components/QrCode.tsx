import qrcode from 'qrcode-generator';
import { useMemo } from 'react';

/**
 * A QR code drawn as one SVG path, in the page itself: the text (an
 * otpauth:// URI holding a secret) never goes to another service and is
 * never put in an image URL. Dark modules on white with a quiet zone of
 * four, which every phone camera reads.
 */
export function QrCode({ text, label, size = 192 }: { text: string; label: string; size?: number }) {
  const { count, path } = useMemo(() => {
    const code = qrcode(0, 'M');
    code.addData(text);
    code.make();

    const modules = code.getModuleCount();
    let d = '';

    for (let row = 0; row < modules; row++) {
      for (let col = 0; col < modules; col++) {
        if (code.isDark(row, col)) {
          d += `M${col + 4} ${row + 4}h1v1h-1z`;
        }
      }
    }

    return { count: modules + 8, path: d };
  }, [text]);

  return (
    <svg
      role="img"
      aria-label={label}
      viewBox={`0 0 ${count} ${count}`}
      width={size}
      height={size}
      shapeRendering="crispEdges"
      className="rounded-lg border border-line bg-white"
    >
      <path d={path} fill="#000" />
    </svg>
  );
}

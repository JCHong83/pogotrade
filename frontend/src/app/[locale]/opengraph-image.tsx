import { ImageResponse } from "next/og";

// The site's sharing image, used by pages without one of their own (companies
// with a logo and products with photos use those). Brand text only: the
// renderer's font has no Hangul.
export const alt = "Pogo Trade: B2B directory for Korea and Europe";
export const size = { width: 1200, height: 630 };
export const contentType = "image/png";

export default function Image() {
  return new ImageResponse(
    <div
      style={{
        width: "100%",
        height: "100%",
        display: "flex",
        flexDirection: "column",
        justifyContent: "center",
        padding: 96,
        gap: 28,
        color: "white",
        background: "linear-gradient(135deg, #1d4ed8 0%, #2563eb 55%, #0ea5e9 100%)",
      }}
    >
      <div style={{ fontSize: 40, opacity: 0.85 }}>Korea · Europe</div>
      <div style={{ fontSize: 104, fontWeight: 700, letterSpacing: -2 }}>Pogo Trade</div>
      <div style={{ fontSize: 44, opacity: 0.92, maxWidth: 900 }}>
        The B2B directory for finding partners and customers between Korea and Europe
      </div>
    </div>,
    size,
  );
}

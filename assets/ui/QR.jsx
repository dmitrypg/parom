import React from "react";
import { QRCodeSVG } from "qrcode.react";

export default function QR({ value, size = 240 }) {
  return <QRCodeSVG value={value} size={size} level="M" marginSize={4} />;
}

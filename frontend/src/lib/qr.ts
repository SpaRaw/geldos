import QRCode from "qrcode";

const SIZE = 192;

/** Draws `text` as a QR code and resolves with a PNG data URL. */
export async function drawQr(text: string): Promise<string> {
  return QRCode.toDataURL(text, { margin: 1, width: SIZE });
}

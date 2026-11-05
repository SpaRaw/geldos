/** Reads one QR code from the current frame of a video, or `null` if none is visible. */
export type QrDetect = (video: HTMLVideoElement) => Promise<string | null>;

interface DetectedBarcode {
  readonly rawValue: string;
}

interface BarcodeDetectorLike {
  detect: (source: HTMLVideoElement) => Promise<readonly DetectedBarcode[]>;
}

type BarcodeDetectorConstructor = new (options: {
  formats: string[];
}) => BarcodeDetectorLike;

declare global {
  interface Window {
    BarcodeDetector?: BarcodeDetectorConstructor;
  }
}

async function zxingDetector(): Promise<QrDetect> {
  // Own chunk: only devices without BarcodeDetector download it.
  const { BrowserQRCodeReader } = await import("@zxing/browser");
  const reader = new BrowserQRCodeReader();
  const canvas = document.createElement("canvas");

  const read = (video: HTMLVideoElement): string | null => {
    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;
    const context = canvas.getContext("2d");

    if (context === null || canvas.width === 0) {
      return null;
    }

    context.drawImage(video, 0, 0);

    try {
      return reader.decodeFromCanvas(canvas).getText();
    } catch {
      // zxing throws when no code is in the frame.
      return null;
    }
  };

  return async (video) => Promise.resolve(read(video));
}

/** Native `BarcodeDetector` when available, else lazy-loaded `@zxing/browser`. */
export async function createQrDetector(): Promise<QrDetect> {
  if (typeof window.BarcodeDetector === "function") {
    const detector = new window.BarcodeDetector({ formats: ["qr_code"] });

    return async (video) => {
      const [first] = await detector.detect(video);

      return first?.rawValue ?? null;
    };
  }

  return await zxingDetector();
}

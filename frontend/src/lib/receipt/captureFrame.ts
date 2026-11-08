const JPEG_QUALITY = 0.92;

/** Encodes a canvas. The result stays in memory on the device (OCR-01). */
export async function canvasToBlob(
  canvas: HTMLCanvasElement,
  type: "image/jpeg" | "image/png",
): Promise<Blob> {
  return new Promise((resolve, reject) => {
    canvas.toBlob(
      (blob) => {
        if (blob === null) {
          reject(new Error("The canvas could not be encoded."));
        } else {
          resolve(blob);
        }
      },
      type,
      JPEG_QUALITY,
    );
  });
}

/** Grabs the current frame of the live camera view as a JPEG. */
export async function captureFrame(video: HTMLVideoElement): Promise<Blob> {
  const canvas = document.createElement("canvas");
  canvas.width = video.videoWidth;
  canvas.height = video.videoHeight;
  const context = canvas.getContext("2d");
  if (context === null) {
    throw new Error("This browser has no 2D canvas.");
  }
  context.drawImage(video, 0, 0);

  return canvasToBlob(canvas, "image/jpeg");
}

const JPEG_QUALITY = 0.92;

/** Grabs the current frame of the live camera view as a JPEG. It stays in memory on the device (OCR-01). */
export async function captureFrame(video: HTMLVideoElement): Promise<Blob> {
  const canvas = document.createElement("canvas");
  canvas.width = video.videoWidth;
  canvas.height = video.videoHeight;
  const context = canvas.getContext("2d");
  if (context === null) {
    throw new Error("This browser has no 2D canvas.");
  }
  context.drawImage(video, 0, 0);

  return new Promise((resolve, reject) => {
    canvas.toBlob(
      (blob) => {
        if (blob === null) {
          reject(new Error("The camera frame could not be encoded."));
        } else {
          resolve(blob);
        }
      },
      "image/jpeg",
      JPEG_QUALITY,
    );
  });
}

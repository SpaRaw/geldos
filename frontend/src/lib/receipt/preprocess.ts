/**
 * Longest side the photo is scaled to, down or up: receipt text then has the size Tesseract reads best. Measured on
 * real and degraded receipt photos (#256): small camera frames read far better scaled up to this size.
 */
const TARGET_SIDE = 2000;
const CHANNELS = 4;
// ITU-R BT.601 luma weights.
const RED = 0.299;
const GREEN = 0.587;
const BLUE = 0.114;

/**
 * Grayscale by brightness, in place; alpha stays as it is. The contrast step is Tesseract's adaptive (Sauvola)
 * threshold (`RECEIPT_PARAMETERS`), which copes with shadows and uneven light where a global stretch does nothing.
 */
export function toGrayscale(pixels: Uint8ClampedArray): void {
  // A photo has millions of pixels: a plain loop, no array copies.
  for (let index = 0; index < pixels.length; index += CHANNELS) {
    pixels.fill(
      RED * (pixels[index] ?? 0) +
        GREEN * (pixels[index + 1] ?? 0) +
        BLUE * (pixels[index + 2] ?? 0),
      index,
      index + 3,
    );
  }
}

/** The image size with its longest side at `TARGET_SIDE`. */
export function scaledSize(
  width: number,
  height: number,
): { width: number; height: number } {
  const scale = TARGET_SIDE / Math.max(width, height, 1);

  return {
    width: Math.round(width * scale),
    height: Math.round(height * scale),
  };
}

/**
 * Decodes the photo (EXIF rotation applied by the browser), scales it and turns it gray for OCR.
 * Everything happens on the device; the image is never uploaded (OCR-01, OCR-06).
 */
export async function prepareImage(image: Blob): Promise<HTMLCanvasElement> {
  const bitmap = await createImageBitmap(image);
  const size = scaledSize(bitmap.width, bitmap.height);
  const canvas = document.createElement("canvas");
  canvas.width = size.width;
  canvas.height = size.height;
  const context = canvas.getContext("2d");
  if (context === null) {
    bitmap.close();
    throw new Error("This browser has no 2D canvas.");
  }

  context.imageSmoothingQuality = "high";
  context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
  bitmap.close();
  const pixels = context.getImageData(0, 0, canvas.width, canvas.height);
  toGrayscale(pixels.data);
  context.putImageData(pixels, 0, 0);

  return canvas;
}

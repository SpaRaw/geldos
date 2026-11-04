/** Longest side after downscaling: enough detail for receipt text, small enough for phones. */
const MAX_SIDE = 2000;
const CHANNELS = 4;
// ITU-R BT.601 luma weights.
const RED = 0.299;
const GREEN = 0.587;
const BLUE = 0.114;
const WHITE = 255;

/**
 * Grayscale plus a linear contrast stretch, in place: the darkest pixel becomes black, the brightest white.
 * Faded thermal paper reads much better this way. Alpha stays as it is.
 */
export function enhanceContrast(pixels: Uint8ClampedArray): void {
  // A photo has millions of pixels: loops and a typed array, no spread into Math.min/max.
  const luma = new Float32Array(pixels.length / CHANNELS);
  let darkest = Infinity;
  let brightest = -Infinity;
  for (let pixel = 0; pixel < luma.length; pixel += 1) {
    const index = pixel * CHANNELS;
    const value =
      RED * (pixels[index] ?? 0) +
      GREEN * (pixels[index + 1] ?? 0) +
      BLUE * (pixels[index + 2] ?? 0);
    luma[pixel] = value;
    darkest = Math.min(darkest, value);
    brightest = Math.max(brightest, value);
  }
  const range = brightest - darkest;
  if (range <= 0) {
    return;
  }

  luma.forEach((value, pixel) => {
    const gray = ((value - darkest) / range) * WHITE;
    pixels.fill(gray, pixel * CHANNELS, pixel * CHANNELS + 3);
  });
}

/** The image size after downscaling to `MAX_SIDE`; small images keep their size. */
export function scaledSize(
  width: number,
  height: number,
): { width: number; height: number } {
  const scale = Math.min(1, MAX_SIDE / Math.max(width, height));

  return {
    width: Math.round(width * scale),
    height: Math.round(height * scale),
  };
}

/**
 * Decodes the photo (EXIF rotation applied by the browser), scales it down and enhances it for OCR.
 * Everything happens on the device; the image is never uploaded (OCR-01).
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

  context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
  bitmap.close();
  const pixels = context.getImageData(0, 0, canvas.width, canvas.height);
  enhanceContrast(pixels.data);
  context.putImageData(pixels, 0, 0);

  return canvas;
}

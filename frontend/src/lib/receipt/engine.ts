import { createWorker, OEM, type WorkerOptions } from "tesseract.js";
import { simd } from "wasm-feature-detect";

/**
 * Engine and language data are served by the app itself (`vite/ocrAssets.ts`) and precached by the service worker,
 * so OCR works offline and nothing is fetched from a CDN (OCR-01).
 */
const ASSETS = `${import.meta.env.BASE_URL}ocr`;

/** Receipts are German or English (OCR decision 2026-11-04). */
const LANGUAGES = ["deu", "eng"];

/** Tesseract options for the self-hosted files. Devices without WebAssembly SIMD get the slower plain core. */
export function engineOptions(withSimd: boolean): Partial<WorkerOptions> {
  return {
    workerPath: `${ASSETS}/worker.min.js`,
    corePath: `${ASSETS}/tesseract-core-${withSimd ? "simd-lstm" : "lstm"}.wasm.js`,
    langPath: ASSETS,
    // The CSP allows workers from 'self' only, not blob: URLs.
    workerBlobURL: false,
    // The service worker caches the language data already.
    cacheMethod: "none",
    gzip: true,
  };
}

/**
 * Recognizes the text of a prepared image in a Web Worker. A fresh engine per scan is stopped right after,
 * so its memory (~100 MB) does not stay on a phone. Unit tests mock this module; the E2E journey runs it.
 */
export async function recognizeText(image: HTMLCanvasElement): Promise<string> {
  const worker = await createWorker(
    LANGUAGES,
    OEM.LSTM_ONLY,
    engineOptions(await simd()),
  );

  try {
    const { data } = await worker.recognize(image);

    return data.text;
  } finally {
    await worker.terminate();
  }
}

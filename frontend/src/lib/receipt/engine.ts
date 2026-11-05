import {
  createWorker,
  OEM,
  PSM,
  type WorkerOptions,
  type WorkerParams,
} from "tesseract.js";
import { simd } from "wasm-feature-detect";

/**
 * Engine and language data are served by the app itself (`vite/ocrAssets.ts`) and precached by the service worker,
 * so OCR works offline and nothing is fetched from a CDN (OCR-01).
 */
const ASSETS = `${import.meta.env.BASE_URL}ocr`;

/** Receipts are German or English (OCR decision 2026-11-04). */
const LANGUAGES = ["deu", "eng"];

/**
 * Recognition settings for receipt photos, measured on real and degraded photos (#256): field hit rate rose from
 * 44 % to 96 % together with the parser.
 */
export const RECEIPT_PARAMETERS: Partial<WorkerParams> = {
  // One block of rows: a label and its price stay on one line. Automatic layout splits a receipt into a column of
  // labels and a column of prices, so `SUMME` lost its amount.
  tessedit_pageseg_mode: PSM.SINGLE_BLOCK,
  // Wide gaps stay wide, so the parser can tell columns (date | time) apart.
  preserve_interword_spaces: "1",
  // Sauvola: a local threshold that keeps text readable under shadows, uneven light and on faded thermal paper,
  // where the default global Otsu threshold turns half the receipt black.
  thresholding_method: "2",
};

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

/** The part of a Tesseract worker a scan uses. */
export interface TextReader {
  readonly setParameters: (params: Partial<WorkerParams>) => Promise<unknown>;
  readonly recognize: (
    image: HTMLCanvasElement,
  ) => Promise<{ readonly data: { readonly text: string } }>;
  readonly terminate: () => Promise<unknown>;
}

/** Reads one receipt with the receipt settings, then stops the reader so its memory is freed. */
export async function readReceipt(
  reader: TextReader,
  image: HTMLCanvasElement,
): Promise<string> {
  try {
    await reader.setParameters(RECEIPT_PARAMETERS);
    const { data } = await reader.recognize(image);

    return data.text;
  } finally {
    await reader.terminate();
  }
}

/**
 * Recognizes the text of a prepared image in a Web Worker. A fresh engine per scan is stopped right after,
 * so its memory (~100 MB) does not stay on a phone. Unit tests mock this module; the E2E journey runs it.
 */
export async function recognizeText(image: HTMLCanvasElement): Promise<string> {
  return readReceipt(
    await createWorker(LANGUAGES, OEM.LSTM_ONLY, engineOptions(await simd())),
    image,
  );
}

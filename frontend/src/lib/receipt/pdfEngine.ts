import {
  getDocument,
  GlobalWorkerOptions,
} from "pdfjs-dist/legacy/build/pdf.mjs";

import { canvasToBlob } from "@/lib/receipt/captureFrame";
import type { PdfTextItem } from "@/lib/receipt/pdfText";

/**
 * The only pdf.js caller. Self-hosted like Tesseract (`vite/ocrAssets.ts`), precached by the service worker, so PDFs
 * are read offline and nothing leaves the device (OCR-01). The legacy build also runs on older phones.
 */
const ASSETS = `${import.meta.env.BASE_URL}ocr/`;
GlobalWorkerOptions.workerSrc = `${ASSETS}pdf.worker.min.js`;

/** Longest side of a rendered page: the same size the OCR pipeline works with. */
const RENDER_SIDE = 2000;

/** Far above any receipt scan (A4 at 600 dpi has 35 megapixels), and it stops an image bomb. */
const MAX_IMAGE_PIXELS = 50_000_000;

/** An opened PDF. Pages count from 1. */
export interface PdfFile {
  readonly pageCount: number;
  readonly textOf: (page: number) => Promise<PdfTextItem[]>;
  readonly render: (page: number) => Promise<Blob>;
  readonly close: () => Promise<void>;
}

/** Opens a PDF in a Web Worker. A PDF is untrusted input: an image too large for a phone is not decoded. */
export async function openPdf(file: Blob): Promise<PdfFile> {
  const task = getDocument({
    data: new Uint8Array(await file.arrayBuffer()),
    maxImageSize: MAX_IMAGE_PIXELS,
    wasmUrl: ASSETS,
  });
  const pdf = await task.promise.catch(async (error: unknown) => {
    // A broken or locked file: stop the worker, or every retry leaves one behind.
    await task.destroy();
    throw error;
  });

  return {
    pageCount: pdf.numPages,
    textOf: async (number) => {
      const page = await pdf.getPage(number);
      const { items } = await page.getTextContent();

      return items.flatMap((item) => {
        if (!("str" in item)) {
          return [];
        }
        const transform: readonly unknown[] = item.transform;

        return [
          {
            text: item.str,
            x: Number(transform[4]),
            y: Number(transform[5]),
            width: item.width,
            height:
              item.height > 0 ? item.height : Math.abs(Number(transform[3])),
          },
        ];
      });
    },
    render: async (number) => {
      const page = await pdf.getPage(number);
      const { width, height } = page.getViewport({ scale: 1 });
      const viewport = page.getViewport({
        scale: RENDER_SIDE / Math.max(width, height, 1),
      });
      const canvas = document.createElement("canvas");
      canvas.width = Math.round(viewport.width);
      canvas.height = Math.round(viewport.height);
      await page.render({ canvas, viewport }).promise;

      // Lossless: text on a rendered page is sharp, and OCR may read it.
      const image = await canvasToBlob(canvas, "image/png");
      // Frees the pixels now: a phone holds few canvases of this size.
      canvas.width = 0;

      return image;
    },
    close: async () => task.destroy(),
  };
}

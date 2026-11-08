import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";

import type { Plugin } from "vite";

const nodeModules = fileURLToPath(new URL("../node_modules/", import.meta.url));

/**
 * OCR files served under `ocr/` (OCR-01): the Tesseract worker, the WebAssembly core (SIMD and a plain fallback),
 * the German and English language data (`4.0.0_best_int`: small, LSTM only) and the pdf.js worker. The worker keeps a
 * `.js` name, so every web server sends it with a JavaScript type. The small pdf.js decoders read office scans
 * (JBIG2, JPEG 2000) and colour profiles.
 */
export const OCR_ASSETS: Readonly<Record<string, string>> = {
  "worker.min.js": "tesseract.js/dist/worker.min.js",
  "pdf.worker.min.js": "pdfjs-dist/legacy/build/pdf.worker.min.mjs",
  "jbig2.wasm": "pdfjs-dist/wasm/jbig2.wasm",
  "openjpeg.wasm": "pdfjs-dist/wasm/openjpeg.wasm",
  "qcms_bg.wasm": "pdfjs-dist/wasm/qcms_bg.wasm",
  "tesseract-core-simd-lstm.wasm.js":
    "tesseract.js-core/tesseract-core-simd-lstm.wasm.js",
  "tesseract-core-lstm.wasm.js":
    "tesseract.js-core/tesseract-core-lstm.wasm.js",
  "deu.traineddata.gz":
    "@tesseract.js-data/deu/4.0.0_best_int/deu.traineddata.gz",
  "eng.traineddata.gz":
    "@tesseract.js-data/eng/4.0.0_best_int/eng.traineddata.gz",
};

/** The language data is fetched as plain bytes; Tesseract unzips it itself, so no `Content-Encoding`. */
function contentType(name: string): string {
  return name.endsWith(".js") ? "text/javascript" : "application/octet-stream";
}

function read(name: string): Buffer | null {
  const source = OCR_ASSETS[name];

  return source === undefined ? null : readFileSync(nodeModules + source);
}

/** Copies the OCR files from node_modules into the build and serves them in dev. No CDN is involved. */
export function ocrAssets(): Plugin {
  return {
    name: "geldos-ocr-assets",
    configureServer(server) {
      server.middlewares.use("/ocr", (request, response, next) => {
        const name =
          (request.url ?? "").replace(/^\//u, "").split("?")[0] ?? "";
        const file = read(name);
        if (file === null) {
          next();

          return;
        }
        response.setHeader("Content-Type", contentType(name));
        response.end(file);
      });
    },
    generateBundle() {
      for (const name of Object.keys(OCR_ASSETS)) {
        const file = read(name);
        if (file !== null) {
          this.emitFile({
            type: "asset",
            fileName: `ocr/${name}`,
            source: file,
          });
        }
      }
    },
  };
}

import { engineOptions } from "@/lib/receipt/engine";

describe(engineOptions, () => {
  it("loads the self-hosted SIMD engine in a same-origin worker", () => {
    expect(engineOptions(true)).toStrictEqual({
      workerPath: "/ocr/worker.min.js",
      corePath: "/ocr/tesseract-core-simd-lstm.wasm.js",
      langPath: "/ocr",
      workerBlobURL: false,
      cacheMethod: "none",
      gzip: true,
    });
  });

  it("falls back to the plain core without SIMD", () => {
    expect(engineOptions(false).corePath).toBe(
      "/ocr/tesseract-core-lstm.wasm.js",
    );
  });
});

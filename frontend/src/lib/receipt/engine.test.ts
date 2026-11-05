import {
  engineOptions,
  readReceipt,
  RECEIPT_PARAMETERS,
  type TextReader,
} from "@/lib/receipt/engine";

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

describe(readReceipt, () => {
  it("reads receipt rows as one block with adaptive thresholding, then stops the reader", async () => {
    const calls: string[] = [];
    const reader: TextReader = {
      setParameters: async () => {
        calls.push("setParameters");

        return Promise.resolve(null);
      },
      recognize: async () => {
        calls.push("recognize");

        return Promise.resolve({ data: { text: "SUMME 1,00" } });
      },
      terminate: async () => {
        calls.push("terminate");

        return Promise.resolve(null);
      },
    };
    const setParameters = vi.spyOn(reader, "setParameters");
    const recognize = vi.spyOn(reader, "recognize");
    const canvas = document.createElement("canvas");

    await expect(readReceipt(reader, canvas)).resolves.toBe("SUMME 1,00");

    expect(RECEIPT_PARAMETERS).toStrictEqual({
      tessedit_pageseg_mode: "6",
      preserve_interword_spaces: "1",
      thresholding_method: "2",
    });
    expect(setParameters).toHaveBeenCalledExactlyOnceWith(RECEIPT_PARAMETERS);
    expect(recognize).toHaveBeenCalledExactlyOnceWith(canvas);
    expect(calls).toStrictEqual(["setParameters", "recognize", "terminate"]);
  });

  it("stops the reader when reading fails", async () => {
    const terminate = vi.fn(async () => Promise.resolve(null));
    const reader: TextReader = {
      setParameters: async () => Promise.resolve(null),
      recognize: async () => Promise.reject(new Error("out of memory")),
      terminate,
    };

    await expect(
      readReceipt(reader, document.createElement("canvas")),
    ).rejects.toThrow("out of memory");
    expect(terminate).toHaveBeenCalledExactlyOnceWith();
  });
});

import {
  prepareImage,
  scaledSize,
  toGrayscale,
} from "@/lib/receipt/preprocess";

describe(toGrayscale, () => {
  it("turns pixels gray by their brightness and keeps alpha", () => {
    // Two RGBA pixels: dark blue-ish and orange, one half transparent.
    const pixels = new Uint8ClampedArray([40, 60, 80, 255, 200, 100, 50, 128]);

    toGrayscale(pixels);

    expect([...pixels]).toStrictEqual([56, 56, 56, 255, 124, 124, 124, 128]);
  });

  it("handles a full-size photo without exceeding the call stack", () => {
    const pixels = new Uint8ClampedArray(2000 * 1500 * 4).fill(200);
    pixels.set([10, 10, 10, 255], 0);

    toGrayscale(pixels);

    expect([...pixels.subarray(0, 8)]).toStrictEqual([
      10, 10, 10, 255, 200, 200, 200, 200,
    ]);
  });
});

describe(scaledSize, () => {
  it("scales a large photo down to 2000 px on its longest side", () => {
    expect(scaledSize(4000, 3000)).toStrictEqual({ width: 2000, height: 1500 });
    expect(scaledSize(1000, 5000)).toStrictEqual({ width: 400, height: 2000 });
  });

  it("scales a small camera frame up, so its text is large enough to read", () => {
    expect(scaledSize(480, 640)).toStrictEqual({ width: 1500, height: 2000 });
    expect(scaledSize(1000, 500)).toStrictEqual({ width: 2000, height: 1000 });
  });
});

// Drawing itself needs a real canvas (jsdom has none); the E2E receipt journey covers it in Chromium.
describe(prepareImage, () => {
  it("fails and frees the bitmap when the browser has no 2D canvas", async () => {
    const close = vi.fn();
    vi.stubGlobal(
      "createImageBitmap",
      vi.fn(async () => Promise.resolve({ width: 1, height: 1, close })),
    );
    vi.spyOn(HTMLCanvasElement.prototype, "getContext").mockReturnValue(null);

    await expect(prepareImage(new Blob(["x"]))).rejects.toThrow("2D canvas");
    expect(close).toHaveBeenCalledExactlyOnceWith();
  });
});

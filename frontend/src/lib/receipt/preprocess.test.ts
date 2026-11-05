import {
  enhanceContrast,
  prepareImage,
  scaledSize,
} from "@/lib/receipt/preprocess";

describe(enhanceContrast, () => {
  it("turns pixels gray and stretches the brightness to the full range", () => {
    // Two RGBA pixels: dark blue-ish and light gray, both opaque.
    const pixels = new Uint8ClampedArray([40, 60, 80, 255, 200, 200, 200, 128]);

    enhanceContrast(pixels);

    expect([...pixels]).toStrictEqual([0, 0, 0, 255, 255, 255, 255, 128]);
  });

  it("handles a full-size photo without exceeding the call stack", () => {
    const pixels = new Uint8ClampedArray(2000 * 1500 * 4).fill(200);
    pixels.set([10, 10, 10, 255], 0);

    enhanceContrast(pixels);

    expect([...pixels.subarray(0, 8)]).toStrictEqual([
      0, 0, 0, 255, 255, 255, 255, 200,
    ]);
  });

  it("leaves a flat image unchanged instead of dividing by zero", () => {
    const pixels = new Uint8ClampedArray([90, 90, 90, 255, 90, 90, 90, 255]);

    enhanceContrast(pixels);

    expect([...pixels]).toStrictEqual([90, 90, 90, 255, 90, 90, 90, 255]);
  });
});

describe(scaledSize, () => {
  it("scales a large photo down to 2000 px on its longest side", () => {
    expect(scaledSize(4000, 3000)).toStrictEqual({ width: 2000, height: 1500 });
    expect(scaledSize(1000, 5000)).toStrictEqual({ width: 400, height: 2000 });
  });

  it("keeps a small image at its size", () => {
    expect(scaledSize(800, 600)).toStrictEqual({ width: 800, height: 600 });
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

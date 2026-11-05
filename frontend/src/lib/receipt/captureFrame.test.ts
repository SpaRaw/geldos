import { captureFrame } from "@/lib/receipt/captureFrame";

// Drawing needs a real canvas (jsdom has none); the E2E camera journey covers it in Chromium.
describe(captureFrame, () => {
  it("fails when the browser has no 2D canvas", async () => {
    vi.spyOn(HTMLCanvasElement.prototype, "getContext").mockReturnValue(null);

    await expect(captureFrame(document.createElement("video"))).rejects.toThrow(
      "2D canvas",
    );
  });
});

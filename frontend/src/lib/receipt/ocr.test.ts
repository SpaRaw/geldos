import { recognizeText } from "@/lib/receipt/engine";
import { scanReceipt } from "@/lib/receipt/ocr";
import { prepareImage } from "@/lib/receipt/preprocess";

vi.mock(import("@/lib/receipt/engine"));
vi.mock(import("@/lib/receipt/preprocess"));

describe(scanReceipt, () => {
  it("recognizes the prepared image and parses the text", async () => {
    const canvas = document.createElement("canvas");
    vi.mocked(prepareImage).mockResolvedValue(canvas);
    vi.mocked(recognizeText).mockResolvedValue("Kiosk\nSUMME 2,50\n01.11.2026");
    const image = new Blob(["photo"]);

    const fields = await scanReceipt(image, new Date(2026, 10, 4));

    expect(fields).toStrictEqual({
      merchant: "Kiosk",
      totalCents: 250,
      bookedOn: "2026-11-01",
      cardDigits: null,
    });
    expect(prepareImage).toHaveBeenCalledExactlyOnceWith(image);
    expect(recognizeText).toHaveBeenCalledExactlyOnceWith(canvas);
  });
});

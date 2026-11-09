import { recognizeText } from "@/lib/receipt/engine";
import { MAX_PDF_BYTES, scanPdf } from "@/lib/receipt/pdf";
import { openPdf, type PdfFile } from "@/lib/receipt/pdfEngine";
import type { PdfTextItem } from "@/lib/receipt/pdfText";
import { prepareImage } from "@/lib/receipt/preprocess";

vi.mock(import("@/lib/receipt/pdfEngine"), () => ({ openPdf: vi.fn() }));
vi.mock(import("@/lib/receipt/engine"));
vi.mock(import("@/lib/receipt/preprocess"));

const today = new Date(2026, 10, 8);
const preview = new Blob(["page"], { type: "image/png" });

function row(text: string, y: number): PdfTextItem {
  return { text, x: 10, y, width: text.length * 5, height: 10 };
}

/** A fake PDF whose pages hold the given lines. */
function pdfOf(pages: readonly (readonly string[])[]): PdfFile {
  return {
    pageCount: pages.length,
    textOf: vi.fn(async (page: number) =>
      Promise.resolve(
        (pages[page - 1] ?? []).map((line, index) =>
          row(line, 500 - index * 20),
        ),
      ),
    ),
    render: vi.fn(async () => Promise.resolve(preview)),
    close: vi.fn(async () => Promise.resolve()),
  };
}

const pdfFile = new Blob(["%PDF-"], { type: "application/pdf" });

describe(scanPdf, () => {
  it("reads a digital receipt from its text, without OCR", async () => {
    const pdf = pdfOf([["REWE Markt GmbH", "SUMME EUR 12,30", "03.11.2026"]]);
    vi.mocked(openPdf).mockResolvedValue(pdf);

    await expect(scanPdf(pdfFile, today)).resolves.toStrictEqual({
      merchant: "REWE Markt GmbH",
      totalCents: 1230,
      bookedOn: "2026-11-03",
      cardDigits: null,
      image: preview,
    });
    expect(recognizeText).not.toHaveBeenCalled();
    expect(pdf.render).toHaveBeenCalledExactlyOnceWith(1);
    expect(pdf.close).toHaveBeenCalledExactlyOnceWith();
  });

  it("reads all pages, a long receipt has its total on the last one", async () => {
    vi.mocked(openPdf).mockResolvedValue(
      pdfOf([
        ["REWE", "Brot 2,49"],
        ["SUMME 2,49", "03.11.2026"],
      ]),
    );

    await expect(scanPdf(pdfFile, today)).resolves.toMatchObject({
      merchant: "REWE",
      totalCents: 249,
      bookedOn: "2026-11-03",
      cardDigits: null,
    });
  });

  it("runs OCR on the rendered pages when the PDF has no usable text", async () => {
    const canvas = document.createElement("canvas");
    const pdf = pdfOf([[], []]);
    vi.mocked(openPdf).mockResolvedValue(pdf);
    vi.mocked(prepareImage).mockResolvedValue(canvas);
    vi.mocked(recognizeText)
      .mockResolvedValueOnce("Kiosk\nBrot 2,49")
      .mockResolvedValueOnce("SUMME 2,49\n01.11.2026");

    await expect(scanPdf(pdfFile, today)).resolves.toStrictEqual({
      merchant: "Kiosk",
      totalCents: 249,
      bookedOn: "2026-11-01",
      cardDigits: null,
      image: preview,
    });
    expect(prepareImage).toHaveBeenCalledTimes(2);
    expect(recognizeText).toHaveBeenCalledTimes(2);
  });

  it("reads only the first pages of a long document", async () => {
    const pdf = pdfOf(Array.from({ length: 50 }, () => []));
    vi.mocked(openPdf).mockResolvedValue(pdf);
    vi.mocked(prepareImage).mockResolvedValue(document.createElement("canvas"));
    vi.mocked(recognizeText).mockResolvedValue("");

    await scanPdf(pdfFile, today);

    expect(pdf.textOf).toHaveBeenCalledTimes(5);
    expect(recognizeText).toHaveBeenCalledTimes(3);
  });

  it("refuses a file that is too large before opening it", async () => {
    const huge = new Blob([new Uint8Array(MAX_PDF_BYTES + 1)]);
    vi.mocked(openPdf).mockClear();

    await expect(scanPdf(huge, today)).rejects.toThrow("too large");
    expect(openPdf).not.toHaveBeenCalled();
  });

  it("closes the PDF when reading fails", async () => {
    const pdf = pdfOf([["REWE"]]);
    vi.mocked(pdf.textOf).mockRejectedValue(new Error("broken"));
    vi.mocked(openPdf).mockResolvedValue(pdf);

    await expect(scanPdf(pdfFile, today)).rejects.toThrow("broken");
    expect(pdf.close).toHaveBeenCalledExactlyOnceWith();
  });
});

import { recognizeText } from "@/lib/receipt/engine";
import { parseReceipt } from "@/lib/receipt/parseReceipt";
import { openPdf, type PdfFile } from "@/lib/receipt/pdfEngine";
import { textOfPdfItems } from "@/lib/receipt/pdfText";
import { prepareImage } from "@/lib/receipt/preprocess";
import type { ReceiptScan } from "@/lib/receipt/scan";

/** Far above any receipt, and small enough for a phone to hold in memory. */
export const MAX_PDF_BYTES = 20 * 1024 * 1024;
/** A receipt has few pages; the rest of a long document is not read. */
const MAX_TEXT_PAGES = 5;
/** OCR takes seconds per page on a phone, so it reads fewer pages. */
const MAX_OCR_PAGES = 3;

function pagesOf(pdf: PdfFile, limit: number): number[] {
  return Array.from(
    { length: Math.min(pdf.pageCount, limit) },
    (_, index) => index + 1,
  );
}

async function textOf(pdf: PdfFile): Promise<string> {
  const pages = await Promise.all(
    pagesOf(pdf, MAX_TEXT_PAGES).map(async (page) => pdf.textOf(page)),
  );

  return pages.map((items) => textOfPdfItems(items)).join("\n");
}

/** One page after the other: each OCR run takes about 100 MB on the phone. */
async function ocrOf(pdf: PdfFile): Promise<string> {
  const texts: string[] = [];
  for (const page of pagesOf(pdf, MAX_OCR_PAGES)) {
    texts.push(await recognizeText(await prepareImage(await pdf.render(page))));
  }

  return texts.join("\n");
}

/**
 * Reads a receipt PDF on the device (OCR-02). A digital receipt holds the exact text, so it needs no OCR. Without a
 * usable text layer (a scan, or text that names no total), the rendered pages go through OCR like a photo.
 * The first page is the preview while the user checks (OCR-04). Nothing is uploaded (OCR-01).
 */
export async function scanPdf(
  file: Blob,
  today: Date = new Date(),
): Promise<ReceiptScan> {
  if (file.size > MAX_PDF_BYTES) {
    throw new Error("This PDF is too large.");
  }
  const pdf = await openPdf(file);

  try {
    const fields = parseReceipt(await textOf(pdf), today);

    return {
      ...(fields.totalCents === null
        ? parseReceipt(await ocrOf(pdf), today)
        : fields),
      image: await pdf.render(1),
    };
  } finally {
    await pdf.close();
  }
}

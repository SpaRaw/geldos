import type { ReceiptFields } from "@/lib/receipt/parseReceipt";

/** A scanned receipt: what OCR read plus the image, kept in memory for the preview while the user checks (OCR-04). */
export interface ReceiptScan extends ReceiptFields {
  readonly image: Blob;
}

/** Whether a chosen file is a PDF. Some file pickers leave the type empty, so the file name counts too. */
export function isPdf(file: Blob): boolean {
  return (
    file.type === "application/pdf" ||
    (file instanceof File && file.name.toLowerCase().endsWith(".pdf"))
  );
}

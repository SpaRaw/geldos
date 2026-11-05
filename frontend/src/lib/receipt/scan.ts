import type { ReceiptFields } from "@/lib/receipt/parseReceipt";

/** A scanned receipt: what OCR read plus the image, kept in memory for the preview while the user checks (OCR-04). */
export interface ReceiptScan extends ReceiptFields {
  readonly image: Blob;
}

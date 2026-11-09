import type { ReceiptScan } from "@/lib/receipt/scan";

/** What a new group entry starts with when a scanned card matched (OCR-07). */
export interface SharedExpensePreset {
  readonly scan: ReceiptScan;
  /** The scanned card is the pot's, so the pot is the payer. */
  readonly fromPot: boolean;
}

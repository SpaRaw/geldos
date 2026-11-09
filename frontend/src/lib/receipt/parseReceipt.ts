import { cardDigitsOf } from "@/lib/receipt/receiptCard";
import { dateOf } from "@/lib/receipt/receiptDate";
import { merchantOf } from "@/lib/receipt/receiptMerchant";
import { linesOf } from "@/lib/receipt/receiptText";
import { totalOf } from "@/lib/receipt/receiptTotal";

/** What OCR-03 reads from a receipt. `null` means the value was not recognized and the user fills it in (OCR-04). */
export interface ReceiptFields {
  readonly merchant: string | null;
  readonly totalCents: number | null;
  /** `YYYY-MM-DD`. */
  readonly bookedOn: string | null;
  /** OCR-07: the last 4 digits of a masked card number. It stays on the device. */
  readonly cardDigits: string | null;
}

/**
 * Reads merchant, total and date from the OCR text of a receipt photo, German or English. Pure heuristics that
 * tolerate typical OCR noise, so the user always checks the result before saving (OCR-04).
 */
export function parseReceipt(text: string, today: Date): ReceiptFields {
  const lines = linesOf(text);

  return {
    merchant: merchantOf(lines),
    totalCents: totalOf(lines),
    bookedOn: dateOf(lines, today),
    cardDigits: cardDigitsOf(lines),
  };
}

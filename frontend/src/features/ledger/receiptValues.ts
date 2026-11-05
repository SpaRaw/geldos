import { centsToInput, todayIso } from "@/features/savings/schemas";
import type { SupportedLanguage } from "@/i18n";
import type { ReceiptFields } from "@/lib/receipt/parseReceipt";

/** Form values from a scanned receipt (OCR-03, OCR-04): what was not read stays empty, the date falls back to today. */
export interface ReceiptFormValues {
  readonly amount_cents: string;
  readonly description: string;
  readonly booked_on: string;
}

export function receiptValues(
  scan: ReceiptFields,
  lang: SupportedLanguage,
): ReceiptFormValues {
  return {
    amount_cents:
      scan.totalCents === null ? "" : centsToInput(scan.totalCents, lang),
    description: scan.merchant ?? "",
    booked_on: scan.bookedOn ?? todayIso(),
  };
}

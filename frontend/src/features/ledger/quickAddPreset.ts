import { receiptValues } from "@/features/ledger/receiptValues";
import {
  paymentDefaults,
  repeatDefaults,
  type FormType,
  type TransactionInputValues,
} from "@/features/ledger/schemas";
import { todayIso } from "@/features/savings/schemas";
import type { SupportedLanguage } from "@/i18n";
import type { ReceiptScan } from "@/lib/receipt/scan";

/** What the quick-add sheet starts with, besides its plain defaults. */
export interface QuickAddPreset {
  readonly type?: FormType | undefined;
  readonly accountId?: number | undefined;
  readonly toAccountId?: number | undefined;
  /** A receipt scanned on the dashboard (OCR-05): its values prefill the expense. */
  readonly scan?: ReceiptScan | undefined;
  /** `accountId` was chosen by the card digits of `scan` (OCR-07). */
  readonly cardMatched?: boolean | undefined;
  /** The card of `scan` that `accountId` has: quick add pays with it (TRA-06). */
  readonly cardDigits?: string | undefined;
}

function idText(id: number | undefined): string {
  return id === undefined ? "" : String(id);
}

/** Form values of a fresh sheet. Without `preset.accountId` the main account is chosen once the accounts are loaded. */
export function quickAddDefaults(
  preset: QuickAddPreset | undefined,
  lang: SupportedLanguage,
): TransactionInputValues {
  const scanned =
    preset?.scan === undefined
      ? { amount_cents: "", booked_on: todayIso(), description: "" }
      : receiptValues(preset.scan, lang);

  return {
    type: preset?.type ?? "expense",
    ...scanned,
    category_id: null,
    ...(preset?.cardDigits === undefined
      ? paymentDefaults
      : { payment_method: "card", card_digits: preset.cardDigits }),
    account_id: idText(preset?.accountId),
    to_account_id: idText(preset?.toAccountId),
    ...repeatDefaults,
  };
}

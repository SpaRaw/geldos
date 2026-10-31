import {
  repeatDefaults,
  type FormType,
  type TransactionInputValues,
} from "@/features/ledger/schemas";
import { todayIso } from "@/features/savings/schemas";

/** What the quick-add sheet starts with, besides its plain defaults. */
export interface QuickAddPreset {
  readonly type?: FormType | undefined;
  readonly accountId?: number | undefined;
  readonly toAccountId?: number | undefined;
}

function idText(id: number | undefined): string {
  return id === undefined ? "" : String(id);
}

/** Form values of a fresh sheet. Without `preset.accountId` the main account is chosen once the accounts are loaded. */
export function quickAddDefaults(
  preset: QuickAddPreset | undefined,
): TransactionInputValues {
  return {
    type: preset?.type ?? "expense",
    amount_cents: "",
    booked_on: todayIso(),
    description: "",
    category_id: null,
    account_id: idText(preset?.accountId),
    to_account_id: idText(preset?.toAccountId),
    ...repeatDefaults,
  };
}

import { useState } from "react";
import { useWatch, type UseFormReturn } from "react-hook-form";

import { useCardMatch } from "@/features/ledger/useCardMatch";
import type { SharedAccount } from "@/features/shared-accounts/api";
import type { SharedExpensePreset } from "@/features/shared-accounts/expensePreset";
import type { ExpenseInputValues } from "@/features/shared-accounts/expenseSchema";
import type { ReceiptScan } from "@/lib/receipt/scan";

/** Which payer the card digits chose: the pot, or me paying from one of my accounts. */
type CardChoice =
  { readonly kind: "pot" } | { readonly kind: "account"; readonly id: string };

export interface SharedCardScan {
  readonly matchedAccountId: string | null;
  readonly potHint: boolean;
  readonly onScanned: (scan: ReceiptScan) => void;
}

/**
 * OCR-07 in the group form: my own card makes me the payer and books the mirror on that card's account (VER-05); this
 * group's pot card makes the pot the payer. A pot of another group, no hit or several hits change nothing.
 */
export function useSharedCardScan({
  form,
  account,
  meId,
  preset,
}: {
  readonly form: UseFormReturn<ExpenseInputValues>;
  readonly account: SharedAccount;
  readonly meId: number;
  readonly preset: SharedExpensePreset | undefined;
}): SharedCardScan {
  const match = useCardMatch();
  const fromPot = useWatch({ control: form.control, name: "paid_from_pot" });
  const [choice, setChoice] = useState<CardChoice | null>(
    preset?.fromPot === true ? { kind: "pot" } : null,
  );

  return {
    matchedAccountId: choice?.kind === "account" ? choice.id : null,
    potHint: choice?.kind === "pot" && fromPot,
    onScanned: (scan) => {
      setChoice(null);
      void match(scan.cardDigits).then((hit) => {
        if (hit?.kind === "account") {
          form.setValue("paid_from_pot", false);
          form.setValue("paid_by", meId);
          form.setValue("mirror_account_id", String(hit.id));
          setChoice({ kind: "account", id: String(hit.id) });
        } else if (hit?.kind === "pot" && hit.id === account.id) {
          form.setValue("mirror_account_id", "");
          form.setValue("paid_by", null);
          form.setValue("paid_from_pot", true);
          setChoice({ kind: "pot" });
        }
      });
    },
  };
}

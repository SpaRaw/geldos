import { useState } from "react";
import type { UseFormReturn } from "react-hook-form";

import { useCardMatch } from "@/features/ledger/useCardMatch";
import type { ExpenseInputValues } from "@/features/shared-accounts/expenseSchema";
import type { ReceiptScan } from "@/lib/receipt/scan";

export interface SharedCardScan {
  readonly matchedAccountId: string | null;
  readonly onScanned: (scan: ReceiptScan) => void;
}

/**
 * OCR-07 in the group form: my own card makes me the payer and books the mirror on that card's account (VER-05). No hit or several hits change
 * nothing.
 */
export function useSharedCardScan({
  form,
  meId,
}: {
  readonly form: UseFormReturn<ExpenseInputValues>;
  readonly meId: number;
}): SharedCardScan {
  const match = useCardMatch();
  const [matchedAccountId, setMatchedAccountId] = useState<string | null>(null);

  return {
    matchedAccountId,
    onScanned: (scan) => {
      setMatchedAccountId(null);
      void match(scan.cardDigits).then((hit) => {
        if (hit !== null) {
          form.setValue("payment_method", "cash");
          form.setValue("card_id", null);
          form.setValue("paid_by", meId);
          form.setValue("mirror_account_id", String(hit.id));
          setMatchedAccountId(String(hit.id));
        }
      });
    },
  };
}

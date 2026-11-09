import type { JSX } from "react";

import { SharedExpenseSheet } from "@/features/shared-accounts/SharedExpenseSheet";
import type { ReceiptScan } from "@/lib/receipt/scan";

/** A scan whose card is a pot's: the receipt and the shared account it belongs to. */
export interface PotScan {
  readonly sharedAccountId: number;
  readonly scan: ReceiptScan;
}

/** OCR-07: a scanned pot card opens a new entry of that group with the pot as payer and the read values. */
export function PotScanSheet({
  potScan,
  onClose,
}: {
  readonly potScan: PotScan | null;
  readonly onClose: () => void;
}): JSX.Element | null {
  return potScan === null ? null : (
    <SharedExpenseSheet
      accountId={potScan.sharedAccountId}
      transaction={null}
      preset={{ scan: potScan.scan, fromPot: true }}
      open
      onOpenChange={(open) => {
        if (!open) {
          onClose();
        }
      }}
    />
  );
}

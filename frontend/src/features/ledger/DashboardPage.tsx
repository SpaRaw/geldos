import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { ReceiptScanButton } from "@/components/receipt/ReceiptScanButton";
import { DashboardCategories } from "@/features/dashboard/DashboardCategories";
import { DashboardFree } from "@/features/dashboard/DashboardFree";
import { DashboardGoals } from "@/features/dashboard/DashboardGoals";
import { PotScanSheet, type PotScan } from "@/features/ledger/PotScanSheet";
import { QuickAddSheet } from "@/features/ledger/QuickAddSheet";
import { useCardMatch } from "@/features/ledger/useCardMatch";
import { useDocumentTitle } from "@/lib/hooks/useDocumentTitle";
import type { ReceiptScan } from "@/lib/receipt/scan";

/** What the dashboard scan leads to: quick add, with the account the card matched if any. */
interface PrivateScan {
  readonly scan: ReceiptScan;
  readonly accountId: number | undefined;
}

/**
 * OCR-05: scan a receipt straight from the dashboard; the quick-add sheet opens with the read values. OCR-07: a card
 * of a private account preselects it, a pot card opens that group's form with the pot as payer instead.
 */
function ScanReceipt(): JSX.Element {
  const match = useCardMatch();
  const [scan, setScan] = useState<PrivateScan | null>(null);
  const [potScan, setPotScan] = useState<PotScan | null>(null);

  return (
    <>
      <ReceiptScanButton
        onScanned={(next) => {
          void match(next.cardDigits).then((hit) => {
            if (hit?.kind === "pot") {
              setPotScan({ sharedAccountId: hit.id, scan: next });
            } else {
              setScan({ scan: next, accountId: hit?.id });
            }
          });
        }}
      />
      <QuickAddSheet
        open={scan !== null}
        onOpenChange={(open) => {
          if (!open) {
            setScan(null);
          }
        }}
        preset={
          scan === null
            ? undefined
            : {
                type: "expense",
                scan: scan.scan,
                accountId: scan.accountId,
                cardMatched: scan.accountId !== undefined,
                cardDigits:
                  scan.accountId === undefined
                    ? undefined
                    : (scan.scan.cardDigits ?? undefined),
              }
        }
      />
      <PotScanSheet
        potScan={potScan}
        onClose={() => {
          setPotScan(null);
        }}
      />
    </>
  );
}

/** Dashboard at `/`: the free money of a month (DAS-01), the receipt scan and the savings goals. The quick-add `+` lives in the app shell nav. */
export function DashboardPage(): JSX.Element {
  const { t } = useTranslation();
  useDocumentTitle(t("nav.overview"), t("app.name"));

  return (
    <section className="flex flex-col gap-4">
      <DashboardFree />
      <ScanReceipt />
      <DashboardGoals />
      <DashboardCategories />
    </section>
  );
}

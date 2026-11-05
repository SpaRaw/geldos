import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { ReceiptScanButton } from "@/components/receipt/ReceiptScanButton";
import { DashboardCategories } from "@/features/dashboard/DashboardCategories";
import { DashboardFree } from "@/features/dashboard/DashboardFree";
import { DashboardGoals } from "@/features/dashboard/DashboardGoals";
import { QuickAddSheet } from "@/features/ledger/QuickAddSheet";
import { useDocumentTitle } from "@/lib/hooks/useDocumentTitle";
import type { ReceiptScan } from "@/lib/receipt/scan";

/** OCR-05: scan a receipt straight from the dashboard; the quick-add sheet opens with the read values. */
function ScanReceipt(): JSX.Element {
  const [scan, setScan] = useState<ReceiptScan | null>(null);

  return (
    <>
      <ReceiptScanButton onScanned={setScan} />
      <QuickAddSheet
        open={scan !== null}
        onOpenChange={(open) => {
          if (!open) {
            setScan(null);
          }
        }}
        preset={scan === null ? undefined : { type: "expense", scan }}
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

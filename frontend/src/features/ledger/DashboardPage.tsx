import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { ReceiptScanButton } from "@/components/receipt/ReceiptScanButton";
import { Card, CardContent } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { useAccounts } from "@/features/accounts/queries";
import { DashboardGoals } from "@/features/dashboard/DashboardGoals";
import { QuickAddSheet } from "@/features/ledger/QuickAddSheet";
import { toSupportedLanguage } from "@/i18n";
import { useDocumentTitle } from "@/lib/hooks/useDocumentTitle";
import { formatCents } from "@/lib/money";
import type { ReceiptScan } from "@/lib/receipt/scan";

function Balance(): JSX.Element {
  const { t, i18n } = useTranslation();
  const language = toSupportedLanguage(i18n.resolvedLanguage);
  const accounts = useAccounts(false);

  if (accounts.isError) {
    return (
      <p role="alert" className="text-sm text-destructive">
        {t("ledger.dashboard.loadError")}
      </p>
    );
  }
  if (accounts.data === undefined) {
    return <Skeleton className="h-9 w-40" />;
  }
  const total = accounts.data.reduce(
    (sum, account) => sum + account.balance_cents,
    0,
  );

  return (
    <span
      data-testid="dashboard-balance"
      className="font-heading text-3xl font-medium tabular-nums"
    >
      {formatCents(total, language)}
    </span>
  );
}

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

/** Dashboard at `/`: the balance of the active accounts and savings goals. The quick-add `+` lives in the app shell nav. */
export function DashboardPage(): JSX.Element {
  const { t } = useTranslation();
  useDocumentTitle(t("nav.overview"), t("app.name"));

  return (
    <section className="flex flex-col gap-4">
      <Card>
        <CardContent className="flex flex-col gap-1">
          <span className="text-sm text-muted-foreground">
            {t("ledger.dashboard.balance")}
          </span>
          <Balance />
        </CardContent>
      </Card>
      <ScanReceipt />
      <DashboardGoals />
    </section>
  );
}

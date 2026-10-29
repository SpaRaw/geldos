import { PlusIcon } from "@phosphor-icons/react";
import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { useAccounts } from "@/features/accounts/queries";
import { QuickAddSheet } from "@/features/ledger/QuickAddSheet";
import { toSupportedLanguage } from "@/i18n";
import { useDocumentTitle } from "@/lib/hooks/useDocumentTitle";
import { formatCents } from "@/lib/money";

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

/** Dashboard at `/`: the balance of the active accounts and the `+` button that opens the quick-add sheet. */
export function DashboardPage(): JSX.Element {
  const { t } = useTranslation();
  const [adding, setAdding] = useState(false);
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
      <Button
        type="button"
        aria-label={t("ledger.add")}
        onClick={() => {
          setAdding(true);
        }}
        className="fixed right-4 bottom-20 z-20 size-14 rounded-full shadow-lg md:right-8 md:bottom-8"
      >
        <PlusIcon aria-hidden="true" className="size-6" />
      </Button>
      <QuickAddSheet open={adding} onOpenChange={setAdding} />
    </section>
  );
}

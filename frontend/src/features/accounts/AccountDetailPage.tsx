import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";
import { useParams } from "react-router";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { useAccounts } from "@/features/accounts/queries";
import { currentMonth, isWholeMonth } from "@/features/accounts/period";
import { TransactionFilterBar } from "@/features/accounts/TransactionFilterBar";
import { TransactionList } from "@/features/accounts/TransactionList";
import type { TransactionFilters } from "@/features/accounts/transactionsApi";
import { useAccountTransactions } from "@/features/accounts/transactionsQueries";
import { toSupportedLanguage, type SupportedLanguage } from "@/i18n";
import { useDocumentTitle } from "@/lib/hooks/useDocumentTitle";
import { formatCents } from "@/lib/money";

/** "Mai 2026" for a whole month, else "01.05.2026 - 15.05.2026". */
function periodTag(
  filters: TransactionFilters,
  lang: SupportedLanguage,
): string {
  const parse = (day: string): Date => new Date(`${day}T00:00:00Z`);

  if (isWholeMonth(filters.from, filters.to)) {
    return new Intl.DateTimeFormat(lang, {
      month: "long",
      year: "numeric",
      timeZone: "UTC",
    }).format(parse(filters.from));
  }

  const format = new Intl.DateTimeFormat(lang, {
    dateStyle: "medium",
    timeZone: "UTC",
  });

  return `${format.format(parse(filters.from))} - ${format.format(parse(filters.to))}`;
}

/** `/accounts/:id`: account header and its filterable transaction list (read only). */
export function AccountDetailPage(): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const params = useParams();
  const id = Number(params["id"]);
  // Archived accounts stay reachable, and counter accounts of transfers may be archived.
  const accounts = useAccounts(true);
  const account = accounts.data?.find((candidate) => candidate.id === id);
  const [filters, setFilters] = useState<TransactionFilters>(() => ({
    ...currentMonth(new Date()),
    categoryId: null,
  }));
  const transactions = useAccountTransactions(id, filters);
  useDocumentTitle(account?.name ?? t("nav.accounts"), t("app.name"));

  if (accounts.isError) {
    return (
      <div role="alert" className="flex flex-col items-start gap-3">
        <p>{t("accounts.loadError")}</p>
        <Button
          variant="outline"
          className="min-h-11"
          onClick={() => void accounts.refetch()}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  }

  if (accounts.isPending) {
    return (
      <div
        role="status"
        aria-label={t("accounts.loading")}
        className="flex flex-col gap-4"
      >
        {/* Heights mirror the loaded header (16+32+40+16 text + 3x4 gap) and filter form. */}
        <Skeleton className="h-[7.25rem] w-full motion-reduce:animate-none" />
        <Skeleton className="h-[13.5rem] w-full motion-reduce:animate-none" />
        <Skeleton className="h-14 w-full motion-reduce:animate-none" />
      </div>
    );
  }

  if (account === undefined) {
    return <p role="alert">{t("accounts.detail.notFound")}</p>;
  }

  return (
    <section className="flex flex-col gap-4">
      <header className="flex flex-col gap-1">
        <span className="text-xs tracking-widest text-primary uppercase">
          {account.is_main
            ? t("accounts.main")
            : t("accounts.detail.kickerPrivate")}
        </span>
        <h2 className="truncate text-2xl font-medium tracking-tight">
          {account.name}
        </h2>
        <span
          data-testid="account-balance"
          className="text-4xl font-medium tabular-nums"
        >
          {formatCents(account.balance_cents, lang)}
        </span>
        <span
          data-testid="period-tag"
          className="text-xs text-muted-foreground"
        >
          {periodTag(filters, lang)}
        </span>
      </header>
      <TransactionFilterBar filters={filters} onChange={setFilters} />
      <TransactionList transactions={transactions} accounts={accounts.data} />
    </section>
  );
}

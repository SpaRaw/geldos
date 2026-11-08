import type { UseQueryResult } from "@tanstack/react-query";
import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { AccountCard } from "@/features/accounts/AccountCard";
import type { Account } from "@/features/accounts/api";

interface AccountListProps {
  readonly accounts: UseQueryResult<Account[]>;
  readonly onRename: (account: Account) => void;
  readonly onCardDigits: (account: Account) => void;
  readonly onArchive: (account: Account) => void;
  readonly onUnarchive: (account: Account) => void;
}

/** The cards, or the loading, error or empty state that stands in for them. */
export function AccountList({
  accounts,
  onRename,
  onCardDigits,
  onArchive,
  onUnarchive,
}: AccountListProps): JSX.Element {
  const { t } = useTranslation();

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
        className="flex flex-col gap-3"
      >
        <Skeleton className="h-20 w-full motion-reduce:animate-none" />
        <Skeleton className="h-20 w-full motion-reduce:animate-none" />
      </div>
    );
  }

  if (accounts.data.length === 0) {
    return <p className="text-muted-foreground">{t("accounts.empty")}</p>;
  }

  return (
    <ul
      aria-label={t("accounts.list")}
      className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
    >
      {accounts.data.map((account) => (
        <AccountCard
          key={account.id}
          account={account}
          onRename={onRename}
          onCardDigits={onCardDigits}
          onArchive={onArchive}
          onUnarchive={onUnarchive}
        />
      ))}
    </ul>
  );
}

import type { UseInfiniteQueryResult } from "@tanstack/react-query";
import type { ParseKeys } from "i18next";
import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import type { Account } from "@/features/accounts/api";
import type { AccountTransaction } from "@/features/accounts/transactionsApi";
import { toSupportedLanguage, type SupportedLanguage } from "@/i18n";
import { cn } from "@/lib/utils";
import { formatCents } from "@/lib/money";

interface TransactionListProps {
  readonly transactions: UseInfiniteQueryResult<AccountTransaction[]>;
  readonly accounts: readonly Account[];
}

/** Money in is positive, money out negative. Transfers follow their direction. */
function signedCents(transaction: AccountTransaction): number {
  const incoming =
    transaction.type === "income" ||
    (transaction.type === "transfer" && transaction.direction === "in");

  return incoming ? transaction.amount_cents : -transaction.amount_cents;
}

function formatSigned(cents: number, lang: SupportedLanguage): string {
  return cents > 0 ? `+${formatCents(cents, lang)}` : formatCents(cents, lang);
}

/** Groups keep the API order (booked_on desc). */
function groupByDate(
  transactions: readonly AccountTransaction[],
): { date: string; items: AccountTransaction[] }[] {
  const groups: { date: string; items: AccountTransaction[] }[] = [];

  for (const transaction of transactions) {
    const last = groups.at(-1);

    if (last?.date === transaction.booked_on) {
      last.items.push(transaction);
    } else {
      groups.push({ date: transaction.booked_on, items: [transaction] });
    }
  }

  return groups;
}

type Translate = (key: ParseKeys, options?: Record<string, string>) => string;

/** Transfer rows name the counter account and direction; others show description and category. */
function rowText(
  transaction: AccountTransaction,
  counter: string,
  t: Translate,
): { title: string; subtitle: string | null } {
  if (transaction.type === "transfer") {
    const key =
      transaction.direction === "in"
        ? "accounts.detail.transferFrom"
        : "accounts.detail.transferTo";

    return {
      title: t(key, { account: counter }),
      subtitle: transaction.description,
    };
  }

  return {
    title:
      transaction.description ?? t(`accounts.detail.type.${transaction.type}`),
    subtitle: transaction.category?.name ?? null,
  };
}

function TransactionRow({
  transaction,
  accounts,
}: {
  readonly transaction: AccountTransaction;
  readonly accounts: readonly Account[];
}): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const cents = signedCents(transaction);
  // An incoming transfer is booked on the sender, so the viewed account is its counter account.
  const counterId =
    transaction.direction === "in"
      ? transaction.account_id
      : transaction.counter_account_id;
  const counter =
    accounts.find((candidate) => candidate.id === counterId)?.name ?? "";
  const { title, subtitle } = rowText(transaction, counter, t);

  return (
    <li className="flex min-h-14 items-center justify-between gap-3 py-2">
      <div className="flex min-w-0 flex-col">
        <span className="truncate font-medium">{title}</span>
        {subtitle === null ? null : (
          <span className="truncate text-sm text-muted-foreground">
            {subtitle}
          </span>
        )}
      </div>
      <span
        className={cn(
          "shrink-0 font-semibold tabular-nums",
          cents > 0
            ? "text-emerald-700 dark:text-emerald-400"
            : "text-red-700 dark:text-red-400",
        )}
      >
        {formatSigned(cents, lang)}
      </span>
    </li>
  );
}

function dateHeading(date: string, lang: SupportedLanguage): string {
  // Parsed and printed in UTC so the calendar day never shifts with the device zone.
  return new Intl.DateTimeFormat(lang, {
    dateStyle: "full",
    timeZone: "UTC",
  }).format(new Date(`${date}T00:00:00Z`));
}

/** Date-grouped rows, or the loading, error or empty state that stands in for them. */
export function TransactionList({
  transactions,
  accounts,
}: TransactionListProps): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);

  if (transactions.isError) {
    return (
      <div role="alert" className="flex flex-col items-start gap-3">
        <p>{t("accounts.detail.loadError")}</p>
        <Button
          variant="outline"
          className="min-h-11"
          onClick={() => void transactions.refetch()}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  }

  if (transactions.isPending) {
    return (
      <div
        role="status"
        aria-label={t("accounts.detail.loading")}
        className="flex flex-col gap-2"
      >
        <Skeleton className="h-14 w-full motion-reduce:animate-none" />
        <Skeleton className="h-14 w-full motion-reduce:animate-none" />
        <Skeleton className="h-14 w-full motion-reduce:animate-none" />
      </div>
    );
  }

  if (transactions.data.length === 0) {
    return (
      <p className="text-muted-foreground">{t("accounts.detail.empty")}</p>
    );
  }

  return (
    <div className="flex flex-col gap-4">
      {groupByDate(transactions.data).map((group) => (
        <div
          key={group.date}
          role="group"
          aria-labelledby={`tx-date-${group.date}`}
          className="flex flex-col"
        >
          <h3
            id={`tx-date-${group.date}`}
            className="text-sm font-medium text-muted-foreground"
          >
            {dateHeading(group.date, lang)}
          </h3>
          <ul className="divide-y">
            {group.items.map((transaction) => (
              <TransactionRow
                key={transaction.id}
                transaction={transaction}
                accounts={accounts}
              />
            ))}
          </ul>
        </div>
      ))}
      {transactions.hasNextPage ? (
        <Button
          variant="outline"
          className="min-h-11 self-center"
          disabled={transactions.isFetchingNextPage}
          onClick={() => void transactions.fetchNextPage()}
        >
          {t("accounts.detail.loadMore")}
        </Button>
      ) : null}
    </div>
  );
}

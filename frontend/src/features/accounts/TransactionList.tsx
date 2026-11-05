import {
  ArrowDownIcon,
  ArrowsLeftRightIcon,
  ArrowUDownLeftIcon,
  ArrowUpIcon,
} from "@phosphor-icons/react";
import type { UseInfiniteQueryResult } from "@tanstack/react-query";
import type { ParseKeys } from "i18next";
import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import type { Account } from "@/features/accounts/api";
import { dayKey, shiftDay } from "@/features/accounts/period";
import type { AccountTransaction } from "@/features/accounts/transactionsApi";
import { toSupportedLanguage, type SupportedLanguage } from "@/i18n";
import { cn } from "@/lib/utils";
import { formatCents } from "@/lib/money";

interface TransactionListProps {
  readonly transactions: UseInfiniteQueryResult<AccountTransaction[]>;
  readonly accounts: readonly Account[];
}

type Translate = (key: ParseKeys, options?: Record<string, string>) => string;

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

/**
 * Transfer rows name the counter account and direction, refunds carry their tag where the category
 * would be; others show description and category.
 */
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
    subtitle: transaction.is_refund
      ? t("accounts.detail.refund")
      : (transaction.category?.name ?? null),
  };
}

function amountClass(transaction: AccountTransaction): string {
  if (transaction.type === "transfer") {
    return "text-ink-300";
  }

  return transaction.type === "income" ? "text-brand-300" : "text-foreground";
}

function RowIcon({
  transaction,
}: {
  readonly transaction: AccountTransaction;
}): JSX.Element {
  if (transaction.is_refund) {
    return <ArrowUDownLeftIcon aria-hidden />;
  }

  if (transaction.type === "transfer") {
    return <ArrowsLeftRightIcon aria-hidden />;
  }

  return transaction.type === "income" ? (
    <ArrowDownIcon aria-hidden />
  ) : (
    <ArrowUpIcon aria-hidden />
  );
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
    <li className="flex min-h-14 items-center gap-3 py-2 rule-fade">
      <span className="flex size-9 shrink-0 items-center justify-center rounded-md bg-card text-muted-foreground">
        <RowIcon transaction={transaction} />
      </span>
      <div className="flex min-w-0 flex-1 flex-col">
        <span className="truncate text-sm font-medium">{title}</span>
        {subtitle === null ? null : (
          <span className="truncate text-xs text-muted-foreground">
            {subtitle}
          </span>
        )}
      </div>
      <span
        className={cn(
          "shrink-0 font-medium tabular-nums",
          amountClass(transaction),
        )}
      >
        {formatSigned(cents, lang)}
      </span>
    </li>
  );
}

/** Heute / Gestern, else a short weekday date such as `Mi., 22. Okt.`. */
function dateHeading(
  date: string,
  lang: SupportedLanguage,
  t: Translate,
): string {
  const today = dayKey(new Date());

  if (date === today) {
    return t("accounts.detail.today");
  }

  if (date === shiftDay(today, -1)) {
    return t("accounts.detail.yesterday");
  }

  // Parsed and printed in UTC so the calendar day never shifts with the device zone.
  return new Intl.DateTimeFormat(lang, {
    weekday: "short",
    day: "numeric",
    month: "short",
    timeZone: "UTC",
  }).format(new Date(`${date}T00:00:00Z`));
}

/** Cursor paging button plus a polite live region that announces the fetch. */
function LoadMore({
  transactions,
}: {
  readonly transactions: UseInfiniteQueryResult<AccountTransaction[]>;
}): JSX.Element {
  const { t } = useTranslation();
  const loading = transactions.isFetchingNextPage;

  return (
    <>
      <p role="status" aria-live="polite" className="sr-only">
        {loading ? t("accounts.detail.loadingMore") : ""}
      </p>
      {transactions.hasNextPage ? (
        <Button
          variant="outline"
          className="min-h-11 self-center"
          disabled={loading}
          onClick={() => void transactions.fetchNextPage()}
        >
          {t("accounts.detail.loadMore")}
        </Button>
      ) : null}
    </>
  );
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
            className="text-xs text-muted-foreground"
          >
            {dateHeading(group.date, lang, t)}
          </h3>
          <ul>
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
      <LoadMore transactions={transactions} />
    </div>
  );
}

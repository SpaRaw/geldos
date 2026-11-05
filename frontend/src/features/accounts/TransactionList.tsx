import type { UseInfiniteQueryResult } from "@tanstack/react-query";
import { useEffect, useRef, useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import type { Account } from "@/features/accounts/api";
import { dayKey, shiftDay } from "@/features/accounts/period";
import type { AccountTransaction } from "@/features/accounts/transactionsApi";
import {
  TransactionRow,
  type SelectTransaction,
  type Translate,
} from "@/features/accounts/TransactionRow";
import { EditTransactionSheet } from "@/features/ledger/EditTransactionSheet";
import { toSupportedLanguage, type SupportedLanguage } from "@/i18n";

interface TransactionListProps {
  readonly transactions: UseInfiniteQueryResult<AccountTransaction[]>;
  readonly accounts: readonly Account[];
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
function TransactionRows({
  transactions,
  accounts,
  onSelect,
}: TransactionListProps & {
  readonly onSelect: SelectTransaction;
}): JSX.Element {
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
                onSelect={onSelect}
              />
            ))}
          </ul>
        </div>
      ))}
      <LoadMore transactions={transactions} />
    </div>
  );
}

/**
 * The rows plus the sheet of the tapped one (TRA-03). The sheet lives outside the list states, so a failed
 * background refresh never unmounts it and drops what the user typed.
 */
export function TransactionList({
  transactions,
  accounts,
}: TransactionListProps): JSX.Element {
  const [selected, setSelected] = useState<AccountTransaction | null>(null);
  const openerRef = useRef<HTMLElement | null>(null);
  const listRef = useRef<HTMLDivElement>(null);
  const deletedRef = useRef(false);

  // Radix has no trigger to give focus back to, so the row that opened the sheet gets it.
  // After a delete that row is gone (or about to go): the list takes focus, so it never falls back to the page.
  useEffect(() => {
    const opener = openerRef.current;
    if (selected !== null || opener === null) {
      return;
    }
    const target =
      deletedRef.current || !opener.isConnected ? listRef.current : opener;
    deletedRef.current = false;
    target?.focus();
  }, [selected]);

  return (
    <>
      <div ref={listRef} tabIndex={-1} className="outline-none">
        <TransactionRows
          transactions={transactions}
          accounts={accounts}
          onSelect={(transaction, element) => {
            openerRef.current = element;
            setSelected(transaction);
          }}
        />
      </div>
      {selected === null ? null : (
        <EditTransactionSheet
          transaction={selected}
          accounts={accounts}
          onClose={(outcome) => {
            deletedRef.current = outcome === "deleted";
            setSelected(null);
          }}
        />
      )}
    </>
  );
}

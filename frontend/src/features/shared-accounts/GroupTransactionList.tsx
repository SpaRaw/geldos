import { PencilSimpleIcon, ReceiptIcon } from "@phosphor-icons/react";
import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import type { Member } from "@/features/shared-accounts/membersApi";
import type { SharedTransaction } from "@/features/shared-accounts/transactionsApi";
import { SharedExpenseSheet } from "@/features/shared-accounts/SharedExpenseSheet";
import { ClaimButton } from "@/features/shared-accounts/GroupTransactionClaim";
import {
  useMethodText,
  usePayerText,
} from "@/features/shared-accounts/payerText";
import { useSharedTransactions } from "@/features/shared-accounts/queries";
import { toSupportedLanguage, type SupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";
import { cn } from "@/lib/utils";

const SKELETON_ROWS = 3;

/** Same sign rule as the account lists: money in is `+`, money out is `-`, never color only. */
function formatSigned(
  transaction: SharedTransaction,
  lang: SupportedLanguage,
): string {
  return transaction.type === "income"
    ? `+${formatCents(transaction.amount_cents, lang)}`
    : formatCents(-transaction.amount_cents, lang);
}

interface GroupTransactionListProps {
  readonly accountId: number;
  readonly members: readonly Member[];
  readonly meId: number;
}

interface RowProps {
  readonly accountId: number;
  readonly transaction: SharedTransaction;
  readonly members: readonly Member[];
  readonly meId: number;
  readonly onEdit: (transaction: SharedTransaction) => void;
}

function TransactionRow({
  accountId,
  transaction,
  members,
  meId,
  onEdit,
}: RowProps): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const paidBy = usePayerText(transaction, members, meId);
  const method = useMethodText(transaction, members);
  const mine = transaction.split.shares.find((share) => share.user_id === meId);
  const date = new Intl.DateTimeFormat(i18n.language, {
    dateStyle: "medium",
  }).format(new Date(`${transaction.booked_on}T00:00:00`));

  return (
    <li className="flex min-h-14 items-center gap-3 py-2 rule-fade">
      <span
        aria-hidden="true"
        className="grid size-9 flex-none place-items-center rounded-md bg-card"
      >
        <ReceiptIcon className="size-5" />
      </span>
      <div className="flex min-w-0 flex-1 flex-col">
        <span className="truncate text-sm font-medium">
          {transaction.description ?? t("sharedAccounts.group.noDescription")}
        </span>
        <span className="flex flex-wrap gap-x-3 text-xs text-muted-foreground">
          <span>{paidBy}</span>
          {method === null ? null : <span>{method}</span>}
          <span>
            {t("sharedAccounts.group.people", {
              count: transaction.split.shares.length,
            })}
          </span>
          <span>{date}</span>
        </span>
        <ClaimButton accountId={accountId} transaction={transaction} />
      </div>
      <div className="flex flex-none flex-col items-end">
        <span
          className={cn(
            "text-sm font-medium tabular-nums",
            transaction.type === "income"
              ? "text-brand-300"
              : "text-foreground",
          )}
        >
          {formatSigned(transaction, lang)}
        </span>
        <span className="text-xs text-muted-foreground tabular-nums">
          {mine === undefined
            ? t("sharedAccounts.group.notInvolved")
            : t("sharedAccounts.group.myShare", {
                amount: formatCents(mine.share_cents, lang),
              })}
        </span>
      </div>
      {transaction.can_edit ? (
        <Button
          variant="ghost"
          className="min-h-11 min-w-11 flex-none"
          aria-label={t("sharedAccounts.expense.edit", {
            name:
              transaction.description ??
              t("sharedAccounts.group.noDescription"),
          })}
          onClick={() => {
            onEdit(transaction);
          }}
        >
          <PencilSimpleIcon aria-hidden="true" className="size-5" />
        </Button>
      ) : null}
    </li>
  );
}

interface RowsProps extends GroupTransactionListProps {
  readonly rows: readonly SharedTransaction[];
  readonly hasNextPage: boolean;
  readonly isFetchingNextPage: boolean;
  readonly onLoadMore: () => void;
}

/** The rows, "load more" and the edit sheet of the row being changed (own entries only: the server says so). */
function TransactionRows({
  accountId,
  members,
  meId,
  rows,
  hasNextPage,
  isFetchingNextPage,
  onLoadMore,
}: RowsProps): JSX.Element {
  const { t } = useTranslation();
  const [editing, setEditing] = useState<SharedTransaction | null>(null);

  return (
    <div className="flex flex-col gap-2">
      <ul
        aria-label={t("sharedAccounts.group.transactionsTitle")}
        className="flex flex-col gap-2"
      >
        {rows.map((transaction) => (
          <TransactionRow
            key={transaction.id}
            accountId={accountId}
            transaction={transaction}
            members={members}
            meId={meId}
            onEdit={setEditing}
          />
        ))}
      </ul>
      {hasNextPage ? (
        <Button
          variant="outline"
          className="h-11"
          disabled={isFetchingNextPage}
          onClick={onLoadMore}
        >
          {isFetchingNextPage
            ? t("sharedAccounts.group.loadingMore")
            : t("sharedAccounts.group.loadMore")}
        </Button>
      ) : null}
      {editing === null ? null : (
        <SharedExpenseSheet
          accountId={accountId}
          transaction={editing}
          open
          onOpenChange={(open) => {
            if (!open) {
              setEditing(null);
            }
          }}
        />
      )}
    </div>
  );
}

/** Paged list of the group's transactions. The member who booked an entry can edit and delete it. */
export function GroupTransactionList({
  accountId,
  members,
  meId,
}: GroupTransactionListProps): JSX.Element {
  const { t } = useTranslation();
  const query = useSharedTransactions(accountId);

  if (query.isPending) {
    return (
      <div className="flex flex-col gap-2">
        {Array.from({ length: SKELETON_ROWS }, (_, index) => (
          <Skeleton key={index} className="h-14 w-full" />
        ))}
      </div>
    );
  }

  if (query.isError) {
    return (
      <div className="flex flex-col items-start gap-2">
        <p role="alert">{t("sharedAccounts.group.transactionsError")}</p>
        <Button
          variant="outline"
          className="h-11"
          onClick={() => {
            void query.refetch();
          }}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  }

  const rows = query.data.pages.flatMap((page) => page.data);

  if (rows.length === 0) {
    return (
      <p className="text-sm text-muted-foreground">
        {t("sharedAccounts.group.empty")}
      </p>
    );
  }

  return (
    <TransactionRows
      accountId={accountId}
      members={members}
      meId={meId}
      rows={rows}
      hasNextPage={query.hasNextPage}
      isFetchingNextPage={query.isFetchingNextPage}
      onLoadMore={() => {
        void query.fetchNextPage();
      }}
    />
  );
}

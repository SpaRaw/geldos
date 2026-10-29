import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import type { Member, SharedTransaction } from "@/features/shared-accounts/api";
import { useSharedTransactions } from "@/features/shared-accounts/queries";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";

const SKELETON_ROWS = 3;

interface GroupTransactionListProps {
  readonly accountId: number;
  readonly members: readonly Member[];
  readonly meId: number;
}

interface RowProps {
  readonly transaction: SharedTransaction;
  readonly members: readonly Member[];
  readonly meId: number;
}

function TransactionRow({ transaction, members, meId }: RowProps): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const payer =
    transaction.paid_by === meId
      ? t("sharedAccounts.group.you")
      : (members.find((member) => member.id === transaction.paid_by)
          ?.username ?? "");
  const mine = transaction.split.shares.find((share) => share.user_id === meId);
  const date = new Intl.DateTimeFormat(i18n.language, {
    dateStyle: "medium",
  }).format(new Date(`${transaction.booked_on}T00:00:00`));

  return (
    <li className="flex flex-col gap-1 rounded-lg border p-3">
      <div className="flex items-baseline justify-between gap-2">
        <span className="min-w-0 truncate font-medium">
          {transaction.description}
        </span>
        <span className="flex-none font-semibold tabular-nums">
          {formatCents(transaction.amount_cents, lang)}
        </span>
      </div>
      <div className="flex flex-wrap gap-x-3 text-sm text-muted-foreground">
        <span>{date}</span>
        <span>{t("sharedAccounts.group.paidBy", { name: payer })}</span>
        <span>
          {t("sharedAccounts.group.people", {
            count: transaction.split.shares.length,
          })}
        </span>
        <span>
          {mine === undefined
            ? t("sharedAccounts.group.notInvolved")
            : t("sharedAccounts.group.myShare", {
                amount: formatCents(mine.share_cents, lang),
              })}
        </span>
      </div>
    </li>
  );
}

/** Read-only, paged list of the group's transactions. Editing own rows is #59. */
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
          <Skeleton key={index} className="h-[66px] w-full" />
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
    <div className="flex flex-col gap-2">
      <ul
        aria-label={t("sharedAccounts.group.transactionsTitle")}
        className="flex flex-col gap-2"
      >
        {rows.map((transaction) => (
          <TransactionRow
            key={transaction.id}
            transaction={transaction}
            members={members}
            meId={meId}
          />
        ))}
      </ul>
      {query.hasNextPage ? (
        <Button
          variant="outline"
          className="h-11"
          disabled={query.isFetchingNextPage}
          onClick={() => {
            void query.fetchNextPage();
          }}
        >
          {t("sharedAccounts.group.loadMore")}
        </Button>
      ) : null}
    </div>
  );
}

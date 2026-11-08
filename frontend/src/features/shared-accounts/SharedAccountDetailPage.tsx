import { ArrowsClockwiseIcon } from "@phosphor-icons/react";
import { isAxiosError } from "axios";
import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";
import { Link, useParams } from "react-router";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { useCurrentUser } from "@/features/identity/queries";
import type { SharedAccount } from "@/features/shared-accounts/api";
import { GroupBalanceCard } from "@/features/shared-accounts/GroupBalanceCard";
import { GroupMemberStrip } from "@/features/shared-accounts/GroupMemberStrip";
import { GroupTransactionList } from "@/features/shared-accounts/GroupTransactionList";
import { PotCard } from "@/features/shared-accounts/PotCard";
import {
  useSharedAccount,
  useSharedBalances,
} from "@/features/shared-accounts/queries";

const NOT_FOUND = 404;

/** Same box heights as the loaded screen (title, tag, strip, card), so nothing shifts. */
function DetailSkeleton(): JSX.Element {
  return (
    <section
      data-testid="shared-account-skeleton"
      className="flex flex-col gap-4"
    >
      <div className="flex flex-col items-start gap-1">
        <Skeleton className="h-7 w-48" />
        <Skeleton className="h-6 w-32" />
      </div>
      <Skeleton className="h-24 w-full" />
      <Skeleton className="h-28 w-full" />
    </section>
  );
}

function lastDayOfMonth(now: Date): Date {
  return new Date(now.getFullYear(), now.getMonth() + 1, 0);
}

interface ModeTagProps {
  readonly mode: string;
  readonly memberCount: number;
}

function ModeTag({ mode, memberCount }: ModeTagProps): JSX.Element {
  const { t, i18n } = useTranslation();
  const [now] = useState(() => new Date());
  const text =
    mode === "automatic"
      ? t("sharedAccounts.group.modeAutomatic", {
          date: new Intl.DateTimeFormat(i18n.language, {
            day: "2-digit",
            month: "2-digit",
          }).format(lastDayOfMonth(now)),
        })
      : t("sharedAccounts.group.modeManual");

  return (
    <span className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
      <span className="flex items-center gap-1 rounded-full border px-3 py-1">
        <ArrowsClockwiseIcon aria-hidden="true" className="size-3.5" />
        {text}
      </span>
      <span>{t("sharedAccounts.group.people", { count: memberCount })}</span>
    </span>
  );
}

interface GroupBodyProps {
  readonly account: SharedAccount;
  readonly meId: number;
}

/** Strip + card come from the balances query. */
function BalancesSection({ account, meId }: GroupBodyProps): JSX.Element {
  const { t } = useTranslation();
  const balances = useSharedBalances(account.id);

  if (balances.isPending) {
    return (
      <>
        <Skeleton className="h-24 w-full" />
        <Skeleton className="h-28 w-full" />
      </>
    );
  }

  if (balances.isError) {
    return (
      <div className="flex flex-col items-start gap-2">
        <p role="alert">{t("sharedAccounts.group.balancesError")}</p>
        <Button
          variant="outline"
          className="h-11"
          onClick={() => {
            void balances.refetch();
          }}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  }

  return (
    <>
      <GroupMemberStrip
        members={account.members}
        balances={balances.data}
        meId={meId}
      />
      <GroupBalanceCard
        account={account}
        balances={balances.data}
        meId={meId}
      />
    </>
  );
}

/** The list has its own query and error state, so a failing half does not hide the other. */
function GroupBody({ account, meId }: GroupBodyProps): JSX.Element {
  const { t } = useTranslation();

  return (
    <>
      <BalancesSection account={account} meId={meId} />
      <PotCard account={account} meId={meId} />
      <h3 className="text-sm font-medium text-muted-foreground">
        {t("sharedAccounts.group.transactionsTitle")}
      </h3>
      <GroupTransactionList
        accountId={account.id}
        members={account.members}
        meId={meId}
      />
    </>
  );
}

/** Group screen (design 2g): mode tag, member strip, balance card, transactions. */
export function SharedAccountDetailPage(): JSX.Element {
  const { t } = useTranslation();
  const params = useParams();
  const id = Number(params["id"]);
  const account = useSharedAccount(id);
  const user = useCurrentUser();

  if (account.isPending || user.isPending) {
    return <DetailSkeleton />;
  }

  if (account.isError) {
    const missing =
      isAxiosError(account.error) &&
      account.error.response?.status === NOT_FOUND;

    return (
      <section className="flex flex-col items-start gap-2">
        <p role="alert">
          {missing
            ? t("sharedAccounts.detail.notFound")
            : t("sharedAccounts.detail.error")}
        </p>
        {missing ? null : (
          <Button
            variant="outline"
            className="h-11"
            onClick={() => {
              void account.refetch();
            }}
          >
            {t("common.retry")}
          </Button>
        )}
        <Link to="/shared" className="text-sm underline">
          {t("sharedAccounts.detail.back")}
        </Link>
      </section>
    );
  }

  return (
    <section className="flex flex-col gap-4">
      <div className="flex flex-col items-start gap-1">
        <h2 className="font-heading text-lg font-medium">
          {account.data.name}
        </h2>
        <ModeTag
          mode={account.data.settlement_mode}
          memberCount={account.data.members.length}
        />
      </div>
      {user.data === null || user.data === undefined ? (
        <div className="flex flex-col items-start gap-2">
          <p role="alert">{t("errors.generic")}</p>
          <Button
            variant="outline"
            className="h-11"
            onClick={() => {
              void user.refetch();
            }}
          >
            {t("common.retry")}
          </Button>
        </div>
      ) : (
        <GroupBody account={account.data} meId={user.data.id} />
      )}
    </section>
  );
}

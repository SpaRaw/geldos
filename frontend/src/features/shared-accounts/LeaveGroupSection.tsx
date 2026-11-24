import { SignOutIcon } from "@phosphor-icons/react";
import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";
import { useNavigate } from "react-router";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { useCurrentUser } from "@/features/identity/queries";
import type { Balances } from "@/features/shared-accounts/balancesApi";
import type { SharedAccount } from "@/features/shared-accounts/groupApi";
import { LeaveGroupDialog } from "@/features/shared-accounts/LeaveGroupDialog";
import { useSharedBalances } from "@/features/shared-accounts/queries";
import type { SettlementPayment } from "@/features/shared-accounts/settlementApi";
import { useOpenSettlementPayments } from "@/features/shared-accounts/settlementQueries";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";

const reasonId = "leave-group-reason";

type LeaveBlock =
  | { readonly kind: "balance"; readonly netCents: number }
  | { readonly kind: "payment"; readonly count: number };

/** GEM-09: leaving needs a zero net and no unconfirmed settlement payment, as payer or recipient. */
function findLeaveBlock(
  meId: number,
  balances: Balances,
  payments: readonly SettlementPayment[],
): LeaveBlock | null {
  const netCents =
    balances.members.find((member) => member.user_id === meId)?.net_cents ?? 0;

  if (netCents !== 0) {
    return { kind: "balance", netCents };
  }

  const count = payments.filter(
    (payment) => payment.from_user_id === meId || payment.to_user_id === meId,
  ).length;

  return count > 0 ? { kind: "payment", count } : null;
}

function LeaveReason({
  block,
}: {
  readonly block: LeaveBlock | null;
}): JSX.Element {
  const { t, i18n } = useTranslation();

  if (block === null) {
    return <>{t("sharedAccounts.leave.allowed")}</>;
  }

  if (block.kind === "balance") {
    const amount = formatCents(
      Math.abs(block.netCents),
      toSupportedLanguage(i18n.resolvedLanguage),
    );

    return (
      <>
        {block.netCents < 0
          ? t("sharedAccounts.leave.blockedOwe", { amount })
          : t("sharedAccounts.leave.blockedGet", { amount })}
      </>
    );
  }

  return (
    <>{t("sharedAccounts.leave.blockedPayment", { count: block.count })}</>
  );
}

interface LeaveGroupSectionProps {
  readonly account: SharedAccount;
  readonly onDone: () => void;
}

function LeaveGroupControls({
  account,
  block,
  onDone,
}: LeaveGroupSectionProps & {
  readonly block: LeaveBlock | null;
}): JSX.Element {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const [confirming, setConfirming] = useState(false);

  return (
    <section className="flex flex-col gap-1">
      <Button
        type="button"
        variant="ghost"
        className="min-h-11 self-start text-ink-300"
        disabled={block !== null}
        aria-describedby={reasonId}
        onClick={() => {
          setConfirming(true);
        }}
      >
        <SignOutIcon aria-hidden="true" />
        {t("sharedAccounts.leave.button")}
      </Button>
      <p id={reasonId} className="min-h-8 text-xs text-muted-foreground">
        <LeaveReason block={block} />
      </p>
      <LeaveGroupDialog
        account={account}
        open={confirming}
        onOpenChange={setConfirming}
        onLeft={() => {
          void navigate("/shared");
          onDone();
        }}
      />
    </section>
  );
}

/** "Gruppe verlassen" (GEM-09): disabled with a visible reason until the balance and payments are settled. */
export function LeaveGroupSection({
  account,
  onDone,
}: LeaveGroupSectionProps): JSX.Element {
  const { t } = useTranslation();
  const me = useCurrentUser();
  const balances = useSharedBalances(account.id);
  const payments = useOpenSettlementPayments(account.id);

  if (me.isPending || balances.isPending || payments.isPending) {
    return <Skeleton className="h-20 w-full" />;
  }

  if (me.isError || me.data === null || balances.isError || payments.isError) {
    return (
      <div className="flex flex-col items-start gap-2">
        <p role="alert" className="text-sm text-destructive">
          {t("sharedAccounts.leave.checkError")}
        </p>
        <Button
          type="button"
          variant="outline"
          className="h-11"
          onClick={() => {
            void Promise.all([
              me.refetch(),
              balances.refetch(),
              payments.refetch(),
            ]);
          }}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  }

  return (
    <LeaveGroupControls
      account={account}
      block={findLeaveBlock(me.data.id, balances.data, payments.data)}
      onDone={onDone}
    />
  );
}

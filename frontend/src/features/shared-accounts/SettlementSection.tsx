import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { useCurrentUser } from "@/features/identity/queries";
import type { Balances } from "@/features/shared-accounts/balancesApi";
import type { SharedAccount } from "@/features/shared-accounts/groupApi";
import { useSharedBalances } from "@/features/shared-accounts/queries";
import { useOpenSettlementPayments } from "@/features/shared-accounts/settlementQueries";
import { SettlementSheet } from "@/features/shared-accounts/SettlementSheet";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";

interface SettlementBodyProps {
  readonly account: SharedAccount;
  readonly balances: Balances;
  readonly meId: number;
}

/**
 * GEM-11, GEM-14: open entries are not in the balances. A manual settlement waits for them, the automatic one
 * leaves them out.
 */
function OpenEntriesNote({
  count,
  mode,
}: {
  readonly count: number;
  readonly mode: SharedAccount["settlement_mode"];
}): JSX.Element | null {
  const { t } = useTranslation();

  if (count === 0) {
    return null;
  }

  return (
    <p className="text-sm text-muted-foreground">
      {t(
        mode === "manual"
          ? "sharedAccounts.group.openEntriesManual"
          : "sharedAccounts.group.openEntriesAutomatic",
        { count },
      )}
    </p>
  );
}

/**
 * My side of the minimized transfers (#53), how many transfers settle the whole group, and the way to settle
 * (GEM-06). The button exists in manual mode only (GEM-08).
 */
function SettlementBody({
  account,
  balances,
  meId,
}: SettlementBodyProps): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const nameOf = (id: number): string =>
    account.members.find((member) => member.id === id)?.username ?? "";

  const lines = balances.debts.flatMap((debt) => {
    const amount = formatCents(debt.cents, lang);

    if (debt.from_user_id === meId) {
      return [
        {
          key: `${String(debt.from_user_id)}-${String(debt.to_user_id)}`,
          text: t("sharedAccounts.group.youOwe", {
            name: nameOf(debt.to_user_id),
            amount,
          }),
        },
      ];
    }
    if (debt.to_user_id === meId) {
      return [
        {
          key: `${String(debt.from_user_id)}-${String(debt.to_user_id)}`,
          text: t("sharedAccounts.group.owesYouLine", {
            name: nameOf(debt.from_user_id),
            amount,
          }),
        },
      ];
    }

    return [];
  });

  const openCount = useOpenSettlementPayments(account.id).data?.length ?? 0;
  const settled = balances.debts.length === 0;
  const manual = account.settlement_mode === "manual";
  const settleButton = (
    <Button
      type="button"
      variant="outline"
      disabled={settled && openCount === 0}
      className="h-11 w-full border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20"
    >
      {t("sharedAccounts.settlement.button")}
    </Button>
  );

  return (
    <div className="flex flex-col gap-2">
      {settled ? (
        <p className="font-medium">{t("sharedAccounts.group.allSettled")}</p>
      ) : (
        <>
          {lines.map((line) => (
            <p key={line.key} className="font-medium tabular-nums">
              {line.text}
            </p>
          ))}
          <p className="text-sm text-muted-foreground">
            {t("sharedAccounts.group.transfers", {
              count: balances.debts.length,
            })}
          </p>
        </>
      )}
      <OpenEntriesNote
        count={balances.open_entry_count}
        mode={account.settlement_mode}
      />
      {manual ? (
        <SettlementSheet account={account} meId={meId} trigger={settleButton} />
      ) : (
        <p className="text-sm text-muted-foreground">
          {t("sharedAccounts.settlement.automaticInfo")}
        </p>
      )}
    </div>
  );
}

/** The "Ausgleich" section of the group settings (design 2j). */
export function SettlementSection({
  account,
}: {
  readonly account: SharedAccount;
}): JSX.Element {
  const { t } = useTranslation();
  const balances = useSharedBalances(account.id);
  const user = useCurrentUser();
  const title = (
    <h3 className="text-sm font-medium text-muted-foreground">
      {t("sharedAccounts.settlement.section")}
    </h3>
  );

  if (balances.isPending || user.isPending) {
    return (
      <section className="flex flex-col gap-2">
        {title}
        <Skeleton
          className="h-24 w-full"
          data-testid="settlement-section-skeleton"
        />
      </section>
    );
  }

  if (balances.isError || user.data === null || user.data === undefined) {
    return (
      <section className="flex flex-col items-start gap-2">
        {title}
        <p role="alert">{t("sharedAccounts.group.balancesError")}</p>
        <Button
          variant="outline"
          className="h-11"
          onClick={() => {
            void balances.refetch();
            void user.refetch();
          }}
        >
          {t("common.retry")}
        </Button>
      </section>
    );
  }

  return (
    <section className="flex flex-col gap-2">
      {title}
      <SettlementBody
        account={account}
        balances={balances.data}
        meId={user.data.id}
      />
    </section>
  );
}

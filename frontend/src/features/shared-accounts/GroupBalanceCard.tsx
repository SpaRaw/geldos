import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import type { Balances, SharedAccount } from "@/features/shared-accounts/api";
import { SettlementSheet } from "@/features/shared-accounts/SettlementSheet";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";

interface GroupBalanceCardProps {
  readonly account: SharedAccount;
  readonly balances: Balances;
  readonly meId: number;
}

/** My side of the minimized transfers (#53), how many transfers settle the whole group, and the way to settle. */
export function GroupBalanceCard({
  account,
  balances,
  meId,
}: GroupBalanceCardProps): JSX.Element {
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

  const settled = balances.debts.length === 0;
  const settleButton = (
    <Button
      type="button"
      variant="outline"
      className="h-11 w-full border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20"
    >
      {t("sharedAccounts.settlement.button")}
    </Button>
  );

  return (
    <Card className="surface-lit">
      <CardContent className="flex flex-col gap-2">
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
        {/* Mounted even when settled: the last confirmation settles the group while the sheet is still open. */}
        <SettlementSheet
          account={account}
          meId={meId}
          trigger={settled ? null : settleButton}
        />
      </CardContent>
    </Card>
  );
}

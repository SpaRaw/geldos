import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { Card, CardContent } from "@/components/ui/card";
import type { Balances, Member } from "@/features/shared-accounts/api";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";

interface GroupBalanceCardProps {
  readonly members: readonly Member[];
  readonly balances: Balances;
  readonly meId: number;
}

/** My side of the minimized transfers (#53), plus how many transfers settle the whole group. */
export function GroupBalanceCard({
  members,
  balances,
  meId,
}: GroupBalanceCardProps): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const nameOf = (id: number): string =>
    members.find((member) => member.id === id)?.username ?? "";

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

  return (
    <Card className="surface-lit">
      <CardContent className="flex flex-col gap-2">
        {balances.debts.length === 0 ? (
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
      </CardContent>
    </Card>
  );
}

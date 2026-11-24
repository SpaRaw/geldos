import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import type { SharedAccount } from "@/features/shared-accounts/groupApi";
import type { Member } from "@/features/shared-accounts/membersApi";
import type { PotMovementKind } from "@/features/shared-accounts/potApi";
import { PotMovementList } from "@/features/shared-accounts/PotMovementList";
import { PotMovementSheet } from "@/features/shared-accounts/PotMovementSheet";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";

const primaryButton =
  "h-11 flex-1 border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20";

/** GEM-18: my own money into or out of the group's bank account. */
function MovementActions({
  sharedAccountId,
  balanceCents,
  member,
}: {
  readonly sharedAccountId: number;
  readonly balanceCents: number;
  readonly member: Member | undefined;
}): JSX.Element {
  const { t } = useTranslation();
  const [movement, setMovement] = useState<PotMovementKind | null>(null);

  return (
    <>
      <div className="flex gap-2">
        <Button
          type="button"
          variant="outline"
          className={primaryButton}
          onClick={() => {
            setMovement("contribution");
          }}
        >
          {t("sharedAccounts.pot.movement.contribute")}
        </Button>
        <Button
          type="button"
          variant="outline"
          className={primaryButton}
          onClick={() => {
            setMovement("payout");
          }}
        >
          {t("sharedAccounts.pot.movement.pay")}
        </Button>
      </div>
      {movement === null ? null : (
        <PotMovementSheet
          sharedAccountId={sharedAccountId}
          kind={movement}
          balanceCents={balanceCents}
          member={member}
          open
          onOpenChange={(next) => {
            if (!next) {
              setMovement(null);
            }
          }}
        />
      )}
    </>
  );
}

/** GEM-26: the group's bank balance and the way to move my own money in or out. Only a group with a bank account has it. */
export function GroupBankCard({
  account,
  meId,
}: {
  readonly account: SharedAccount;
  readonly meId: number;
}): JSX.Element | null {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);

  if (!account.has_bank_account) {
    return null;
  }

  return (
    <>
      <Card className="surface-lit">
        <CardContent className="flex flex-col gap-2">
          <p className="text-sm text-muted-foreground">
            {t("sharedAccounts.pot.title")}
          </p>
          <p className="text-2xl font-medium tabular-nums">
            {formatCents(account.bank_balance_cents, lang)}
          </p>
          <MovementActions
            sharedAccountId={account.id}
            balanceCents={account.bank_balance_cents}
            member={account.members.find((member) => member.id === meId)}
          />
        </CardContent>
      </Card>
      <PotMovementList
        sharedAccountId={account.id}
        members={account.members}
        meId={meId}
      />
    </>
  );
}

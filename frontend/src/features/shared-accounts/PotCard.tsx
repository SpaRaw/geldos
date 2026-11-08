import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { ActivatePotDialog } from "@/features/shared-accounts/ActivatePotDialog";
import { DeactivatePotDialog } from "@/features/shared-accounts/DeactivatePotDialog";
import { PotNegativeWarning } from "@/features/shared-accounts/PotNegativeWarning";
import { usePot } from "@/features/shared-accounts/potQueries";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";

function InactivePot({
  sharedAccountId,
}: {
  readonly sharedAccountId: number;
}): JSX.Element {
  const { t } = useTranslation();
  const [open, setOpen] = useState(false);

  return (
    <Card className="surface-lit">
      <CardContent className="flex flex-col gap-2">
        <p className="font-medium">{t("sharedAccounts.pot.title")}</p>
        <p className="text-sm text-muted-foreground">
          {t("sharedAccounts.pot.description")}
        </p>
        <Button
          type="button"
          variant="outline"
          className="h-11 w-full border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20"
          onClick={() => {
            setOpen(true);
          }}
        >
          {t("sharedAccounts.pot.activate")}
        </Button>
        <ActivatePotDialog
          sharedAccountId={sharedAccountId}
          open={open}
          onOpenChange={setOpen}
        />
      </CardContent>
    </Card>
  );
}

function ActivePot({
  sharedAccountId,
  balanceCents,
}: {
  readonly sharedAccountId: number;
  readonly balanceCents: number;
}): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const [open, setOpen] = useState(false);

  return (
    <Card className="surface-lit">
      <CardContent className="flex flex-col gap-2">
        <p className="text-sm text-muted-foreground">
          {t("sharedAccounts.pot.title")}
        </p>
        <p className="text-2xl font-medium tabular-nums">
          {formatCents(balanceCents, lang)}
        </p>
        <PotNegativeWarning balanceCents={balanceCents} />
        <Button
          type="button"
          variant="outline"
          className="h-11 w-full"
          onClick={() => {
            setOpen(true);
          }}
        >
          {t("sharedAccounts.pot.deactivate")}
        </Button>
        <DeactivatePotDialog
          sharedAccountId={sharedAccountId}
          open={open}
          onOpenChange={setOpen}
        />
      </CardContent>
    </Card>
  );
}

/** GEM-16: the group's pot, if any: balance and the way to switch it on or off. */
export function PotCard({
  sharedAccountId,
}: {
  readonly sharedAccountId: number;
}): JSX.Element {
  const { t } = useTranslation();
  const pot = usePot(sharedAccountId);

  if (pot.isPending) {
    return (
      <Skeleton
        role="status"
        aria-label={t("sharedAccounts.pot.loading")}
        className="h-32 w-full motion-reduce:animate-none"
      />
    );
  }

  if (pot.isError) {
    return (
      <div className="flex flex-col items-start gap-2">
        <p>{t("sharedAccounts.pot.loadError")}</p>
        <Button
          variant="outline"
          className="h-11"
          onClick={() => {
            void pot.refetch();
          }}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  }

  return pot.data.active ? (
    <ActivePot
      sharedAccountId={sharedAccountId}
      balanceCents={pot.data.balance_cents}
    />
  ) : (
    <InactivePot sharedAccountId={sharedAccountId} />
  );
}

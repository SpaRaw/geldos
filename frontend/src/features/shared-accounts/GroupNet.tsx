import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { Skeleton } from "@/components/ui/skeleton";
import { useSharedBalances } from "@/features/shared-accounts/queries";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";

const MINUS = "\u2212";

function signOf(net: number): string {
  if (net > 0) {
    return "+";
  }

  return net < 0 ? MINUS : "";
}

interface GroupNetProps {
  readonly accountId: number;
  readonly meId: number;
}

/** GEM-05: my net in the open book. `+` = I get money, `\u2212` = I owe. Hidden when the balances fail to load. */
export function GroupNet({
  accountId,
  meId,
}: GroupNetProps): JSX.Element | null {
  const { t, i18n } = useTranslation();
  const balances = useSharedBalances(accountId);

  if (balances.isPending) {
    return <Skeleton className="h-6 w-20" data-testid="group-net-skeleton" />;
  }

  if (balances.isError) {
    return null;
  }

  const net =
    balances.data.members.find((entry) => entry.user_id === meId)?.net_cents ??
    0;
  const amount = formatCents(
    Math.abs(net),
    toSupportedLanguage(i18n.resolvedLanguage),
  );
  const sign = signOf(net);

  return (
    <span
      className={`shrink-0 font-medium tabular-nums ${net > 0 ? "text-brand-300" : "text-foreground"}`}
    >
      <span className="sr-only">{t("sharedAccounts.group.netLabel")} </span>
      {sign}
      {amount}
    </span>
  );
}

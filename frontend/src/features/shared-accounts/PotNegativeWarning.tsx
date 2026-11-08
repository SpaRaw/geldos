import type { JSX } from "react";
import { useTranslation } from "react-i18next";

/** GEM-20: a negative balance warns and blocks nothing. Renders nothing at zero or above. */
export function PotNegativeWarning({
  balanceCents,
}: {
  readonly balanceCents: number;
}): JSX.Element | null {
  const { t } = useTranslation();

  if (balanceCents >= 0) {
    return null;
  }

  return (
    <p className="text-sm text-destructive">
      {t("sharedAccounts.pot.negative")}
    </p>
  );
}

import type { TFunction } from "i18next";

import type { Recurring } from "@/features/accounts/recurringApi";

/** A rule's name: its description, else its category. A pot rule has no category, so it is named after its kind. */
export function recurringTitle(rule: Recurring, t: TFunction): string {
  return (
    rule.description ??
    rule.category?.name ??
    t(
      rule.pot_movement_kind === "payout"
        ? "recurring.potMovement.payout"
        : "recurring.potMovement.contribution",
    )
  );
}

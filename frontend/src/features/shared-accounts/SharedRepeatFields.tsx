import type { JSX } from "react";
import type { UseFormReturn } from "react-hook-form";

import type { ExpenseInputValues } from "@/features/shared-accounts/expenseSchema";
import { RepeatSchedule } from "@/features/shared-accounts/RepeatSchedule";

const names = {
  repeat: "repeat",
  interval: "interval",
  start: "booked_on",
  end: "end_on",
} as const;

/** A rule needs a payer, so turning the toggle on replaces an open payer with me (GEM-10). */
export function SharedRepeatFields({
  form,
  meId,
}: {
  readonly form: UseFormReturn<ExpenseInputValues>;
  readonly meId: number;
}): JSX.Element {
  return (
    <RepeatSchedule
      control={form.control}
      names={names}
      onToggle={(checked) => {
        if (
          checked &&
          form.getValues("paid_by") === null &&
          !form.getValues("paid_from_pot")
        ) {
          form.setValue("paid_by", meId);
        }
      }}
    />
  );
}

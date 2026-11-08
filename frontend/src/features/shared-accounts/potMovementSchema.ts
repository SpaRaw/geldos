import type { ParseKeys } from "i18next";
import { z } from "zod";

import { i18n, type SupportedLanguage } from "@/i18n";
import { amountCentsSchema } from "@/lib/money";

/** Mirrors `TransactionLimits::DESCRIPTION_MAX_LENGTH`. */
const DESCRIPTION_MAX_LENGTH = 255;
const DATE = /^\d{4}-\d{2}-\d{2}$/u;

/** What the form holds while the user types. `booked_on` is the start of the rule while `repeat` is on. */
export interface PotMovementInputValues {
  amount_cents: string;
  booked_on: string;
  description: string;
  account_id: string;
  repeat: boolean;
  interval: "monthly" | "yearly";
  end_on: string;
}

export type PotMovementValues = Omit<PotMovementInputValues, "amount_cents"> & {
  amount_cents: number;
};

function message(key: ParseKeys): { error: () => string } {
  return { error: () => i18n.t(key) };
}

/** Mirrors `CreatePotMovementRequest`. With `repeat` on it also feeds `CreatePotMovementRuleRequest`. */
export function potMovementSchema(
  lang: SupportedLanguage,
): z.ZodType<PotMovementValues, PotMovementInputValues> {
  return z.object({
    amount_cents: amountCentsSchema(lang).pipe(
      z.number().min(1, message("ledger.validation.amountPositive")),
    ),
    booked_on: z
      .string()
      .regex(DATE, message("ledger.validation.dateRequired")),
    description: z
      .string()
      .trim()
      .max(
        DESCRIPTION_MAX_LENGTH,
        message("ledger.validation.descriptionTooLong"),
      ),
    account_id: z.string().min(1, message("ledger.validation.accountRequired")),
    repeat: z.boolean(),
    interval: z.enum(["monthly", "yearly"]),
    end_on: z.string(),
  });
}

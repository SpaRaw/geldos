import type { ParseKeys } from "i18next";
import { z } from "zod";

import { i18n, type SupportedLanguage } from "@/i18n";
import { amountCentsSchema } from "@/lib/money";

/** Mirrors `SavingsGoalLimits::NAME_MAX_LENGTH`. */
const NAME_MAX_LENGTH = 50;
const DATE = /^\d{4}-\d{2}-\d{2}$/u;

function message(key: ParseKeys): { error: () => string } {
  return { error: () => i18n.t(key) };
}

/** Local calendar date as `YYYY-MM-DD` (what `<input type="date">` produces). */
export function todayIso(now: Date = new Date()): string {
  const month = String(now.getMonth() + 1).padStart(2, "0");
  const day = String(now.getDate()).padStart(2, "0");

  return `${String(now.getFullYear())}-${month}-${day}`;
}

type AmountSchema = ReturnType<typeof amountCentsSchema>;

type SavingsGoalFormSchema = z.ZodObject<{
  name: z.ZodString;
  target_cents: z.ZodPipe<AmountSchema, z.ZodNumber>;
  monthly_rate_cents: z.ZodPipe<
    z.ZodPipe<z.ZodString, z.ZodTransform<string, string>>,
    AmountSchema
  >;
  ends_on: z.ZodString;
  account_id: z.ZodPipe<z.ZodString, z.ZodTransform<number, string>>;
}>;

/**
 * Mirrors `CreateSavingsGoalRequest`. Amounts are typed in the UI language; an empty rate counts as 0.
 * `requireFutureEnd` is true on create only (the API allows keeping a past end date on update).
 */
export function savingsGoalSchema(
  lang: SupportedLanguage,
  requireFutureEnd: boolean,
): SavingsGoalFormSchema {
  const target = amountCentsSchema(lang).pipe(
    z.number().min(1, message("savings.validation.targetPositive")),
  );
  const rate = z
    .string()
    .transform((value) => (value.trim() === "" ? "0" : value))
    .pipe(amountCentsSchema(lang));

  return z.object({
    name: z
      .string()
      .trim()
      .min(1, message("savings.validation.nameRequired"))
      .max(NAME_MAX_LENGTH, message("savings.validation.nameTooLong")),
    target_cents: target,
    monthly_rate_cents: rate,
    ends_on: z
      .string()
      .regex(DATE, message("savings.validation.endsOnRequired"))
      .refine((value) => !requireFutureEnd || value >= todayIso(), {
        error: () => i18n.t("savings.validation.endsOnFuture"),
      }),
    account_id: z
      .string()
      .min(1, message("savings.validation.accountRequired"))
      .transform(Number),
  });
}

export type SavingsGoalInputValues = z.input<SavingsGoalFormSchema>;
export type SavingsGoalValues = z.output<SavingsGoalFormSchema>;

/** Cents as the text an input of the UI language shows (`123456` -> `1234,56` in de). */
export function centsToInput(cents: number, lang: SupportedLanguage): string {
  const hundredths = cents % 100;
  const euros = (cents - hundredths) / 100;
  const separator = lang === "de" ? "," : ".";

  return `${String(euros)}${separator}${String(hundredths).padStart(2, "0")}`;
}

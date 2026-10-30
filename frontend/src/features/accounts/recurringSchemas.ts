import type { ParseKeys } from "i18next";
import { z } from "zod";

import { i18n, type SupportedLanguage } from "@/i18n";
import { amountCentsSchema } from "@/lib/money";

const DATE = /^\d{4}-\d{2}-\d{2}$/u;

function message(key: ParseKeys): { error: () => string } {
  return { error: () => i18n.t(key) };
}

type AmountSchema = ReturnType<typeof amountCentsSchema>;

type RecurringFormSchema = z.ZodObject<{
  amount: z.ZodPipe<AmountSchema, z.ZodNumber>;
  interval: z.ZodEnum<{ monthly: "monthly"; yearly: "yearly" }>;
  end_on: z.ZodPipe<z.ZodString, z.ZodTransform<string | null, string>>;
}>;

/**
 * Edit sheet of a recurring rule. The amount is typed in the UI language; an empty end date means "no end".
 * Whether the end date lies before the start date is left to the API (422 on `end_on`).
 */
export function recurringFormSchema(
  lang: SupportedLanguage,
): RecurringFormSchema {
  return z.object({
    amount: amountCentsSchema(lang).pipe(
      z.number().min(1, message("recurring.validation.amountPositive")),
    ),
    interval: z.enum(["monthly", "yearly"]),
    end_on: z
      .string()
      .refine(
        (value) => value === "" || DATE.test(value),
        message("recurring.validation.endOnInvalid"),
      )
      .transform((value) => (value === "" ? null : value)),
  });
}

export type RecurringFormInput = z.input<RecurringFormSchema>;

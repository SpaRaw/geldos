import type { ParseKeys } from "i18next";
import { z } from "zod";

import { i18n, type SupportedLanguage } from "@/i18n";
import { amountCentsSchema } from "@/lib/money";

/** Mirrors `TransactionLimits::DESCRIPTION_MAX_LENGTH`. */
const DESCRIPTION_MAX_LENGTH = 255;
const DATE = /^\d{4}-\d{2}-\d{2}$/u;

function message(key: ParseKeys): { error: () => string } {
  return { error: () => i18n.t(key) };
}

type TransactionFormSchema = z.ZodObject<{
  type: z.ZodEnum<{ expense: "expense"; income: "income" }>;
  amount_cents: z.ZodPipe<ReturnType<typeof amountCentsSchema>, z.ZodNumber>;
  booked_on: z.ZodString;
  description: z.ZodPipe<
    z.ZodString,
    z.ZodTransform<string | undefined, string>
  >;
  category_id: z.ZodPipe<
    z.ZodNullable<z.ZodNumber>,
    z.ZodTransform<number, number | null>
  >;
  account_id: z.ZodPipe<z.ZodString, z.ZodTransform<number, string>>;
}>;

/**
 * Mirrors `CreateTransactionRequest`. The amount is typed in the UI language; an empty description becomes `undefined`.
 * Amount issue messages from parsing are i18n keys (see `amountErrorKeys`).
 */
export function transactionSchema(
  lang: SupportedLanguage,
): TransactionFormSchema {
  return z.object({
    type: z.enum(["expense", "income"]),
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
      )
      .transform((value) => (value === "" ? undefined : value)),
    category_id: z
      .number()
      .nullable()
      .transform((value, context): number => {
        if (value === null) {
          context.addIssue({
            code: "custom",
            message: i18n.t("ledger.validation.categoryRequired"),
          });

          return z.NEVER;
        }

        return value;
      }),
    account_id: z
      .string()
      .min(1, message("ledger.validation.accountRequired"))
      .transform(Number),
  });
}

export type TransactionInputValues = z.input<TransactionFormSchema>;
export type TransactionValues = z.output<TransactionFormSchema>;

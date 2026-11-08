import type { ParseKeys } from "i18next";
import { z } from "zod";

import { i18n, type SupportedLanguage } from "@/i18n";
import { amountCentsSchema } from "@/lib/money";

/** Mirrors `AccountLimits::NAME_MAX_LENGTH`. */
const NAME_MAX_LENGTH = 50;

function message(key: ParseKeys): { error: () => string } {
  return { error: () => i18n.t(key) };
}

const nameSchema = z
  .string()
  .trim()
  .min(1, message("accounts.validation.nameRequired"))
  .max(NAME_MAX_LENGTH, message("accounts.validation.nameTooLong"));

/** Mirrors `RenameAccountRequest`. */
export const renameAccountSchema = z.object({ name: nameSchema });

export type RenameAccountValues = z.output<typeof renameAccountSchema>;

type OpeningBalanceSchema = z.ZodPipe<
  z.ZodPipe<z.ZodString, z.ZodTransform<string, string>>,
  ReturnType<typeof amountCentsSchema>
>;

type CreateAccountSchema = z.ZodObject<{
  name: typeof nameSchema;
  opening_balance_cents: OpeningBalanceSchema;
}>;

/** A start balance typed in the UI language. It may be negative, and left empty it counts as 0. */
export function openingBalanceSchema(
  lang: SupportedLanguage,
): OpeningBalanceSchema {
  return z
    .string()
    .transform((value) => (value.trim() === "" ? "0" : value))
    .pipe(amountCentsSchema(lang, { allowNegative: true }));
}

/**
 * Mirrors `CreateAccountRequest`. The opening balance is typed in the UI language and may be negative.
 * Left empty it counts as 0. Its issue messages are i18n keys (see `amountErrorKeys`).
 */
export function createAccountSchema(
  lang: SupportedLanguage,
): CreateAccountSchema {
  return z.object({
    name: nameSchema,
    opening_balance_cents: openingBalanceSchema(lang),
  });
}

/** Mirrors `AccountLimits::CARD_DIGITS_MAX_COUNT`. */
export const CARD_DIGITS_MAX_COUNT = 10;

/** Mirrors the `CardDigit` rule: exactly four ASCII digits, kept as text so leading zeros survive. */
export const cardDigitSchema = z
  .string()
  .regex(/^[0-9]{4}$/, message("accounts.cardDigits.validation.invalid"));

/** Mirrors `ReplaceCardDigitsRequest`. */
export const replaceCardDigitsSchema = z.object({
  card_digits: z
    .array(cardDigitSchema)
    .max(
      CARD_DIGITS_MAX_COUNT,
      message("accounts.cardDigits.validation.tooMany"),
    )
    .refine((digits) => new Set(digits).size === digits.length, {
      error: () => i18n.t("accounts.cardDigits.validation.duplicate"),
    }),
});

export type ReplaceCardDigitsValues = z.output<typeof replaceCardDigitsSchema>;

export type CreateAccountInputValues = z.input<CreateAccountSchema>;
export type CreateAccountValues = z.output<CreateAccountSchema>;

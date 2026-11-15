import type { ParseKeys } from "i18next";
import { z } from "zod";

import { CARD_DIGITS_MAX_COUNT } from "@/features/accounts/schemas";
import { i18n } from "@/i18n";

const NAME_MAX = 50;

function message(key: ParseKeys): { error: () => string } {
  return { error: () => i18n.t(key) };
}

export const createSharedAccountSchema = z.object({
  name: z
    .string()
    .trim()
    .min(1, message("sharedAccounts.create.nameRequired"))
    .max(NAME_MAX, message("sharedAccounts.create.nameTooLong")),
  // Unset until chosen (GEM-23, no default), so the form input type allows `undefined`.
  has_bank_account: z
    .boolean()
    .optional()
    .pipe(z.boolean(message("sharedAccounts.bankAccount.required"))),
  member_ids: z
    .array(z.number())
    .min(1, message("sharedAccounts.create.membersRequired")),
});

export const updateSharedAccountSchema = z.object({
  name: z
    .string()
    .trim()
    .min(1, message("sharedAccounts.create.nameRequired"))
    .max(NAME_MAX, message("sharedAccounts.create.nameTooLong")),
  settlement_mode: z.enum(["manual", "automatic"]),
  has_bank_account: z.boolean(message("sharedAccounts.bankAccount.required")),
});

export type UpdateSharedAccountValues = z.infer<
  typeof updateSharedAccountSchema
>;

export type CreateSharedAccountValues = z.output<
  typeof createSharedAccountSchema
>;
export type CreateSharedAccountInputValues = z.input<
  typeof createSharedAccountSchema
>;

/** Mirrors the `CardDigit` rule: exactly four ASCII digits, kept as text so leading zeros survive. */
export const groupCardDigitsSchema = z
  .string()
  .regex(/^[0-9]{4}$/, message("sharedAccounts.cards.validation.invalid"));

/** Mirrors `ReplaceSharedAccountCardsRequest`: the whole set at once, at most 10, distinct digits. */
export const groupCardsSchema = z.object({
  cards: z
    .array(
      z.object({
        digits: groupCardDigitsSchema,
        holder_id: z.number(),
      }),
    )
    .max(
      CARD_DIGITS_MAX_COUNT,
      message("sharedAccounts.cards.validation.tooMany"),
    )
    .refine(
      (cards) =>
        new Set(cards.map((card) => card.digits)).size === cards.length,
      message("sharedAccounts.cards.validation.duplicate"),
    ),
});

export type GroupCardsValues = z.infer<typeof groupCardsSchema>;

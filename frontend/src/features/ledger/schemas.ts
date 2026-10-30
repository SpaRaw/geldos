import type { ParseKeys } from "i18next";
import { z } from "zod";

import type { BookingInput } from "@/features/ledger/api";
import { i18n, type SupportedLanguage } from "@/i18n";
import { amountCentsSchema } from "@/lib/money";

/** Mirrors `TransactionLimits::DESCRIPTION_MAX_LENGTH`. */
const DESCRIPTION_MAX_LENGTH = 255;
const DATE = /^\d{4}-\d{2}-\d{2}$/u;

export type FormType = "expense" | "income" | "transfer";

export interface TransactionInputValues {
  type: FormType;
  amount_cents: string;
  booked_on: string;
  description: string;
  category_id: number | null;
  account_id: string;
  to_account_id: string;
}

function message(key: ParseKeys): { error: () => string } {
  return { error: () => i18n.t(key) };
}

/**
 * Mirrors `CreateTransactionRequest` and `CreateTransferRequest`. The amount is typed in the UI language;
 * an empty description is left out. Expense and income need a category, a transfer needs a different target account.
 * Amount issue messages from parsing are i18n keys (see `amountErrorKeys`).
 */
export function transactionSchema(
  lang: SupportedLanguage,
): z.ZodType<BookingInput, TransactionInputValues> {
  return z
    .object({
      type: z.enum(["expense", "income", "transfer"]),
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
      category_id: z.number().nullable(),
      account_id: z
        .string()
        .min(1, message("ledger.validation.accountRequired")),
      to_account_id: z.string(),
    })
    .transform((values, context): BookingInput => {
      const description =
        values.description === "" ? undefined : values.description;
      const accountId = Number(values.account_id);

      if (values.type === "transfer") {
        const target = values.to_account_id;
        if (target === "" || target === values.account_id) {
          context.addIssue({
            code: "custom",
            path: ["to_account_id"],
            message: i18n.t("ledger.validation.targetRequired"),
          });

          return z.NEVER;
        }

        return {
          kind: "transfer",
          input: {
            from_account_id: accountId,
            to_account_id: Number(target),
            amount_cents: values.amount_cents,
            booked_on: values.booked_on,
            description,
          },
        };
      }

      if (values.category_id === null) {
        context.addIssue({
          code: "custom",
          path: ["category_id"],
          message: i18n.t("ledger.validation.categoryRequired"),
        });

        return z.NEVER;
      }

      return {
        kind: "transaction",
        input: {
          account_id: accountId,
          type: values.type,
          amount_cents: values.amount_cents,
          booked_on: values.booked_on,
          description,
          category_id: values.category_id,
        },
      };
    });
}

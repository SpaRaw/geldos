import type { ParseKeys } from "i18next";
import { z } from "zod";

import type { CreateTransferInput } from "@/features/ledger/api";
import { i18n, type SupportedLanguage } from "@/i18n";
import { amountCentsSchema } from "@/lib/money";

/** Mirrors `TransactionLimits::DESCRIPTION_MAX_LENGTH`. */
const DESCRIPTION_MAX_LENGTH = 255;
const DATE = /^\d{4}-\d{2}-\d{2}$/u;

export interface TransferInputValues {
  from_account_id: string;
  to_account_id: string;
  amount_cents: string;
  booked_on: string;
  description: string;
}

function message(key: ParseKeys): { error: () => string } {
  return { error: () => i18n.t(key) };
}

/**
 * Mirrors `CreateTransferRequest`. The amount is typed in the UI language; an empty description is left out.
 * The target must differ from the source. Amount issue messages from parsing are i18n keys (see `amountErrorKeys`).
 */
export function transferSchema(
  lang: SupportedLanguage,
): z.ZodType<CreateTransferInput, TransferInputValues> {
  return z
    .object({
      from_account_id: z
        .string()
        .min(1, message("ledger.validation.accountRequired")),
      to_account_id: z.string(),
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
    })
    .transform((values, context): CreateTransferInput => {
      if (
        values.to_account_id === "" ||
        values.to_account_id === values.from_account_id
      ) {
        context.addIssue({
          code: "custom",
          path: ["to_account_id"],
          message: i18n.t("ledger.validation.targetRequired"),
        });

        return z.NEVER;
      }

      return {
        from_account_id: Number(values.from_account_id),
        to_account_id: Number(values.to_account_id),
        amount_cents: values.amount_cents,
        booked_on: values.booked_on,
        description: values.description === "" ? undefined : values.description,
      };
    });
}

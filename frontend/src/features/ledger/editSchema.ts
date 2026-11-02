import { z } from "zod";

import type { AccountTransaction } from "@/features/accounts/transactionsApi";
import type {
  UpdateTransactionFields,
  UpdateTransferFields,
} from "@/features/ledger/api";
import {
  amountField,
  dateField,
  descriptionField,
  type FormType,
} from "@/features/ledger/schemas";
import { centsToInput } from "@/features/savings/schemas";
import { i18n, type SupportedLanguage } from "@/i18n";

/**
 * What the edit form holds: the fields `PATCH /transactions/:id` accepts. The account of a transaction
 * cannot change, and a transfer keeps its type and has no category.
 */
export interface EditInputValues {
  type: FormType;
  amount_cents: string;
  booked_on: string;
  description: string;
  category_id: number | null;
}

/** The form starts with the stored values; the amount is shown the way the UI language types it. */
export function editDefaults(
  transaction: AccountTransaction,
  lang: SupportedLanguage,
): EditInputValues {
  return {
    type: transaction.type,
    amount_cents: centsToInput(transaction.amount_cents, lang),
    booked_on: transaction.booked_on,
    description: transaction.description ?? "",
    category_id: transaction.category?.id ?? null,
  };
}

/**
 * Mirrors `TransactionRules::forUpdate`. An emptied description is sent as `null` (cleared).
 * Expense and income need a category, a transfer sends neither type nor category.
 */
export function editTransactionSchema(
  lang: SupportedLanguage,
): z.ZodType<UpdateTransactionFields | UpdateTransferFields, EditInputValues> {
  return z
    .object({
      type: z.enum(["expense", "income", "transfer"]),
      amount_cents: amountField(lang),
      booked_on: dateField(),
      description: descriptionField(),
      category_id: z.number().nullable(),
    })
    .transform(
      (values, context): UpdateTransactionFields | UpdateTransferFields => {
        const fields = {
          amount_cents: values.amount_cents,
          booked_on: values.booked_on,
          description: values.description === "" ? null : values.description,
        };

        if (values.type === "transfer") {
          return fields;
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
          ...fields,
          type: values.type,
          category_id: values.category_id,
        };
      },
    );
}

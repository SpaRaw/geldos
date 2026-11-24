import type { ParseKeys } from "i18next";
import { z } from "zod";

import type { Member } from "@/features/shared-accounts/membersApi";
import type { SharedPaymentMethod } from "@/features/shared-accounts/paymentOptionsApi";
import type {
  PaymentInput,
  SharedTransaction,
  SharedTransactionInput,
} from "@/features/shared-accounts/transactionsApi";
import {
  CARD_METHODS,
  paymentMethodSchema,
} from "@/features/shared-accounts/api";
import {
  SPLIT_MODES,
  basisPointsToPercentText,
  evaluateSplit,
  formatBasisPoints,
  type SplitEntry,
  type SplitEvaluation,
  type SplitMode,
  type SplitRow,
} from "@/features/shared-accounts/splitMath";
import { centsToInput, todayIso } from "@/features/savings/schemas";
import { i18n, type SupportedLanguage } from "@/i18n";
import { amountCentsSchema } from "@/lib/money";

/** Mirrors `TransactionLimits::DESCRIPTION_MAX_LENGTH`. */
const DESCRIPTION_MAX_LENGTH = 255;
const DATE = /^\d{4}-\d{2}-\d{2}$/u;

/** What the form holds while the user types: strings for the amounts, one row per group member. */
export interface ExpenseInputValues {
  type: "expense" | "income";
  amount_cents: string;
  booked_on: string;
  description: string;
  category_id: number | null;
  /** `null`: the payer is open (GEM-10). */
  paid_by: number | null;
  /** TRA-07: a private card fixes the payer to its owner. */
  payment_method: SharedPaymentMethod;
  /** The id of the chosen private card; `null` for the other methods, and while a stored card is not resolved yet. */
  card_id: number | null;
  /** TRA-05: a new entry can become a rule that starts on `booked_on`. */
  repeat: boolean;
  interval: "monthly" | "yearly";
  end_on: string;
  /** OCR-07: my account of the scanned card, which gets this expense's mirror instead of the target account. */
  mirror_account_id: string;
  mode: SplitMode;
  shares: SplitRow[];
}

function message(key: ParseKeys): { error: () => string } {
  return { error: () => i18n.t(key) };
}

/** Why a split cannot be saved yet, as an i18n key. */
export function incompleteKey(
  mode: SplitMode,
  split: SplitEvaluation,
): ParseKeys {
  if (split.invalidUserIds.length > 0) {
    return mode === "percent"
      ? "sharedAccounts.expense.invalidPercent"
      : "validation.amount.invalid";
  }
  if (mode === "equal") {
    return "sharedAccounts.expense.needParticipants";
  }

  return mode === "percent"
    ? "sharedAccounts.expense.needPercent"
    : "sharedAccounts.expense.needSum";
}

function participantOf(
  mode: SplitMode,
  entry: SplitEntry,
): SharedTransactionInput["split"]["participants"][number] {
  if (mode === "absolute") {
    return { user_id: entry.userId, value: entry.value };
  }
  if (mode === "percent") {
    return {
      user_id: entry.userId,
      value: basisPointsToPercentText(entry.value),
    };
  }

  return { user_id: entry.userId };
}

/** A stored card whose id is unknown (it left the group) is not sent, so an edit keeps it. */
function paymentOf(
  values: Pick<ExpenseInputValues, "payment_method" | "card_id">,
): PaymentInput {
  if (!CARD_METHODS.has(values.payment_method)) {
    return { payment_method: values.payment_method };
  }

  return values.card_id === null
    ? {}
    : { payment_method: values.payment_method, card_id: values.card_id };
}

/**
 * Mirrors `CreateSharedTransactionRequest`. The amount and the per-member values are typed in the UI language.
 * An empty description is sent as `null`, which also clears it on update. The split follows the backend
 * `SplitCalculator` rules (see `splitMath`).
 */
export function expenseSchema(
  lang: SupportedLanguage,
): z.ZodType<SharedTransactionInput, ExpenseInputValues> {
  return z
    .object({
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
        ),
      category_id: z.number().nullable(),
      paid_by: z.number().nullable(),
      payment_method: paymentMethodSchema,
      card_id: z.number().nullable(),
      repeat: z.boolean(),
      interval: z.enum(["monthly", "yearly"]),
      end_on: z.string(),
      mirror_account_id: z.string(),
      mode: z.enum(SPLIT_MODES),
      shares: z.array(
        z.object({
          userId: z.number(),
          included: z.boolean(),
          text: z.string(),
        }),
      ),
    })
    .transform((values, context): SharedTransactionInput => {
      if (values.category_id === null) {
        context.addIssue({
          code: "custom",
          path: ["category_id"],
          message: i18n.t("ledger.validation.categoryRequired"),
        });

        return z.NEVER;
      }

      const split = evaluateSplit({
        mode: values.mode,
        totalCents: values.amount_cents,
        rows: values.shares,
        lang,
      });
      if (!split.complete) {
        context.addIssue({
          code: "custom",
          path: ["shares"],
          message: i18n.t(incompleteKey(values.mode, split)),
        });

        return z.NEVER;
      }

      return {
        type: values.type,
        amount_cents: values.amount_cents,
        booked_on: values.booked_on,
        description: values.description === "" ? null : values.description,
        category_id: values.category_id,
        paid_by: values.paid_by,
        ...paymentOf(values),
        split: {
          mode: values.mode,
          participants: split.participants.map((entry) =>
            participantOf(values.mode, entry),
          ),
        },
      };
    });
}

const repeatOff = {
  repeat: false,
  interval: "monthly",
  end_on: "",
  mirror_account_id: "",
} as const;

/** A new expense: paid by me, shared equally between everyone. */
export function newExpenseValues(
  members: readonly Member[],
  meId: number,
): ExpenseInputValues {
  return {
    type: "expense",
    amount_cents: "",
    booked_on: todayIso(),
    description: "",
    category_id: null,
    paid_by: meId,
    payment_method: "cash",
    card_id: null,
    ...repeatOff,
    mode: "equal",
    shares: members.map((member) => ({
      userId: member.id,
      included: true,
      text: "",
    })),
  };
}

function typedText(
  mode: SplitMode,
  value: number | null,
  lang: SupportedLanguage,
): string {
  if (value === null || mode === "equal") {
    return "";
  }

  return mode === "percent"
    ? formatBasisPoints(value, lang)
    : centsToInput(value, lang);
}

/**
 * The form values of a stored entry. A member without a share starts blank, so the remaining amount
 * shows what is missing when a former member took part.
 */
export function expenseValuesOf(
  transaction: SharedTransaction,
  members: readonly Member[],
  lang: SupportedLanguage,
): ExpenseInputValues {
  const { mode, shares } = transaction.split;

  return {
    type: transaction.type,
    amount_cents: centsToInput(transaction.amount_cents, lang),
    booked_on: transaction.booked_on,
    description: transaction.description ?? "",
    category_id: transaction.category.id,
    paid_by: transaction.paid_by,
    payment_method: transaction.payment_method,
    card_id: null,
    ...repeatOff,
    mode,
    shares: members.map((member) => {
      const share = shares.find((entry) => entry.user_id === member.id);

      return {
        userId: member.id,
        included: share !== undefined,
        text: typedText(mode, share?.input_value ?? null, lang),
      };
    }),
  };
}

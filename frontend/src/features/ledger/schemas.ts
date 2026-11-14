import type { ParseKeys } from "i18next";
import { z } from "zod";

import type {
  CreateRecurringInput,
  RecurrenceInterval,
} from "@/features/accounts/recurringApi";
import { ISO_DATE } from "@/features/accounts/recurringDate";
import type {
  BookingInput,
  CreateTransactionInput,
  PaymentFields,
  PaymentMethod,
} from "@/features/ledger/api";
import { i18n, type SupportedLanguage } from "@/i18n";
import { amountCentsSchema } from "@/lib/money";

/** Mirrors `TransactionLimits::DESCRIPTION_MAX_LENGTH`. */
const DESCRIPTION_MAX_LENGTH = 255;

export type FormType = "expense" | "income" | "transfer";

/** What the quick-add form produces: a booking, a transfer or a recurring rule (repeat toggle on). */
export type QuickAddBooking =
  | BookingInput
  | { readonly kind: "recurring"; readonly input: CreateRecurringInput };

export interface TransactionInputValues {
  type: FormType;
  amount_cents: string;
  /** The booking date; with `repeat` on it is the start of the rule. */
  booked_on: string;
  description: string;
  category_id: number | null;
  /** TRA-06. Not used by a transfer. */
  payment_method: PaymentMethod;
  /** Four digits with the method `card`, else empty. */
  card_digits: string;
  account_id: string;
  to_account_id: string;
  /** Repeat toggle. Ignored for a transfer: rules exist for expenses and income only. */
  repeat: boolean;
  interval: RecurrenceInterval;
  /** Empty means the rule has no end. */
  end_on: string;
}

type RepeatValues = Pick<
  TransactionInputValues,
  "repeat" | "interval" | "end_on"
>;

/** Repeat toggle off, monthly, no end. Part of the default values of a fresh form. */
export const repeatDefaults: RepeatValues = {
  repeat: false,
  interval: "monthly",
  end_on: "",
};

/** Cash, no card: part of the default values of a fresh form. */
export const paymentDefaults: Pick<
  TransactionInputValues,
  "payment_method" | "card_digits"
> = { payment_method: "cash", card_digits: "" };

const CARD_DIGITS = /^\d{4}$/u;

/**
 * Mirrors `TransactionRules::paymentMethod`: digits go with the card only. Whether the card sits on the account is
 * left to the API (422 on `card_digits`).
 */
export function paymentFields(
  values: Pick<TransactionInputValues, "payment_method" | "card_digits">,
  context: z.RefinementCtx,
): PaymentFields | null {
  if (values.payment_method !== "card") {
    return { payment_method: values.payment_method };
  }
  if (!CARD_DIGITS.test(values.card_digits)) {
    context.addIssue({
      code: "custom",
      path: ["card_digits"],
      message: i18n.t("ledger.validation.cardRequired"),
    });

    return null;
  }

  return { payment_method: "card", card_digits: values.card_digits };
}

function message(key: ParseKeys): { error: () => string } {
  return { error: () => i18n.t(key) };
}

/** The fields of the repeat toggle in the form schema. */
const repeatShape = {
  repeat: z.boolean(),
  interval: z.enum(["monthly", "yearly"]),
  end_on: z.string(),
};

/** Typed in the UI language, at least 1 cent. Booking and editing a transaction share the rule. */
export function amountField(
  lang: SupportedLanguage,
): z.ZodPipe<
  z.ZodPipe<z.ZodString, z.ZodTransform<number, string>>,
  z.ZodNumber
> {
  return amountCentsSchema(lang).pipe(
    z.number().min(1, message("ledger.validation.amountPositive")),
  );
}

/** A `Y-m-d` date. */
export function dateField(): z.ZodString {
  return z.string().regex(ISO_DATE, message("ledger.validation.dateRequired"));
}

/** Trimmed text of at most 255 characters; empty is allowed. */
export function descriptionField(): z.ZodString {
  return z
    .string()
    .trim()
    .max(
      DESCRIPTION_MAX_LENGTH,
      message("ledger.validation.descriptionTooLong"),
    );
}

/**
 * Mirrors `CreateTransactionRequest`, `CreateTransferRequest` and `CreateRecurringTransactionRequest`.
 * The amount is typed in the UI language; an empty description is left out. Expense and income need a category,
 * a transfer needs a different target account. With `repeat` on, an expense or income becomes a rule that starts on
 * `booked_on`; only then is the end date checked, and whether it lies before the start is left to the API (422 on `end_on`).
 * Amount issue messages from parsing are i18n keys (see `amountErrorKeys`).
 */
export function transactionSchema(
  lang: SupportedLanguage,
): z.ZodType<QuickAddBooking, TransactionInputValues> {
  return z
    .object({
      type: z.enum(["expense", "income", "transfer"]),
      amount_cents: amountField(lang),
      booked_on: dateField(),
      description: descriptionField(),
      category_id: z.number().nullable(),
      payment_method: z.enum(["cash", "transfer", "card"]),
      card_digits: z.string(),
      account_id: z
        .string()
        .min(1, message("ledger.validation.accountRequired")),
      to_account_id: z.string(),
      ...repeatShape,
    })
    .transform((values, context): QuickAddBooking => {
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

      if (values.repeat && !isValidEnd(values.end_on)) {
        context.addIssue({
          code: "custom",
          path: ["end_on"],
          message: i18n.t("recurring.validation.endOnInvalid"),
        });

        return z.NEVER;
      }

      const payment = paymentFields(values, context);
      if (payment === null) {
        return z.NEVER;
      }

      return bookingOrRule(
        {
          ...payment,
          account_id: accountId,
          type: values.type,
          amount_cents: values.amount_cents,
          description,
          category_id: values.category_id,
        },
        values,
      );
    });
}

/** An empty end date means "no end". */
function isValidEnd(value: string): boolean {
  return value === "" || ISO_DATE.test(value);
}

/** A single booking on `booked_on`, or (repeat on) a rule that starts then. */
function bookingOrRule(
  booking: Omit<CreateTransactionInput, "booked_on">,
  when: Pick<
    TransactionInputValues,
    "booked_on" | "repeat" | "interval" | "end_on"
  >,
): QuickAddBooking {
  if (!when.repeat) {
    return {
      kind: "transaction",
      input: { ...booking, booked_on: when.booked_on },
    };
  }

  return {
    kind: "recurring",
    input: {
      ...booking,
      interval: when.interval,
      start_on: when.booked_on,
      end_on: when.end_on === "" ? undefined : when.end_on,
    },
  };
}

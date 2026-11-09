import { useEffect, useMemo, type SubmitEvent } from "react";
import { useForm, useWatch, type UseFormReturn } from "react-hook-form";
import { useTranslation } from "react-i18next";
import { toast } from "sonner";

import type {
  SharedAccount,
  SharedTransaction,
} from "@/features/shared-accounts/api";
import {
  expenseSchema,
  expenseValuesOf,
  newExpenseValues,
  type ExpenseInputValues,
} from "@/features/shared-accounts/expenseSchema";
import {
  useCreateSharedRecurring,
  useCreateSharedTransaction,
  useUpdateSharedTransaction,
} from "@/features/shared-accounts/queries";
import {
  evaluateSplit,
  type SplitEvaluation,
} from "@/features/shared-accounts/splitMath";
import { receiptValues } from "@/features/ledger/receiptValues";
import type { SharedExpensePreset } from "@/features/shared-accounts/expensePreset";
import { toSupportedLanguage, type SupportedLanguage } from "@/i18n";
import { handleSubmitError } from "@/lib/forms/handleSubmitError";
import { zodInputResolver } from "@/lib/forms/zodInputResolver";
import { parseAmountToCents } from "@/lib/money";

// Only fields with an input of their own: the type and payer chips have no message slot, so a 422 on them is toasted.
const fields = [
  "amount_cents",
  "booked_on",
  "description",
  "category_id",
  "end_on",
] as const;

export interface ExpenseFormOptions {
  readonly account: SharedAccount;
  readonly meId: number;
  /** The entry to edit; `null` books a new one. */
  readonly transaction: SharedTransaction | null;
  readonly onDone: () => void;
  /** Values of a new entry from a scan whose card matched (OCR-07). Ignored when editing. */
  readonly preset?: SharedExpensePreset | undefined;
}

export interface ExpenseForm {
  readonly form: UseFormReturn<ExpenseInputValues>;
  readonly split: SplitEvaluation;
  readonly submit: (event: SubmitEvent<HTMLFormElement>) => void;
}

/** The live state of the split section: what is open and whether the entry may be saved. */
function useSplit(
  form: UseFormReturn<ExpenseInputValues>,
  lang: SupportedLanguage,
): SplitEvaluation {
  const amount = useWatch({ control: form.control, name: "amount_cents" });
  const mode = useWatch({ control: form.control, name: "mode" });
  const rows = useWatch({ control: form.control, name: "shares" });
  const total = parseAmountToCents(amount, lang);

  return evaluateSplit({
    mode,
    totalCents: total !== null && total > 0 ? total : null,
    rows,
    lang,
  });
}

/** OCR-07: the account of a scanned own card, sent only while I am the payer. */
function mirrorAccountOf(
  input: ExpenseInputValues,
  meId: number,
): { readonly mirror_account_id?: number } {
  return input.mirror_account_id !== "" &&
    !input.paid_from_pot &&
    input.paid_by === meId
    ? { mirror_account_id: Number(input.mirror_account_id) }
    : {};
}

/** A scanned receipt fills amount, description and date. A pot card makes the pot the payer (OCR-07). */
function presetValues(
  values: ExpenseInputValues,
  preset: SharedExpensePreset | undefined,
  lang: SupportedLanguage,
): ExpenseInputValues {
  if (preset === undefined) {
    return values;
  }

  return {
    ...values,
    ...receiptValues(preset.scan, lang),
    type: "expense",
    ...(preset.fromPot ? { paid_by: null, paid_from_pot: true } : {}),
  };
}

/** Form state, validation and the create or update call of the shared expense sheet. */
export function useExpenseForm({
  account,
  meId,
  transaction,
  onDone,
  preset,
}: ExpenseFormOptions): ExpenseForm {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const schema = useMemo(() => expenseSchema(lang), [lang]);
  const create = useCreateSharedTransaction(account.id);
  const createRule = useCreateSharedRecurring(account.id);
  const update = useUpdateSharedTransaction(account.id);
  const form = useForm<ExpenseInputValues>({
    resolver: zodInputResolver(schema),
    defaultValues:
      transaction === null
        ? presetValues(newExpenseValues(account.members, meId), preset, lang)
        : expenseValuesOf(transaction, account.members, lang),
  });
  const { setFocus, trigger, getFieldState } = form;
  const split = useSplit(form, lang);

  // The amount is the first thing to type on a new entry (no `autoFocus` prop: a11y lint).
  useEffect(() => {
    if (transaction === null) {
      setFocus("amount_cents");
    }
  }, [transaction, setFocus]);

  // A shown amount error was produced by the old language's schema: validate again with the new one.
  useEffect(() => {
    if (getFieldState("amount_cents").invalid) {
      void trigger("amount_cents");
    }
  }, [schema, trigger, getFieldState]);

  const onSubmit = async (input: ExpenseInputValues): Promise<void> => {
    // The resolver validated `input`; parsing again yields the typed values.
    const parsed = schema.safeParse(input);
    if (!parsed.success) {
      return;
    }

    try {
      if (transaction === null && input.repeat) {
        const { booked_on: startOn, ...values } = parsed.data;
        await createRule.mutateAsync({
          ...values,
          interval: input.interval,
          start_on: startOn,
          ...(input.end_on === "" ? {} : { end_on: input.end_on }),
        });
        toast.success(t("recurring.create.success"));
      } else if (transaction === null) {
        await create.mutateAsync({
          ...parsed.data,
          ...mirrorAccountOf(input, meId),
        });
        toast.success(t("sharedAccounts.expense.saved"));
      } else {
        await update.mutateAsync({ id: transaction.id, input: parsed.data });
        toast.success(t("sharedAccounts.expense.updated"));
      }
      onDone();
    } catch (error) {
      handleSubmitError(error, form.setError, fields);
    }
  };

  return {
    form,
    split,
    submit: (event) => void form.handleSubmit(onSubmit)(event),
  };
}
